<?php

declare(strict_types=1);

namespace WebhookDispatcher\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use WebhookDispatcher\Delivery;
use WebhookDispatcher\DeliveryStatus;
use WebhookDispatcher\PdoDeliveryStore;

final class PdoDeliveryStoreTest extends TestCase
{
    private function store(): PdoDeliveryStore
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $store = new PdoDeliveryStore($pdo);
        $store->migrate();

        return $store;
    }

    public function testSaveInsertsThenUpdatesTheSameRow(): void
    {
        $store = $this->store();
        $store->save(new Delivery('d1', 'https://x.test/hook', '{"a":1}'));

        $store->save(
            $store->find('d1')->record(DeliveryStatus::Delivered, attempts: 1, lastStatus: 200, nextAttemptAt: null)
        );

        $found = $store->find('d1');
        $this->assertSame(DeliveryStatus::Delivered, $found->status);
        $this->assertSame(1, $found->attempts);
        $this->assertSame(200, $found->lastStatus);
    }

    public function testFindReturnsNullForUnknownId(): void
    {
        $this->assertNull($this->store()->find('nope'));
    }

    public function testDueReturnsOnlyPendingDeliveriesPastTheirRetryTime(): void
    {
        $store = $this->store();
        $store->save(new Delivery('past', 'https://x.test', '{}', DeliveryStatus::Pending, 1, 500, '2020-01-01T00:00:00+00:00'));
        $store->save(new Delivery('future', 'https://x.test', '{}', DeliveryStatus::Pending, 1, 500, '2999-01-01T00:00:00+00:00'));
        $store->save(new Delivery('done', 'https://x.test', '{}', DeliveryStatus::Delivered, 1, 200, null));

        $due = $store->due('2026-07-06T00:00:00+00:00');

        $this->assertCount(1, $due);
        $this->assertSame('past', $due[0]->id);
    }
}
