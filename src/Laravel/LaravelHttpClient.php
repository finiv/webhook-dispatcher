<?php

declare(strict_types=1);

namespace WebhookDispatcher\Laravel;

use Illuminate\Support\Facades\Http;
use WebhookDispatcher\HttpClient;
use WebhookDispatcher\HttpResponse;

/**
 * Adapts Laravel's HTTP client to the core {@see HttpClient} contract.
 *
 * A connection/timeout failure surfaces as an Illuminate exception, which is
 * exactly what the dispatcher wants: it lets the exception propagate out of
 * post() so the failure is treated as a retryable transport error.
 */
final class LaravelHttpClient implements HttpClient
{
    public function __construct(private readonly int $timeoutSeconds = 15)
    {
    }

    public function post(string $url, string $body, array $headers): HttpResponse
    {
        $response = Http::withHeaders($headers)
            ->timeout($this->timeoutSeconds)
            ->withBody($body, $headers['Content-Type'] ?? 'application/json')
            ->post($url);

        return new HttpResponse($response->status(), $response->body());
    }
}
