<?php

declare(strict_types=1);

namespace WebhookDispatcher;

use Throwable;

/**
 * Delivers one webhook attempt and decides what happens next.
 *
 * The whole point of this class is that "sending a webhook" is not a fire-and-
 * forget POST. Receivers time out, 500, or briefly disappear. A correct sender:
 *   - signs the body so the receiver can trust it,
 *   - treats a non-2xx OR a transport error as a retryable failure,
 *   - backs off exponentially with jitter between retries,
 *   - and eventually gives up (dead-letters) instead of retrying forever.
 *
 * One call = one attempt. Persisting state and returning a {@see DeliveryResult}
 * (rather than sleeping and looping in here) is what lets a queue own the waiting:
 * the worker re-enqueues with the returned delay and moves on to other jobs.
 */
final class WebhookDispatcher
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly DeliveryStore $store,
        private readonly WebhookSigner $signer,
        private readonly BackoffStrategy $backoff,
        private readonly int $maxAttempts = 6,
    ) {
    }

    public function dispatch(Delivery $delivery): DeliveryResult
    {
        $attempt = $delivery->attempts + 1;
        $timestamp = time();

        $headers = [
            'Content-Type' => 'application/json',
            'X-Webhook-Signature' => $this->signer->header($delivery->payload, $timestamp),
            'X-Webhook-Id' => $delivery->id,
            'X-Webhook-Attempt' => (string) $attempt,
        ];

        try {
            $response = $this->http->post($delivery->url, $delivery->payload, $headers);
        } catch (Throwable) {
            // Transport failure (timeout, DNS, connection refused): no HTTP status.
            return $this->fail($delivery, $attempt, null);
        }

        if ($response->isSuccessful()) {
            $delivered = $delivery->record(DeliveryStatus::Delivered, $attempt, $response->status, null);
            $this->store->save($delivered);

            return new DeliveryResult($delivered, shouldRetry: false);
        }

        return $this->fail($delivery, $attempt, $response->status);
    }

    private function fail(Delivery $delivery, int $attempt, ?int $lastStatus): DeliveryResult
    {
        if ($attempt >= $this->maxAttempts) {
            $dead = $delivery->record(DeliveryStatus::Dead, $attempt, $lastStatus, null);
            $this->store->save($dead);

            return new DeliveryResult($dead, shouldRetry: false);
        }

        // This failed attempt is retry number `$attempt` (attempt 1 fails -> retry 1).
        $delay = $this->backoff->delayForRetry($attempt);
        $nextAttemptAt = gmdate('c', time() + $delay);

        $pending = $delivery->record(DeliveryStatus::Pending, $attempt, $lastStatus, $nextAttemptAt);
        $this->store->save($pending);

        return new DeliveryResult($pending, shouldRetry: true, retryInSeconds: $delay);
    }
}
