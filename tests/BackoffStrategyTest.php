<?php

declare(strict_types=1);

namespace WebhookDispatcher\Tests;

use PHPUnit\Framework\TestCase;
use WebhookDispatcher\BackoffStrategy;

final class BackoffStrategyTest extends TestCase
{
    public function testCeilingGrowsExponentiallyFromTheBase(): void
    {
        $backoff = new BackoffStrategy(baseSeconds: 5, maxSeconds: 3600, multiplier: 2.0);

        $this->assertSame(5, $backoff->ceilingForRetry(1));   // 5 * 2^0
        $this->assertSame(10, $backoff->ceilingForRetry(2));  // 5 * 2^1
        $this->assertSame(20, $backoff->ceilingForRetry(3));  // 5 * 2^2
        $this->assertSame(40, $backoff->ceilingForRetry(4));  // 5 * 2^3
    }

    public function testCeilingIsCappedAtMax(): void
    {
        $backoff = new BackoffStrategy(baseSeconds: 5, maxSeconds: 30, multiplier: 2.0);

        $this->assertSame(30, $backoff->ceilingForRetry(10));
    }

    public function testDelayStaysWithinTheCeilingWithRealJitter(): void
    {
        $backoff = new BackoffStrategy(baseSeconds: 5, maxSeconds: 3600, multiplier: 2.0);

        for ($i = 0; $i < 200; $i++) {
            $delay = $backoff->delayForRetry(4); // ceiling 40
            $this->assertGreaterThanOrEqual(0, $delay);
            $this->assertLessThanOrEqual(40, $delay);
        }
    }

    public function testInjectedJitterMakesDelayDeterministic(): void
    {
        // Inject "always pick the ceiling" so the delay is exactly predictable.
        $backoff = new BackoffStrategy(
            baseSeconds: 5,
            maxSeconds: 3600,
            multiplier: 2.0,
            jitter: static fn (int $ceiling): int => $ceiling,
        );

        $this->assertSame(20, $backoff->delayForRetry(3));
    }
}
