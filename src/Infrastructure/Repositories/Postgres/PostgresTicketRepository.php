<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories\Postgres;

use App\Application\Contracts\TicketRepositoryInterface;
use PDO;

final readonly class PostgresTicketRepository implements TicketRepositoryInterface
{
  public function __construct(private PDO $connection) {}

  public function cancelAllTickers(int $eventId): void
  {
    $sql = "UPDATE tickets SET status = 'CANCELLED' WHERE event_id = :event_id AND status = 'VALID'";

    $stmt = $this->connection->prepare($sql);
    $stmt->execute([':event_id' => $eventId]);
  }

  public function fetchBatchAfterId(int $eventId, int $lastId, int $batchSize): array
  {
    $sql = "SELECT id, user_id FROM tickets WHERE event_id = :event_id AND id > :lastId ORDER BY id ASC LIMIT :batchSize";

    $stmt = $this->connection->prepare($sql);
    $stmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $stmt->bindValue(':lastId', $lastId, PDO::PARAM_INT);
    $stmt->bindValue(':batchSize', $batchSize, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }


  public function findTicketEmail(int $ticketId): ?string
  {
    $sql = "SELECT user_email FROM tickets WHERE id = :ticketId LIMIT 1";
    $stmt = $this->connection->prepare($sql);
    $stmt->execute([':ticketId' => $ticketId]);

    $email = $stmt->fetchColumn();

    return $email === false ? null : $email;
  }
}
