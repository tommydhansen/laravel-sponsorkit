<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Sponsorkit\Laravel\SponsorkitServiceProvider;

/**
 * The SDK client for the current user of this machine (console and desktop apps).
 *
 * @method static \Sponsorkit\ContributionResult getFinancialContribution(int|float|null $cacheTtl = null)
 * @method static bool isSignedIn()
 * @method static \Sponsorkit\ContributionResult signIn(?string $provider = null, ?string $method = null, int|float|null $timeout = null, ?\Sponsorkit\Cancellation $cancel = null)
 * @method static string checkoutUrl(?string $provider = null, ?int $amount = null, ?string $currency = null, ?string $frequency = null)
 * @method static \Sponsorkit\CheckoutResult openCheckout(?string $provider = null, ?int $amount = null, ?string $currency = null, ?string $frequency = null, int|float $timeout = 600, ?\Sponsorkit\Cancellation $cancel = null, ?string $method = null, int|float|null $pollInterval = null)
 * @method static void signOut()
 * @method static \Sponsorkit\Nag nag(string $id, int $every = 10, string|int|float|\DateInterval|null $orEvery = null)
 * @method static list<string> targets()
 * @method static bool isDisabled()
 * @method static bool isMock()
 *
 * @see \Sponsorkit\Sponsorkit
 */
final class Sponsorkit extends Facade
{
    /**
     * Replace the client with one in mock mode (no network, no disk).
     *
     * @param string|array<string, mixed> $mock A preset name or `['contributions' => [...]]`.
     */
    public static function fake(string|array $mock = 'active-monthly'): \Sponsorkit\Sponsorkit
    {
        $client = SponsorkitServiceProvider::client(static::getFacadeApplication(), ['mock' => $mock]);
        static::swap($client);
        return $client;
    }

    protected static function getFacadeAccessor(): string
    {
        return \Sponsorkit\Sponsorkit::class;
    }
}
