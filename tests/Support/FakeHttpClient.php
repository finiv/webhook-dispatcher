<?php

declare(strict_types=1);

namespace WebhookDispatcher\Tests\Support;

use RuntimeException;
use WebhookDispatcher\HttpClient;
use WebhookDispatcher\HttpResponse;

/**
 * Scripted HTTP client for tests: queue up the responses each attempt should get
 * (an HttpResponse to return, or a Throwable to throw as a transport failure) and
 * inspect what was actually sent afterwards.
 */
final class FakeHttpClient implements HttpClient
{
    /** @var list<HttpResponse|\Throwable> */
    private array $scripted;

    /** @var list<array{url: string, body: string, headers: array<string, string>}> */
    public array $sent = [];

    public function __construct(HttpResponse|\Throwable ...$scripted)
    {
        $this->scripted = $scripted;
    }

    public function post(string $url, string $body, array $headers): HttpResponse
    {
        $this->sent[] = ['url' => $url, 'body' => $body, 'headers' => $headers];

        $next = array_shift($this->scripted);
        if ($next === null) {
            throw new RuntimeException('FakeHttpClient ran out of scripted responses');
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }
}
