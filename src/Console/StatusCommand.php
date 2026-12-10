<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Console;

use Illuminate\Console\Command;
use Sponsorkit\Sponsorkit;

final class StatusCommand extends Command
{
    protected $signature = 'sponsorkit:status
        {--refresh : Skip the local cache}
        {--json : Print the result as JSON}';

    protected $description = 'Show what the signed-in user has contributed';

    public function handle(Sponsorkit $sponsorkit): int
    {
        $fc = $sponsorkit->getFinancialContribution($this->option('refresh') ? 0 : null);

        if ($this->option('json')) {
            $this->line((string) json_encode($fc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }

        $this->line('Targets: ' . implode(', ', $fc->targets) . ($fc->mock ? ' (mock)' : '') . ($fc->disabled ? ' (disabled)' : ''));
        if (!$fc->signedIn) {
            $this->line('Not signed in. Run <info>sponsorkit:sign-in</info>.');
            return self::SUCCESS;
        }
        if ($fc->supporter !== null) {
            $this->line("Supporter: {$fc->supporter->id}");
        }
        if ($fc->contributions === []) {
            $this->line('No contributions yet.');
        } else {
            $rows = [];
            foreach ($fc->contributions as $c) {
                $rows[] = [$c->provider, $c->target, $c->status, $c->frequency, sprintf('%.2f %s', $c->amount->value / 100, $c->amount->currency), $c->via];
            }
            $this->table(['Provider', 'Target', 'Status', 'Frequency', 'Amount', 'Via'], $rows);
        }
        if ($fc->stale || $fc->fromCache) {
            $this->line('<comment>' . ($fc->stale ? 'Some data is stale (a provider was unreachable).' : 'Served from the local cache.') . '</comment>');
        }
        return self::SUCCESS;
    }
}
