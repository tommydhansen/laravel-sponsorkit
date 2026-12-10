# sponsorkit/laravel

Laravel integration for [Sponsorkit](https://github.com/ffMathy/sponsorkit): verify supporters in middleware, gate Blade views, and
sign in from Artisan. It wraps the [PHP SDK](https://github.com/ffMathy/sponsorkit/tree/main/sdks/php) (`sponsorkit/sponsorkit`) with config,
a service provider, facades and Laravel-native caching and HTTP.

```php
Route::get('/pro/export', ExportController::class)->middleware('sponsorkit');
```

- Laravel 10–13, PHP 8.1+.
- No account, API key or webhook, like the rest of Sponsorkit.
- Requests go through Laravel's HTTP client when Guzzle is installed, so `Http::fake()` covers them.

## Install

```sh
composer require sponsorkit/laravel
php artisan vendor:publish --tag=sponsorkit-config
```

```dotenv
SPONSORKIT_GITHUB=octocat
SPONSORKIT_OPEN_COLLECTIVE=my-project
```

Package discovery registers the service provider and the `Sponsorkit` and `SponsorkitSession` facades.

## Web apps: verify forwarded sessions

A supporter signs in through your frontend or CLI (with the JS SDK, for example), which then sends its session
token (`sks_…`) to your backend in the `X-Sponsorkit-Session` header or the `sponsorkit_session` cookie. Read
[Verify supporters on your backend](https://ffmathy.github.io/sponsorkit/docs/guides/backend-verification/) for
how this works and why it can't be forged.

### Middleware

```php
Route::middleware('sponsorkit')->group(function () {
    Route::get('/pro', ...);                                 // any active contribution
});

Route::get('/monthly', ...)->middleware('sponsorkit:recurring');
Route::get('/gh', ...)->middleware('sponsorkit:github,direct');
```

| Response | When |
|---|---|
| `401` | No token, an invalid or expired one, or one issued for other targets |
| `403` | Signed in, but no active contribution meeting the requirements |
| `503` + `Retry-After` | The Sponsorkit API could not be reached |

Requirements (all must hold for one active contribution): `recurring`, `one_time`, `direct` (not via an
organization), `github`, `open-collective`.

### In code

```php
$fc = $request->sponsorkit();          // ?ContributionResult, null without a valid token
if ($fc && $fc->active() !== []) { ... }

use Sponsorkit\Laravel\Facades\SponsorkitSession;

$fc = SponsorkitSession::verify($token); // throws SponsorkitError: session_invalid, targets_mismatch, network_error
```

`$request->sponsorkit()` remembers its answer for the request, so the middleware, your controller and Blade share
one check. It throws `network_error` when the API is down, so you can choose how to degrade.

Verified results are cached for `session.cache_ttl` seconds (default 60) in your cache store, keyed by a hash of
the token. Set it to `0` to verify on every request.

### Blade

```blade
@sponsorkit
    Thanks for your support!
@else
    <a href="...">Become a sponsor</a>
@endsponsorkit

@sponsorkit('recurring') ... @endsponsorkit
```

The directive treats an unreachable API as "not a supporter" and reports the error.

### Cookies

Laravel encrypts cookies, and a cookie your frontend's JavaScript sets isn't encrypted. If you send the token as a
cookie, exclude it from encryption:

```php
// bootstrap/app.php (Laravel 11+)
->withMiddleware(fn (Middleware $m) => $m->encryptCookies(except: ['sponsorkit_session']))
```

On Laravel 10, add it to `$except` in `App\Http\Middleware\EncryptCookies`.

## Console and desktop apps

The `Sponsorkit` facade is the SDK client for the person using *this machine*: Laravel Zero CLIs, NativePHP apps,
your own Artisan commands. Don't use it on a web server, where one shared client would mix users up.

```php
use Sponsorkit\Laravel\Facades\Sponsorkit;

$fc = Sponsorkit::getFinancialContribution();
if ($fc->signedIn && $fc->active() === []) {
    $this->line('Enjoying this? Support it: ' . Sponsorkit::checkoutUrl(frequency: 'monthly'));
}
```

Every SDK method is available. See the [PHP SDK README](https://github.com/ffMathy/sponsorkit/tree/main/sdks/php#api).

| Command | What it does |
|---|---|
| `sponsorkit:sign-in [--provider=] [--paste]` | Sign in in the browser (or paste a code over SSH) |
| `sponsorkit:status [--refresh] [--json]` | Show the signed-in user's contributions |
| `sponsorkit:checkout [--amount=] [--currency=] [--frequency=] [--provider=] [--url]` | Open the checkout and wait, or print its link |
| `sponsorkit:sign-out` | Forget the session on this machine |

Set `'commands' => false` in the config to keep them out of your app's command list.

The client keeps its state in the per-user config directory by default (`storage => 'file'`). Use `'cache'` to
keep it in a Laravel cache store, or `'memory'` to keep nothing.

## Configuration

| Key | Env | Default | Meaning |
|---|---|---|---|
| `github`, `open_collective` | `SPONSORKIT_GITHUB`, `SPONSORKIT_OPEN_COLLECTIVE` | – | The account(s) you receive sponsorships on. At least one. |
| `mock` | `SPONSORKIT_MOCK` | – | A mock preset for the client and the verifier (see below). |
| `disabled` | `SPONSORKIT_DISABLE` | `false` | Turns the client off. Doesn't affect backend verification. |
| `session.header` / `session.cookie` | – | `X-Sponsorkit-Session` / `sponsorkit_session` | Where the token is read from. Set the cookie to `null` to ignore cookies. |
| `session.cache_ttl` | `SPONSORKIT_VERIFY_CACHE_TTL` | `60` | Seconds a verified result is cached. `0` turns it off. |
| `session.cache_store` | `SPONSORKIT_CACHE_STORE` | default store | The cache store for verified results and `storage => 'cache'`. |
| `app_name` | `SPONSORKIT_APP_NAME` | `APP_NAME` | Shown on the consent page. |
| `cache_ttl` | – | `3600` | The client's local cache, in seconds. |
| `storage` / `storage_dir` | `SPONSORKIT_STORAGE` / `SPONSORKIT_STORAGE_DIR` | `file` | The client's state: `file`, `cache` or `memory`. |
| `sign_in_method` | – | `auto` | `auto`, `loopback` or `paste`. |
| `commands` | – | `true` | Register the Artisan commands. |
| `http_client` | – | `laravel` if Guzzle is installed, else `curl` | How API requests are sent. |
| `request_timeout` | – | `30` | Seconds per HTTP request. |
| `api_base_url`, `site_base_url` | `SPONSORKIT_API_BASE_URL`, `SPONSORKIT_SITE_BASE_URL` | Sponsorkit's | For self-hosting and tests. |

## Testing your app

```php
use Sponsorkit\Laravel\Facades\Sponsorkit;
use Sponsorkit\Laravel\Facades\SponsorkitSession;

SponsorkitSession::fake('active-monthly');   // any non-empty token verifies as this supporter
$this->get('/pro', ['X-Sponsorkit-Session' => 'sks_test'])->assertOk();

SponsorkitSession::fake('signed-out');       // every token is rejected (401)

Sponsorkit::fake('none');                    // the client, signed in without contributions
```

Presets: `signed-out`, `none`, `active-monthly`, `one-time`, `cancelled`, `org`, or
`['contributions' => [...]]`. Setting `SPONSORKIT_MOCK` in `.env.testing` does the same for the whole suite.
Mock mode never touches the network. Because requests use Laravel's HTTP client, `Http::fake()` and
`Http::preventStrayRequests()` work too.

## Development

Until `sponsorkit/sponsorkit` is on Packagist, point Composer at a checkout of the Sponsorkit repository that
has the PHP SDK:

```sh
git clone -b php-sdk https://github.com/tommydhansen/sponsorkit.git sponsorkit-sdk   # or symlink an existing checkout
composer link-sdk     # adds a path repository to composer.json; don't commit that change
composer install
vendor/bin/phpunit
```

CI does the same, against the repository and branch set in `.github/workflows/ci.yml`.
