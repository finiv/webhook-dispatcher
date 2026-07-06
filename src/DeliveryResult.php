<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * Outcome of a single delivery attempt.
 *
 * The dispatcher has already persisted the new state; this tells the *caller*
 * (typically a queue worker) what to do next: if `shouldRetry`, re-enqueue the
 * delivery after `retryInSeconds`; otherwise it is terminal (delivered or dead).
 */
final class DeliveryResult
{
    public function __construct(
        public readonly Delivery $delivery,
        public readonly bool $shouldRetry,
        public readonly int $retryInSeconds = 0,
    ) {
    }

    public function delivered(): bool
    {
        return $this->delivery->status === DeliveryStatus::Delivered;
    }

    public function dead(): bool
    {
        return $this->delivery->status === DeliveryStatus::Dead;
    }
}
