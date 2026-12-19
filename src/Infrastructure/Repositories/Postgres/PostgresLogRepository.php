<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories\Postgres;

use App\Application\Contracts\LogRepositoryInterface;
use PDO;

final readonly class PostgresLogRepository implements LogRepositoryInterface
{
  public function __construct(private PDO $connection) {}

  public function tryAcquireLock(string $idempotencyKey, int $eventId, int $ticketId): bool
  {
    $sql = "INSERT INTO notification_logs (idempotency_key, event_id, ticket_id) VALUES (:idempotencyKey, :eventId, :ticketId) ON CONFLICT (idempotency_key) DO NOTHING";

    $stmt = $this->connection->prepare($sql);

    $stmt->execute([':idempotencyKey' => $idempotencyKey, ':eventId' => $eventId, ':ticketId' => $ticketId]);

    return $stmt->rowCount() > 0;
  }

  public function markAsSent(string $idempotencyKey): void
  {
    $sql = "UPDATE notification_logs SET status = 'SENT', sent_at = NOW() WHERE idempotency_key = :idempotencyKey";

    $stmt = $this->connection->prepare($sql);
    $stmt->execute([':idempotencyKey' => $idempotencyKey]);
  }

  public function releaseLockOnFailure(string $idempotencyKey): void
  {
    $sql = "DELETE FROM notification_logs WHERE idempotency_key = :idempotencyKey AND status = 'PROCESSING'";

    $stmt = $this->connection->prepare($sql);
    $stmt->execute([':idempotencyKey' => $idempotencyKey]);
  }
}
