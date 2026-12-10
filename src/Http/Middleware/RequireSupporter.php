<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sponsorkit\Laravel\SessionVerifier;
use Sponsorkit\SponsorkitError;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when its forwarded Sponsorkit session belongs to an active supporter.
 *
 * ```php
 * Route::get('/pro', ...)->middleware('sponsorkit');                  // any active contribution
 * Route::get('/pro', ...)->middleware('sponsorkit:recurring,github'); // active, recurring, on GitHub
 * ```
 *
 * No token, or an invalid one: 401. Signed in without a matching contribution: 403. API unreachable: 503 with
 * `Retry-After`. The verified result is available afterwards through `$request->sponsorkit()`.
 */
final class RequireSupporter
{
    public function __construct(private readonly SessionVerifier $verifier)
    {
    }

    public function handle(Request $request, Closure $next, string ...$requirements): Response
    {
        try {
            $result = $this->verifier->fromRequest($request);
        } catch (SponsorkitError $e) {
            if ($e->errorCode() !== SponsorkitError::NETWORK_ERROR) {
                throw $e;
            }
            abort(503, 'Could not reach Sponsorkit. Try again later.', ['Retry-After' => (string) (int) ceil($e->retryAfter ?? 60)]);
        }
        if ($result === null) {
            abort(401, 'Sign in with Sponsorkit to continue.');
        }
        if (!SessionVerifier::matches($result, array_values($requirements))) {
            abort(403, 'This is for supporters.');
        }
        return $next($request);
    }
}
