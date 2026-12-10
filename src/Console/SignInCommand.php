<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Console;

use Illuminate\Console\Command;
use Sponsorkit\Sponsorkit;
use Sponsorkit\SponsorkitError;

final class SignInCommand extends Command
{
    protected $signature = 'sponsorkit:sign-in
        {--provider= : github or open-collective}
        {--paste : Copy a code back instead of using a local callback (for SSH sessions)}';

    protected $description = 'Sign in with GitHub or Open Collective to link your contributions';

    public function handle(Sponsorkit $sponsorkit): int
    {
        try {
            $fc = $sponsorkit->signIn(
                provider: $this->option('provider') ?: null,
                method: $this->option('paste') ? 'paste' : null,
            );
        } catch (SponsorkitError $e) {
            $this->error("Sign-in failed ({$e->errorCode()}): {$e->getMessage()}");
            return self::FAILURE;
        }
        $active = count($fc->active());
        $this->info($active > 0 ? "Signed in. Thank you for your support! ({$active} active)" : 'Signed in. No active contributions yet.');
        return self::SUCCESS;
    }
}
