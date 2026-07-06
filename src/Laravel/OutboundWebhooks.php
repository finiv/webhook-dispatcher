<?php

declare(strict_types=1);

namespace WebhookDispatcher\Laravel;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WebhookDispatcher\Delivery;
use WebhookDispatcher\PdoDeliveryStore;

/**
 * The one call app code makes: hand off a webhook to be delivered reliably.
 *
 *   OutboundWebhooks::send('https://customer.example/hooks', ['event' => 'order.paid']);
 *
 * It persists the delivery as Pending and enqueues the first attempt, then returns
 * the delivery id so callers can look up its status later. Everything after that —
 * signing, retries, backoff, dead-lettering — happens on the queue.
 */
final class OutboundWebhooks
{
    /** @param array<string, mixed>|string $payload */
    public static function send(string $url, array|string $payload): string
    {
        $id = (string) Str::uuid();
        $body = is_array($payload) ? json_encode($payload, JSON_THROW_ON_ERROR) : $payload;

        $store = new PdoDeliveryStore(DB::connection()->getPdo());
        $store->save(new Delivery($id, $url, $body));

        DeliverWebhookJob::dispatch($id);

        return $id;
    }
}
