<?php

declare(strict_types=1);

namespace App\Application\Contracts;

interface LogRepositoryInterface
{
  public function tryAcquireLock(string $idempotencyKey, int $eventId, int $ticketId): bool;
  public function markAsSent(string $idempotencyKey): void;
  public function releaseLockOnFailure(string $idempotencyKey): void;
}
