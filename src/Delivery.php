<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * One webhook we are trying to deliver, plus its current state.
 *
 * Immutable: a state transition returns a new instance via {@see self::record()}.
 * The dispatcher owns the transitions; the store just persists whatever it is
 * handed. Keeping the object dumb keeps the interesting logic in one place.
 */
final class Delivery
{
    public function __construct(
        public readonly string $id,
        public readonly string $url,
        public readonly string $payload,
        public readonly DeliveryStatus $status = DeliveryStatus::Pending,
        public readonly int $attempts = 0,
        public readonly ?int $lastStatus = null,
        public readonly ?string $nextAttemptAt = null,
    ) {
    }

    public function record(
        DeliveryStatus $status,
        int $attempts,
        ?int $lastStatus,
        ?string $nextAttemptAt,
    ): self {
        return new self($this->id, $this->url, $this->payload, $status, $attempts, $lastStatus, $nextAttemptAt);
    }
}
