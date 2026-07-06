<?php

declare(strict_types=1);

namespace WebhookDispatcher;

use PDO;

/**
 * PDO-backed store. Works on SQLite, MySQL and Postgres.
 *
 * `save()` does a read-then-write (find, then UPDATE or INSERT) rather than a
 * database-specific `ON CONFLICT` / `ON DUPLICATE KEY` so the same code runs on
 * every driver. A delivery is only ever written by the single worker holding it,
 * so there is no upsert race to guard against here.
 */
final class PdoDeliveryStore implements DeliveryStore
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Convenience for demos/tests; real apps use the bundled framework migration. */
    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS webhook_deliveries (
                id              TEXT PRIMARY KEY,
                url             TEXT NOT NULL,
                payload         TEXT NOT NULL,
                status          TEXT NOT NULL,
                attempts        INTEGER NOT NULL DEFAULT 0,
                last_status     INTEGER,
                next_attempt_at TEXT,
                created_at      TEXT NOT NULL,
                updated_at      TEXT NOT NULL
            )'
        );
    }

    public function save(Delivery $delivery): void
    {
        $now = gmdate('c');

        if ($this->find($delivery->id) !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE webhook_deliveries
                    SET status = ?, attempts = ?, last_status = ?, next_attempt_at = ?, updated_at = ?
                  WHERE id = ?'
            );
            $stmt->execute([
                $delivery->status->value,
                $delivery->attempts,
                $delivery->lastStatus,
                $delivery->nextAttemptAt,
                $now,
                $delivery->id,
            ]);

            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO webhook_deliveries
                (id, url, payload, status, attempts, last_status, next_attempt_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $delivery->id,
            $delivery->url,
            $delivery->payload,
            $delivery->status->value,
            $delivery->attempts,
            $delivery->lastStatus,
            $delivery->nextAttemptAt,
            $now,
            $now,
        ]);
    }

    public function find(string $id): ?Delivery
    {
        $stmt = $this->pdo->prepare('SELECT * FROM webhook_deliveries WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrate($row);
    }

    public function due(string $now, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM webhook_deliveries
              WHERE status = ? AND next_attempt_at IS NOT NULL AND next_attempt_at <= ?
              ORDER BY next_attempt_at
              LIMIT ?'
        );
        $stmt->execute([DeliveryStatus::Pending->value, $now, $limit]);

        return array_map($this->hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Delivery
    {
        return new Delivery(
            (string) $row['id'],
            (string) $row['url'],
            (string) $row['payload'],
            DeliveryStatus::from((string) $row['status']),
            (int) $row['attempts'],
            $row['last_status'] !== null ? (int) $row['last_status'] : null,
            $row['next_attempt_at'] !== null ? (string) $row['next_attempt_at'] : null,
        );
    }
}
