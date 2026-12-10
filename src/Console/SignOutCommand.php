<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Console;

use Illuminate\Console\Command;
use Sponsorkit\Sponsorkit;

final class SignOutCommand extends Command
{
    protected $signature = 'sponsorkit:sign-out';

    protected $description = 'Forget the Sponsorkit session on this machine';

    public function handle(Sponsorkit $sponsorkit): int
    {
        $sponsorkit->signOut();
        $this->info('Signed out.');
        return self::SUCCESS;
    }
}
