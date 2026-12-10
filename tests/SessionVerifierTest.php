<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Tests;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Sponsorkit\Laravel\Facades\SponsorkitSession;
use Sponsorkit\Laravel\SessionVerifier;
use Sponsorkit\SponsorkitError;

final class SessionVerifierTest extends TestCase
{
    public function testVerifiesThroughLaravelsHttpClientAndCaches(): void
    {
        Http::fake(['https://api.test/api/v1/contributions' => Http::response(self::apiResult())]);

        $first = SponsorkitSession::verify('sks_good');
        $second = SponsorkitSession::verify('sks_good');

        $this->assertCount(1, $first->active());
        $this->assertFalse($first->fromCache);
        $this->assertTrue($second->fromCache);
        $this->assertSame($first->contributions[0]->id, $second->contributions[0]->id);
        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $r): bool => $r->hasHeader('Authorization', 'Bearer sks_good'));
    }

    public function testCachingCanBeTurnedOff(): void
    {
        config(['sponsorkit.session.cache_ttl' => 0]);
        Http::fake(['*' => Http::response(self::apiResult())]);

        SponsorkitSession::verify('sks_good');
        SponsorkitSession::verify('sks_good');

        Http::assertSentCount(2);
    }

    public function testRejectsInvalidSessions(): void
    {
        Http::fake(['*' => Http::response(['type' => 'about:blank', 'code' => 'session_invalid'], 401)]);

        $this->expectSponsorkitError(SponsorkitError::SESSION_INVALID, fn () => SponsorkitSession::verify('sks_bad'));
    }

    public function testRejectsSessionsForOtherTargets(): void
    {
        Http::fake(['*' => Http::response(self::apiResult('active-monthly', 'someone-else'))]);

        $this->expectSponsorkitError(SponsorkitError::TARGETS_MISMATCH, fn () => SponsorkitSession::verify('sks_other'));
    }

    public function testNetworkErrorsCarryRetryAfter(): void
    {
        Http::fake(['*' => Http::response('', 503, ['Retry-After' => '30'])]);

        try {
            SponsorkitSession::verify('sks_good');
            $this->fail('Expected a network_error');
        } catch (SponsorkitError $e) {
            $this->assertSame(SponsorkitError::NETWORK_ERROR, $e->errorCode());
            $this->assertSame(30.0, $e->retryAfter);
        }
    }

    public function testReadsTheTokenFromTheHeaderThenTheCookie(): void
    {
        $verifier = $this->app->make(SessionVerifier::class);

        $this->assertSame('sks_h', $verifier->token(Request::create('/', 'GET', server: ['HTTP_X_SPONSORKIT_SESSION' => ' sks_h '])));
        $this->assertSame('sks_c', $verifier->token(Request::create('/', 'GET', cookies: ['sponsorkit_session' => 'sks_c'])));
        $this->assertNull($verifier->token(Request::create('/')));
    }

    public function testRequestMacroReturnsNullForMissingOrInvalidTokens(): void
    {
        Http::fake(['*' => Http::response(['code' => 'session_invalid'], 401)]);

        $this->assertNull(Request::create('/')->sponsorkit());
        $this->assertNull(Request::create('/', server: ['HTTP_X_SPONSORKIT_SESSION' => 'sks_bad'])->sponsorkit());
        $this->assertNull(Request::create('/', server: ['HTTP_X_SPONSORKIT_SESSION' => 'not-a-token'])->sponsorkit());
    }

    public function testFakeAnswersAnyTokenWithAPreset(): void
    {
        Http::preventStrayRequests();
        SponsorkitSession::fake('one-time');

        $result = SponsorkitSession::verify('anything');
        $this->assertTrue($result->mock);
        $this->assertSame('one_time', $result->contributions[0]->kind);

        SponsorkitSession::fake('signed-out');
        $this->expectSponsorkitError(SponsorkitError::SESSION_INVALID, fn () => SponsorkitSession::verify('anything'));
    }

    public function testMatchesRequirements(): void
    {
        SponsorkitSession::fake('active-monthly');
        $result = SponsorkitSession::verify('sks_x');

        $this->assertTrue(SessionVerifier::matches($result));
        $this->assertTrue(SessionVerifier::matches($result, ['recurring', 'github', 'direct']));
        $this->assertFalse(SessionVerifier::matches($result, ['one_time']));
        $this->assertFalse(SessionVerifier::matches($result, ['open-collective']));
        $this->assertFalse(SessionVerifier::matches(null));
        $this->expectException(\InvalidArgumentException::class);
        SessionVerifier::matches($result, ['gold']);
    }

    private function expectSponsorkitError(string $code, callable $call): void
    {
        try {
            $call();
            $this->fail("Expected {$code}");
        } catch (SponsorkitError $e) {
            $this->assertSame($code, $e->errorCode());
        }
    }
}
