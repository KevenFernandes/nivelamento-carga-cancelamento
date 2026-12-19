<?php

declare(strict_types=1);

namespace App\Application\Contracts;

interface EventRepositoryInterface
{
  public function cancelIfActive(int $eventId): bool;
}
