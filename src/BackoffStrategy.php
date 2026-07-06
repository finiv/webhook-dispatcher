<?php

declare(strict_types=1);

namespace WebhookDispatcher;

use Closure;

/**
 * Exponential backoff with full jitter.
 *
 * The exponential part spreads retries out so a struggling receiver gets room to
 * recover instead of being hammered. The jitter part is the piece people skip:
 * without it, every failed delivery from a burst retries at the same instant and
 * you get a synchronized thundering herd on each retry wave. Full jitter picks a
 * random delay in [0, ceiling], smearing the herd across the whole window.
 *
 * Retries are 1-based: retry 1 (the first retry, after the initial attempt fails)
 * has a ceiling of `baseSeconds`, and each subsequent retry multiplies up to
 * `maxSeconds`.
 */
final class BackoffStrategy
{
    /** @param (Closure(int): int)|null $jitter injectable for deterministic tests; picks a delay in [0, ceiling] */
    public function __construct(
        private readonly int $baseSeconds = 5,
        private readonly int $maxSeconds = 3600,
        private readonly float $multiplier = 2.0,
        private readonly ?Closure $jitter = null,
    ) {
    }

    /** Deterministic upper bound for a given retry, before jitter is applied. */
    public function ceilingForRetry(int $retry): int
    {
        $raw = $this->baseSeconds * ($this->multiplier ** max(0, $retry - 1));

        return (int) min((float) $this->maxSeconds, $raw);
    }

    /** Seconds to wait before the given retry — a random point within the ceiling. */
    public function delayForRetry(int $retry): int
    {
        $ceiling = $this->ceilingForRetry($retry);
        $jitter = $this->jitter ?? static fn (int $c): int => random_int(0, max(0, $c));

        return ($jitter)($ceiling);
    }
}
