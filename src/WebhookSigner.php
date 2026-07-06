<?php

declare(strict_types=1);

namespace WebhookDispatcher;

/**
 * Signs outbound payloads so receivers can verify they came from you and were
 * not replayed. This is the sender counterpart to a receiver-side verifier
 * (see the `idempotent-webhook` demo's SignatureVerifier).
 *
 * The HMAC covers "<timestamp>.<payload>", Stripe-style, so the signature is
 * bound to a moment in time — a receiver rejecting old timestamps closes the
 * replay window even if a valid old request is captured.
 */
final class WebhookSigner
{
    public function __construct(
        private readonly string $secret,
        private readonly string $algo = 'sha256',
    ) {
    }

    public function sign(string $payload, int $timestamp): string
    {
        return hash_hmac($this->algo, $timestamp . '.' . $payload, $this->secret);
    }

    /** Header value in the `t=<ts>,v1=<hmac>` scheme receivers can split and check. */
    public function header(string $payload, int $timestamp): string
    {
        return sprintf('t=%d,v1=%s', $timestamp, $this->sign($payload, $timestamp));
    }
}
