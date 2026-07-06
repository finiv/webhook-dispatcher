<?php

declare(strict_types=1);

namespace WebhookDispatcher\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WebhookDispatcher\BackoffStrategy;
use WebhookDispatcher\Delivery;
use WebhookDispatcher\DeliveryStatus;
use WebhookDispatcher\HttpResponse;
use WebhookDispatcher\PdoDeliveryStore;
use WebhookDispatcher\Tests\Support\FakeHttpClient;
use WebhookDispatcher\WebhookDispatcher;
use WebhookDispatcher\WebhookSigner;

final class WebhookDispatcherTest extends TestCase
{
    private PdoDeliveryStore $store;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->store = new PdoDeliveryStore($pdo);
        $this->store->migrate();
    }

    private function dispatcher(FakeHttpClient $http, int $maxAttempts = 3): WebhookDispatcher
    {
        return new WebhookDispatcher(
            $http,
            $this->store,
            new WebhookSigner('whsec_test'),
            new BackoffStrategy(baseSeconds: 5, jitter: static fn (int $c): int => $c),
            maxAttempts: $maxAttempts,
        );
    }

    public function testSuccessfulDeliveryIsRecordedAndNotRetried(): void
    {
        $delivery = new Delivery('d1', 'https://x.test/hook', '{"event":"order.paid"}');
        $result = $this->dispatcher(new FakeHttpClient(new HttpResponse(200)))->dispatch($delivery);

        $this->assertTrue($result->delivered());
        $this->assertFalse($result->shouldRetry);
        $this->assertSame(DeliveryStatus::Delivered, $this->store->find('d1')->status);
        $this->assertSame(1, $this->store->find('d1')->attempts);
    }

    public function testEachRequestIsSignedAndCarriesTheAttemptNumber(): void
    {
        $http = new FakeHttpClient(new HttpResponse(200));
        $this->dispatcher($http)->dispatch(new Delivery('d1', 'https://x.test/hook', '{"a":1}'));

        $headers = $http->sent[0]['headers'];
        $this->assertStringStartsWith('t=', $headers['X-Webhook-Signature']);
        $this->assertStringContainsString('v1=', $headers['X-Webhook-Signature']);
        $this->assertSame('d1', $headers['X-Webhook-Id']);
        $this->assertSame('1', $headers['X-Webhook-Attempt']);
    }

    public function testServerErrorSchedulesARetryWithBackoff(): void
    {
        $delivery = new Delivery('d1', 'https://x.test/hook', '{"a":1}');
        $result = $this->dispatcher(new FakeHttpClient(new HttpResponse(500)))->dispatch($delivery);

        $this->assertFalse($result->delivered());
        $this->assertTrue($result->shouldRetry);
        $this->assertSame(5, $result->retryInSeconds); // retry 1, ceiling = base, jitter = ceiling

        $stored = $this->store->find('d1');
        $this->assertSame(DeliveryStatus::Pending, $stored->status);
        $this->assertSame(1, $stored->attempts);
        $this->assertSame(500, $stored->lastStatus);
        $this->assertNotNull($stored->nextAttemptAt);
    }

    public function testTransportFailureIsRetriedLikeAnErrorResponse(): void
    {
        $result = $this->dispatcher(new FakeHttpClient(new RuntimeException('cURL error 28: timeout')))
            ->dispatch(new Delivery('d1', 'https://x.test/hook', '{"a":1}'));

        $this->assertTrue($result->shouldRetry);
        $this->assertSame(DeliveryStatus::Pending, $this->store->find('d1')->status);
        $this->assertNull($this->store->find('d1')->lastStatus); // no HTTP status on a transport error
    }

    public function testDeliveryIsDeadLetteredAfterMaxAttempts(): void
    {
        $this->store->save(new Delivery('d1', 'https://x.test/hook', '{"a":1}'));
        $dispatcher = $this->dispatcher(
            new FakeHttpClient(new HttpResponse(500), new HttpResponse(503), new HttpResponse(500)),
            maxAttempts: 3,
        );

        // Attempt 1 -> retry, attempt 2 -> retry, attempt 3 -> dead. Each attempt
        // reloads the delivery from the store, exactly like a queue worker would.
        $this->assertTrue($dispatcher->dispatch($this->store->find('d1'))->shouldRetry);
        $this->assertTrue($dispatcher->dispatch($this->store->find('d1'))->shouldRetry);

        $final = $dispatcher->dispatch($this->store->find('d1'));
        $this->assertTrue($final->dead());
        $this->assertFalse($final->shouldRetry);
        $this->assertSame(DeliveryStatus::Dead, $this->store->find('d1')->status);
        $this->assertSame(3, $this->store->find('d1')->attempts);
    }
}
