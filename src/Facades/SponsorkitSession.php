<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Sponsorkit\Laravel\SessionVerifier;

/**
 * Verifies forwarded Sponsorkit session tokens (web backends).
 *
 * @method static \Sponsorkit\ContributionResult verify(string $token)
 * @method static string|null token(\Illuminate\Http\Request $request)
 * @method static \Sponsorkit\ContributionResult|null fromRequest(\Illuminate\Http\Request $request)
 *
 * @see SessionVerifier
 */
final class SponsorkitSession extends Facade
{
    /**
     * Answer every non-empty token with a mock preset, e.g. in feature tests. `signed-out` rejects every token.
     *
     * @param string|array<string, mixed> $mock A preset name or `['contributions' => [...]]`.
     */
    public static function fake(string|array $mock = 'active-monthly'): SessionVerifier
    {
        $verifier = static::getFacadeApplication()->make(SessionVerifier::class)->withMock($mock);
        static::swap($verifier);
        return $verifier;
    }

    protected static function getFacadeAccessor(): string
    {
        return SessionVerifier::class;
    }
}
