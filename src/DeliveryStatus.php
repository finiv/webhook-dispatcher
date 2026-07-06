<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * Lifecycle of a delivery.
 *
 * `Pending` covers both "never tried" and "failed, waiting to retry" — the
 * difference is `next_attempt_at`. A delivery leaves `Pending` only when it
 * either succeeds (`Delivered`) or exhausts its attempts (`Dead`), so those two
 * are terminal.
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Dead = 'dead';
}
