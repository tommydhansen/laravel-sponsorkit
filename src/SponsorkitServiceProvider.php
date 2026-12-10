<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Sponsorkit\ContributionResult;
use Sponsorkit\Http\HttpTransport;
use Sponsorkit\Laravel\Console\CheckoutCommand;
use Sponsorkit\Laravel\Console\SignInCommand;
use Sponsorkit\Laravel\Console\SignOutCommand;
use Sponsorkit\Laravel\Console\StatusCommand;
use Sponsorkit\Laravel\Http\Middleware\RequireSupporter;
use Sponsorkit\Laravel\Storage\CacheStorage;
use Sponsorkit\Sponsorkit;
use Sponsorkit\SponsorkitError;
use Sponsorkit\Storage\MemoryStorage;

final class SponsorkitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/sponsorkit.php', 'sponsorkit');

        $this->app->singleton(Sponsorkit::class, static fn (Container $app): Sponsorkit => self::client($app));
        $this->app->alias(Sponsorkit::class, 'sponsorkit');

        $this->app->singleton(SessionVerifier::class, static fn (Container $app): SessionVerifier => self::verifier($app));
        $this->app->alias(SessionVerifier::class, 'sponsorkit.session');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/sponsorkit.php' => $this->app->configPath('sponsorkit.php')], 'sponsorkit-config');
            if ($this->app['config']->get('sponsorkit.commands', true)) {
                $this->commands([StatusCommand::class, SignInCommand::class, SignOutCommand::class, CheckoutCommand::class]);
            }
        }

        $this->app->afterResolving('router', static function (Router $router): void {
            $router->aliasMiddleware('sponsorkit', RequireSupporter::class);
        });
        if ($this->app->resolved('router')) {
            $this->app['router']->aliasMiddleware('sponsorkit', RequireSupporter::class);
        }

        // Macros are static: resolve through the current container, not the one that registered them.
        Request::macro('sponsorkit', function (): ?ContributionResult {
            /** @var Request $this */
            return \Illuminate\Container\Container::getInstance()->make(SessionVerifier::class)->fromRequest($this);
        });

        $this->callAfterResolving('blade.compiler', function (): void {
            Blade::if('sponsorkit', static function (string ...$requirements): bool {
                $app = \Illuminate\Container\Container::getInstance();
                try {
                    $result = $app->make(SessionVerifier::class)->fromRequest($app->make('request'));
                } catch (SponsorkitError $e) {
                    report($e);
                    return false;
                }
                return SessionVerifier::matches($result, array_values($requirements));
            });
        });
    }

    /**
     * Build the SDK client from `config('sponsorkit')`.
     *
     * @param array<string, mixed> $overrides Config keys to replace, e.g. `['mock' => 'active-monthly']`.
     */
    public static function client(Container $app, array $overrides = []): Sponsorkit
    {
        $config = array_replace((array) $app['config']->get('sponsorkit', []), $overrides);

        $env = [];
        foreach (Sponsorkit::ENV_VARIABLES as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $env[$name] = $value;
            }
        }
        if (!empty($config['disabled'])) {
            $env['SPONSORKIT_DISABLE'] = '1';
        }

        $storage = match ($config['storage'] ?? 'file') {
            'cache' => new CacheStorage($app->make(CacheFactory::class)->store($config['session']['cache_store'] ?? null)),
            'memory' => new MemoryStorage(),
            'file', null => null,
            default => throw new SponsorkitError(SponsorkitError::INVALID_CONFIG, "Unknown sponsorkit.storage \"{$config['storage']}\" (file, cache or memory)"),
        };

        return new Sponsorkit(
            github: self::blankToNull($config['github'] ?? null),
            openCollective: self::blankToNull($config['open_collective'] ?? null),
            appName: self::blankToNull($config['app_name'] ?? null),
            cacheTtl: $config['cache_ttl'] ?? 3600,
            mock: self::blankToNull($config['mock'] ?? null),
            storage: $storage,
            storageDir: self::blankToNull($config['storage_dir'] ?? null),
            apiBaseUrl: self::blankToNull($config['api_base_url'] ?? null),
            siteBaseUrl: self::blankToNull($config['site_base_url'] ?? null),
            signInMethod: $config['sign_in_method'] ?? 'auto',
            env: $env,
            requestTimeout: $config['request_timeout'] ?? 30,
            transport: self::transport($app, $config),
        );
    }

    /**
     * Build the session verifier from `config('sponsorkit')`.
     *
     * @param array<string, mixed> $overrides Config keys to replace.
     */
    public static function verifier(Container $app, array $overrides = []): SessionVerifier
    {
        $config = array_replace((array) $app['config']->get('sponsorkit', []), $overrides);
        $session = (array) ($config['session'] ?? []);

        $options = ['requestTimeout' => $config['request_timeout'] ?? 30];
        if (($api = self::blankToNull($config['api_base_url'] ?? null)) !== null) {
            $options['apiBaseUrl'] = $api;
        }
        if (($transport = self::transport($app, $config)) !== null) {
            $options['transport'] = $transport;
        }
        $ttl = (int) ($session['cache_ttl'] ?? 60);

        return new SessionVerifier(
            targets: [
                'github' => self::blankToNull($config['github'] ?? null),
                'openCollective' => self::blankToNull($config['open_collective'] ?? null),
            ],
            options: $options,
            cache: $ttl > 0 ? $app->make(CacheFactory::class)->store($session['cache_store'] ?? null) : null,
            cacheTtl: $ttl,
            mock: self::blankToNull($config['mock'] ?? null),
            header: $session['header'] ?? 'X-Sponsorkit-Session',
            cookie: self::blankToNull($session['cookie'] ?? null),
        );
    }

    /** @param array<string, mixed> $config */
    private static function transport(Container $app, array $config): ?HttpTransport
    {
        $client = $config['http_client'] ?? null;
        $client ??= class_exists(\GuzzleHttp\Client::class) ? 'laravel' : 'curl';
        return match ($client) {
            'laravel' => new LaravelTransport($app->make(HttpFactory::class)),
            'curl' => null,
            default => throw new SponsorkitError(SponsorkitError::INVALID_CONFIG, "Unknown sponsorkit.http_client \"{$client}\" (laravel or curl)"),
        };
    }

    private static function blankToNull(mixed $value): mixed
    {
        return is_string($value) && trim($value) === '' ? null : $value;
    }
}
