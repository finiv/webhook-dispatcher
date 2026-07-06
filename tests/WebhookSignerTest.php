<?php

declare(strict_types=1);

namespace WebhookDispatcher\Tests;

use PHPUnit\Framework\TestCase;
use WebhookDispatcher\WebhookSigner;

final class WebhookSignerTest extends TestCase
{
    public function testHeaderCarriesTimestampAndSignature(): void
    {
        $signer = new WebhookSigner('whsec_test');
        $header = $signer->header('{"event":"order.paid"}', 1_700_000_000);

        $this->assertSame(
            't=1700000000,v1=' . $signer->sign('{"event":"order.paid"}', 1_700_000_000),
            $header,
        );
    }

    public function testSignatureBindsTheTimestamp(): void
    {
        // Same payload, different timestamps -> different signatures. This is what
        // lets a receiver reject a replayed-with-old-timestamp request.
        $signer = new WebhookSigner('whsec_test');

        $this->assertNotSame(
            $signer->sign('{"a":1}', 1_700_000_000),
            $signer->sign('{"a":1}', 1_700_000_001),
        );
    }

    public function testReceiverCanReproduceTheSignature(): void
    {
        $secret = 'whsec_test';
        $payload = '{"id":"evt_9"}';
        $timestamp = 1_700_000_000;

        $header = (new WebhookSigner($secret))->header($payload, $timestamp);

        // What a receiver does: parse the header, recompute, compare in constant time.
        parse_str(strtr($header, ',', '&'), $parts);
        $expected = hash_hmac('sha256', $parts['t'] . '.' . $payload, $secret);

        $this->assertTrue(hash_equals($expected, (string) $parts['v1']));
    }
}
