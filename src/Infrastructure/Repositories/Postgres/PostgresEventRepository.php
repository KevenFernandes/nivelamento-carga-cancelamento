<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories\Postgres;

use App\Application\Contracts\EventRepositoryInterface;
use PDO;

final readonly class PostgresEventRepository implements EventRepositoryInterface
{
  public function __construct(private PDO $connection) {}

  public function cancelIfActive(int $eventId): bool
  {
    $sql = "UPDATE events
            SET status = 'CANCELLED', cancelled_at = NOW()
            WHERE id = :eventId AND status = 'ACTIVE'";

    $stmt = $this->connection->prepare($sql);
    $stmt->execute([':eventId' => $eventId]);

    return $stmt->rowCount() > 0;
  }
}
