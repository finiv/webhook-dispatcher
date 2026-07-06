<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * The receiver's answer to a delivery attempt. Only the status decides success —
 * per webhook convention, any 2xx means "received, stop retrying".
 */
final class HttpResponse
{
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
