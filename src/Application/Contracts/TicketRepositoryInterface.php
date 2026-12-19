<?php

declare(strict_types=1);

namespace App\Application\Contracts;

interface TicketRepositoryInterface
{
  public function cancelAllTickers(int $eventId): void;
  public function fetchBatchAfterId(int $eventId, int $lastId, int $batchSize): array;
  public function findTicketEmail(int $ticketId): ?string;
}
