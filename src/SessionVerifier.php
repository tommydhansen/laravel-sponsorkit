<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Sponsorkit\Contribution;
use Sponsorkit\ContributionResult;
use Sponsorkit\Http\HttpTransport;
use Sponsorkit\Server;
use Sponsorkit\Sponsorkit;
use Sponsorkit\SponsorkitError;

/**
 * Verifies the Sponsorkit session tokens (`sks_…`) your frontend or CLI forwards to your Laravel backend.
 *
 * Wraps {@see Server::verifySession()} with the targets from `config/sponsorkit.php`, a short cache keyed by a
 * hash of the token, and helpers that read the token from a request.
 */
final class SessionVerifier
{
    /** The request attribute that holds the verified result (or null) once a request was checked. */
    public const REQUEST_ATTRIBUTE = 'sponsorkit';

    /** Requirements understood by {@see matches()} besides a provider name. */
    public const REQUIREMENTS = ['recurring', 'one_time', 'direct', 'github', 'open-collective'];

    /**
     * @param array{github?: string|null, openCollective?: string|null} $targets
     * @param array<string, mixed> $options Extra named arguments for {@see Server::verifySession()}.
     * @param string|array<string, mixed>|null $mock
     */
    public function __construct(
        private array $targets,
        private array $options = [],
        private ?Repository $cache = null,
        private int $cacheTtl = 60,
        private string|array|null $mock = null,
        private string $header = 'X-Sponsorkit-Session',
        private ?string $cookie = 'sponsorkit_session',
    ) {
        $this->targets = array_filter($targets, static fn ($v): bool => is_string($v) && trim($v) !== '');
    }

    /** A copy that answers every non-empty token with a mock preset (see the SDK's mock mode). */
    public function withMock(string|array|null $mock): self
    {
        $copy = clone $this;
        $copy->mock = $mock;
        return $copy;
    }

    /**
     * Verify a token and return the supporter's live contributions.
     *
     * @throws SponsorkitError `session_invalid`, `targets_mismatch`, `invalid_config` or `network_error`
     *     (with `retryAfter` when the API sent `Retry-After`).
     */
    public function verify(string $token): ContributionResult
    {
        $token = trim($token);
        if ($this->mock !== null) {
            return $this->mockResult($token);
        }
        $key = 'sponsorkit:session:' . hash('sha256', $token . '|' . implode(',', $this->targets));
        if ($this->cache !== null && $this->cacheTtl > 0 && is_string($cached = $this->cache->get($key))) {
            try {
                return ContributionResult::fromArray(json_decode($cached, true, 512, JSON_THROW_ON_ERROR))
                    ->with(fromCache: true);
            } catch (\JsonException|\UnexpectedValueException) {
                $this->cache->forget($key);
            }
        }
        $result = Server::verifySession($token, $this->targets, ...$this->options);
        if ($this->cache !== null && $this->cacheTtl > 0) {
            $this->cache->put($key, json_encode($result, JSON_THROW_ON_ERROR), $this->cacheTtl);
        }
        return $result;
    }

    /** The session token sent with a request (the configured header, then the cookie), or null. */
    public function token(Request $request): ?string
    {
        $value = $request->headers->get($this->header);
        if ((!is_string($value) || trim($value) === '') && $this->cookie !== null && $this->cookie !== '') {
            $value = $request->cookie($this->cookie);
        }
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * The verified result for a request, or null when it has no token or the token is invalid or for other
     * targets. The answer is remembered on the request.
     *
     * @throws SponsorkitError `network_error` when the API cannot be reached, `invalid_config` for bad targets.
     */
    public function fromRequest(Request $request): ?ContributionResult
    {
        if ($request->attributes->has(self::REQUEST_ATTRIBUTE)) {
            return $request->attributes->get(self::REQUEST_ATTRIBUTE);
        }
        $token = $this->token($request);
        $result = null;
        if ($token !== null) {
            try {
                $result = $this->verify($token);
            } catch (SponsorkitError $e) {
                if (!in_array($e->errorCode(), [SponsorkitError::SESSION_INVALID, SponsorkitError::TARGETS_MISMATCH], true)) {
                    throw $e;
                }
            }
        }
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $result);
        return $result;
    }

    /**
     * Whether a result has at least one active contribution that meets every requirement:
     * `recurring`, `one_time`, `direct` or a provider (`github`, `open-collective`).
     *
     * @param list<string> $requirements
     */
    public static function matches(?ContributionResult $result, array $requirements = []): bool
    {
        if ($result === null) {
            return false;
        }
        foreach ($requirements as $requirement) {
            if (!in_array($requirement, self::REQUIREMENTS, true)) {
                throw new \InvalidArgumentException(
                    "Unknown Sponsorkit requirement \"{$requirement}\" (expected one of: " . implode(', ', self::REQUIREMENTS) . ')',
                );
            }
        }
        foreach ($result->active() as $contribution) {
            if (self::meets($contribution, $requirements)) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $requirements */
    private static function meets(Contribution $c, array $requirements): bool
    {
        foreach ($requirements as $requirement) {
            $ok = match ($requirement) {
                'recurring', 'one_time' => $c->kind === $requirement,
                'direct' => $c->via === 'direct',
                default => $c->provider === $requirement,
            };
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    private function mockResult(string $token): ContributionResult
    {
        if ($token === '') {
            throw new SponsorkitError(SponsorkitError::SESSION_INVALID, 'No session token was given');
        }
        $client = new Sponsorkit(
            github: $this->targets['github'] ?? null,
            openCollective: $this->targets['openCollective'] ?? null,
            mock: $this->mock,
            env: [],
        );
        $result = $client->getFinancialContribution();
        if (!$result->signedIn) {
            throw new SponsorkitError(SponsorkitError::SESSION_INVALID, 'The mock preset is signed out');
        }
        return $result;
    }
}
