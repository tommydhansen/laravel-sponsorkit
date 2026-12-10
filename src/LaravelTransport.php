<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Sponsorkit\Http\HttpResponse;
use Sponsorkit\Http\HttpTransport;
use Sponsorkit\Http\TransportException;

/**
 * Sends the SDK's requests through Laravel's HTTP client, so `Http::fake()`, `Http::preventStrayRequests()`
 * and global middleware apply to them.
 */
final class LaravelTransport implements HttpTransport
{
    public function __construct(private readonly Factory $http)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): HttpResponse
    {
        $request = $this->http->withHeaders($headers)->withOptions([
            'allow_redirects' => false,
            'http_errors' => false,
            'timeout' => $timeout,
            'connect_timeout' => $timeout,
        ]);
        if ($body !== null) {
            $contentType = 'application/json';
            foreach ($headers as $name => $value) {
                if (strtolower($name) === 'content-type') {
                    $contentType = $value;
                }
            }
            $request = $request->withBody($body, $contentType);
        }
        try {
            $response = $request->send($method, $url);
        } catch (ConnectionException $e) {
            throw new TransportException($e->getMessage(), 0, $e);
        }
        $received = [];
        foreach ($response->headers() as $name => $values) {
            $received[(string) $name] = implode(', ', (array) $values);
        }
        return new HttpResponse($response->status(), $received, $response->body());
    }
}
