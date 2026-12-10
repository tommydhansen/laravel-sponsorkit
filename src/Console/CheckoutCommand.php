<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Console;

use Illuminate\Console\Command;
use Sponsorkit\CheckoutResult;
use Sponsorkit\Sponsorkit;
use Sponsorkit\SponsorkitError;

final class CheckoutCommand extends Command
{
    protected $signature = 'sponsorkit:checkout
        {--provider= : github or open-collective}
        {--amount= : Amount in minor units, e.g. 500 for 5.00}
        {--currency= : Three-letter currency code}
        {--frequency= : one_time, monthly or yearly}
        {--url : Only print the checkout link}';

    protected $description = 'Open the checkout to contribute, and wait for the contribution';

    public function handle(Sponsorkit $sponsorkit): int
    {
        $amount = $this->option('amount');
        if ($amount !== null && !ctype_digit((string) $amount)) {
            $this->error('--amount must be a whole number of minor units, e.g. 500');
            return self::INVALID;
        }
        $args = [
            'provider' => $this->option('provider') ?: null,
            'amount' => $amount === null ? null : (int) $amount,
            'currency' => $this->option('currency') ?: null,
            'frequency' => $this->option('frequency') ?: null,
        ];
        try {
            if ($this->option('url')) {
                $this->line($sponsorkit->checkoutUrl(...$args));
                return self::SUCCESS;
            }
            $this->line('Opening the checkout in your browser…');
            $result = $sponsorkit->openCheckout(...$args);
        } catch (SponsorkitError $e) {
            $this->error("Checkout failed ({$e->errorCode()}): {$e->getMessage()}");
            return self::FAILURE;
        }
        if ($result->status === CheckoutResult::CONTRIBUTED) {
            $this->info('Thank you for your contribution!');
        } else {
            $this->line('No new contribution showed up yet. It can take a few minutes; check with sponsorkit:status.');
        }
        return self::SUCCESS;
    }
}
