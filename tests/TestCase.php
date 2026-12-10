<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Sponsorkit\Laravel\SponsorkitServiceProvider;
use Sponsorkit\Sponsorkit;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [SponsorkitServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Sponsorkit' => \Sponsorkit\Laravel\Facades\Sponsorkit::class,
            'SponsorkitSession' => \Sponsorkit\Laravel\Facades\SponsorkitSession::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('sponsorkit.github', 'octocat');
        $app['config']->set('sponsorkit.storage', 'memory');
        $app['config']->set('sponsorkit.mock', null);
        $app['config']->set('sponsorkit.api_base_url', 'https://api.test');
    }

    /** The API's answer for a token, built from an SDK mock preset. @return array<string, mixed> */
    protected static function apiResult(string $preset = 'active-monthly', string $github = 'octocat'): array
    {
        $result = (new Sponsorkit(github: $github, mock: $preset, env: []))->getFinancialContribution();
        return $result->with(mock: false, fetchedAt: '2026-12-10T12:00:00Z')->toArray();
    }
}
