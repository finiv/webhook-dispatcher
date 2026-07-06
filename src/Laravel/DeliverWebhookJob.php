<?php

declare(strict_types=1);

namespace WebhookDispatcher\Laravel;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use WebhookDispatcher\BackoffStrategy;
use WebhookDispatcher\DeliveryStatus;
use WebhookDispatcher\PdoDeliveryStore;
use WebhookDispatcher\WebhookDispatcher;
use WebhookDispatcher\WebhookSigner;

/**
 * Runs exactly one delivery attempt on a queue worker.
 *
 * `$tries = 1` on purpose: retries are the dispatcher's job, not the queue's. On
 * a retryable failure the dispatcher tells us the backoff delay and we `release()`
 * the job back onto the queue for that long — so the wait happens in the queue,
 * not by blocking a worker with sleep(). A dead-lettered or delivered result just
 * ends; the row records the terminal state.
 */
final class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $deliveryId)
    {
    }

    public function handle(): void
    {
        $store = new PdoDeliveryStore(DB::connection()->getPdo());
        $delivery = $store->find($this->deliveryId);

        // Gone, or already delivered/dead by another worker — nothing to do.
        if ($delivery === null || $delivery->status !== DeliveryStatus::Pending) {
            return;
        }

        $dispatcher = new WebhookDispatcher(
            new LaravelHttpClient(),
            $store,
            new WebhookSigner((string) config('services.webhooks.secret')),
            new BackoffStrategy(),
            maxAttempts: (int) config('services.webhooks.max_attempts', 6),
        );

        $result = $dispatcher->dispatch($delivery);

        if ($result->shouldRetry) {
            $this->release($result->retryInSeconds);
        }
    }
}
