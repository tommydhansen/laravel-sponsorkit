<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Tests;

use Sponsorkit\Laravel\Facades\Sponsorkit;

final class CommandsTest extends TestCase
{
    public function testStatusShowsContributions(): void
    {
        Sponsorkit::fake('active-monthly');

        $this->artisan('sponsorkit:status')
            ->expectsOutputToContain('github:octocat (mock)')
            ->expectsOutputToContain('5.00 USD')
            ->assertSuccessful();
    }

    public function testStatusWhenSignedOut(): void
    {
        Sponsorkit::fake('signed-out');

        $this->artisan('sponsorkit:status')->expectsOutputToContain('Not signed in')->assertSuccessful();
    }

    public function testSignInAndOut(): void
    {
        $client = Sponsorkit::fake('signed-out');

        $this->artisan('sponsorkit:sign-in')->expectsOutputToContain('Signed in')->assertSuccessful();
        $this->assertTrue($client->isSignedIn());

        $this->artisan('sponsorkit:sign-out')->assertSuccessful();
        $this->assertFalse($client->isSignedIn());
    }

    public function testCheckoutUrl(): void
    {
        $this->artisan('sponsorkit:checkout', ['--url' => true, '--amount' => '500', '--frequency' => 'monthly'])
            ->expectsOutputToContain('/checkout/?targets=github%3Aoctocat')
            ->assertSuccessful();
    }

    public function testCheckoutInMockMode(): void
    {
        Sponsorkit::fake('none');
        $this->artisan('sponsorkit:checkout')->expectsOutputToContain('Thank you')->assertSuccessful();
    }

    public function testCheckoutRejectsBadAmounts(): void
    {
        $this->artisan('sponsorkit:checkout', ['--url' => true, '--amount' => '5.00'])->assertFailed();
    }
}
