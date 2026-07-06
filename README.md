# webhook-dispatcher

Deliver outbound webhooks **reliably** — HMAC-signed, retried with exponential
backoff and jitter, and dead-lettered when a receiver stays down. Framework-agnostic
core with a drop-in Laravel queue adapter.

Sending a webhook is not a fire-and-forget `POST`. Your customer's endpoint will
time out, return a 500, or briefly vanish behind a deploy. If you don't retry, they
silently miss the event. If you retry naively — in a loop, with no backoff, all at
once — you hammer a struggling receiver and every failed delivery in a burst retries
at the same instant. And a retried webhook the receiver *did* get is a duplicate,
so the signature has to let them dedupe and reject replays.

This library handles the sender's side of that contract. It's the counterpart to the
[`idempotent-webhook`](../idempotent-webhook) demo, which handles the receiver's.

## What it does

- **Signs every attempt** — `X-Webhook-Signature: t=<ts>,v1=<hmac>` over `timestamp.payload`
  (Stripe-style), so receivers can verify origin and reject replays by timestamp age.
- **Retries on failure** — any non-2xx response *or* transport error (timeout, DNS,
  connection refused) is a retryable failure.
- **Backs off exponentially with full jitter** — spreads retries out and de-synchronizes
  bursts so you don't stampede a recovering endpoint.
- **Dead-letters** — after `maxAttempts` the delivery is marked `dead` and stops, rather
  than retrying forever.
- **One attempt per call** — the dispatcher persists state and returns a `DeliveryResult`
  instead of sleeping. The queue owns the waiting, so a worker is never blocked on `sleep()`.

## Design

The core (`src/`) has no framework dependency — it talks to an `HttpClient` interface and
a `DeliveryStore` interface, which is what makes the delivery logic testable without a
network or a database server.

```
WebhookDispatcher   orchestrates one attempt: sign -> POST -> interpret -> persist -> DeliveryResult
  ├── HttpClient        (interface)  outbound POST; throws only on transport failure
  ├── WebhookSigner                  HMAC over timestamp.payload
  ├── BackoffStrategy                exponential backoff + full jitter
  └── DeliveryStore     (interface)  PdoDeliveryStore ships for SQLite/MySQL/Postgres
```

The Laravel adapter (`src/Laravel/`) wires this into a queue:

- `LaravelHttpClient` — `HttpClient` backed by Laravel's HTTP client.
- `DeliverWebhookJob` — runs one attempt; on a retryable result it `release()`s itself
  back onto the queue for the backoff delay (`$tries = 1` — retries are the dispatcher's
  job, not the queue's).
- `OutboundWebhooks::send()` — the one call app code makes.

## Usage (Laravel)

```php
use WebhookDispatcher\Laravel\OutboundWebhooks;

$deliveryId = OutboundWebhooks::send('https://customer.example/hooks', [
    'event' => 'order.paid',
    'order_id' => 4021,
]);
```

That persists the delivery, enqueues the first attempt, and returns immediately. Signing,
retries, backoff and dead-lettering happen on the queue. Publish the migration in
`database/migrations/` and set `services.webhooks.secret` (and optional `max_attempts`).

Receivers verify the signature the mirror-image way — see `idempotent-webhook`'s
`SignatureVerifier`.

## Run the tests

```bash
composer install
vendor/bin/phpunit
```

Core logic is covered without booting Laravel: a `FakeHttpClient` scripts responses and
transport errors, and an in-memory SQLite `PdoDeliveryStore` stands in for the database —
so the tests exercise success, retry-with-backoff, transport-failure, and dead-lettering
as real state transitions.
