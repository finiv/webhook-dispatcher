<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * Persistence contract for deliveries.
 *
 * Deliberately tiny: the dispatcher only needs to load a delivery by id and save
 * its updated state. `save()` is an upsert — same call for the first insert and
 * every subsequent state change.
 */
interface DeliveryStore
{
    public function save(Delivery $delivery): void;

    public function find(string $id): ?Delivery;

    /**
     * Deliveries whose retry time has arrived (status Pending, next_attempt_at in
     * the past). A scheduler uses this to re-enqueue work after a worker restart.
     *
     * @return list<Delivery>
     */
    public function due(string $now, int $limit = 100): array;
}
