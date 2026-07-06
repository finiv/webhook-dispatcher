<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * Minimal outbound-HTTP contract the dispatcher depends on.
 *
 * Keeping this an interface is what makes the delivery logic testable without a
 * network: production uses the Laravel adapter (Guzzle under the hood), tests use
 * a fake that returns canned responses and records what was sent.
 */
interface HttpClient
{
    /**
     * POST a raw body. Must NOT throw on a non-2xx response — return it. A thrown
     * exception is reserved for transport failures (timeout, DNS, connection
     * refused), which the dispatcher treats as a retryable delivery failure.
     *
     * @param array<string, string> $headers
     */
    public function post(string $url, string $body, array $headers): HttpResponse;
}
