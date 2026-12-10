<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Sponsorkit\Laravel\Facades\SponsorkitSession;

final class MiddlewareTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/pro', fn (Request $r) => 'hi ' . $r->sponsorkit()?->supporter?->id)->middleware('sponsorkit');
        $router->get('/monthly-oc', fn () => 'ok')->middleware('sponsorkit:recurring,open-collective');
        $router->get('/view', fn () => Blade::render('@sponsorkit thanks @else support us @endsponsorkit'));
    }

    public function testLetsActiveSupportersThrough(): void
    {
        Http::fake(['*' => Http::response(self::apiResult())]);

        $this->get('/pro', ['X-Sponsorkit-Session' => 'sks_good'])
            ->assertOk()
            ->assertSee('hi ');
        Http::assertSentCount(1); // the middleware's result is reused by $request->sponsorkit()
    }

    public function testRequiresAToken(): void
    {
        Http::preventStrayRequests();
        $this->getJson('/pro')->assertUnauthorized();
    }

    public function testRejectsInvalidTokens(): void
    {
        Http::fake(['*' => Http::response(['code' => 'session_invalid'], 401)]);
        $this->getJson('/pro', ['X-Sponsorkit-Session' => 'sks_bad'])->assertUnauthorized();
    }

    public function testForbidsSignedInUsersWithoutAnActiveContribution(): void
    {
        Http::fake(['*' => Http::response(self::apiResult('cancelled'))]);
        $this->getJson('/pro', ['X-Sponsorkit-Session' => 'sks_good'])->assertForbidden();
    }

    public function testChecksRequirements(): void
    {
        SponsorkitSession::fake('active-monthly'); // a GitHub sponsorship
        $this->getJson('/monthly-oc', ['X-Sponsorkit-Session' => 'sks_good'])->assertForbidden();
    }

    public function testReturns503WithRetryAfterWhenTheApiIsDown(): void
    {
        Http::fake(['*' => Http::response('', 503, ['Retry-After' => '42'])]);
        $this->getJson('/pro', ['X-Sponsorkit-Session' => 'sks_good'])
            ->assertStatus(503)
            ->assertHeader('Retry-After', '42');
    }

    public function testBladeDirective(): void
    {
        SponsorkitSession::fake('active-monthly');
        $this->get('/view', ['X-Sponsorkit-Session' => 'sks_good'])->assertSee('thanks')->assertDontSee('support us');
        $this->get('/view')->assertSee('support us');
    }

    public function testBladeDirectiveTreatsOutagesAsNotASupporter(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->get('/view', ['X-Sponsorkit-Session' => 'sks_good'])->assertOk()->assertSee('support us');
    }
}
