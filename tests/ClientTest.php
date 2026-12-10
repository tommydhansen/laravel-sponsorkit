<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Tests;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Sponsorkit\Laravel\Facades\Sponsorkit;
use Sponsorkit\Laravel\LaravelTransport;
use Sponsorkit\Laravel\Storage\CacheStorage;
use Sponsorkit\Sponsorkit as Client;
use Sponsorkit\SponsorkitError;

final class ClientTest extends TestCase
{
    public function testBuildsTheClientFromConfig(): void
    {
        config(['sponsorkit.open_collective' => 'my-project']);

        $this->assertSame(['github:octocat', 'open-collective:my-project'], Sponsorkit::targets());
        $this->assertSame($this->app->make(Client::class), $this->app->make('sponsorkit'));
        $this->assertFalse(Sponsorkit::isSignedIn());
    }

    public function testFakeSwapsInMockMode(): void
    {
        Http::preventStrayRequests();
        Sponsorkit::fake('active-monthly');

        $this->assertTrue(Sponsorkit::isMock());
        $this->assertCount(1, Sponsorkit::getFinancialContribution()->active());
    }

    public function testConfigDisables(): void
    {
        config(['sponsorkit.disabled' => true]);
        $this->assertTrue(Sponsorkit::isDisabled());
    }

    public function testCacheStorageRoundTrips(): void
    {
        $storage = new CacheStorage(Cache::store('array'));
        $this->assertNull($storage->read('k'));
        $storage->write('k', '{"a":1}');
        $this->assertSame('{"a":1}', $storage->read('k'));
        $storage->delete('k');
        $this->assertNull($storage->read('k'));
    }

    public function testRejectsUnknownStorage(): void
    {
        config(['sponsorkit.storage' => 'redis']);
        $this->expectException(SponsorkitError::class);
        $this->app->make(Client::class);
    }

    public function testLaravelTransportMapsResponsesAndConnectionErrors(): void
    {
        Http::fake([
            'https://ok.test/*' => Http::response('{"x":1}', 418, ['Sponsorkit-Request-Id' => 'req_1']),
            'https://down.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('refused'),
        ]);
        $transport = new LaravelTransport($this->app->make(\Illuminate\Http\Client\Factory::class));

        $response = $transport->send('POST', 'https://ok.test/a', ['Content-Type' => 'application/json'], '{}', 5);
        $this->assertSame(418, $response->status);
        $this->assertSame('req_1', $response->header('sponsorkit-request-id'));
        $this->assertSame(['x' => 1], $response->json());

        $this->expectException(\Sponsorkit\Http\TransportException::class);
        $transport->send('GET', 'https://down.test/a', [], null, 5);
    }
}
