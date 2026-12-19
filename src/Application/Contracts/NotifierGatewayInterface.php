<?php

declare(strict_types=1);

namespace App\Application\Contracts;

interface NotifierGatewayInterface
{
  public function sendCancellationEmail(string $email, int $eventId, int $ticketId): void;
}
