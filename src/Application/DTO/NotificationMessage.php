<?php

declare(strict_types=1);

namespace App\Application\DTO;

final readonly class NotificationMessage
{
  public function __construct(
    public string $idempotencyKey,
    public int $eventId,
    public int $ticketId,
    public int $userId
  ) {}

  public static function forTicketCancellation(int $eventId, int $ticketId, int $userId): self
  {
    return new self(
      idempotencyKey: "cancel:{$eventId}:{$ticketId}",
      eventId: $eventId,
      ticketId: $ticketId,
      userId: $userId
    );
  }

  // tranforma os dados num json
  public function toCompactJson(): string
  {
    return json_encode([
      'i' => $this->idempotencyKey,
      'e' => $this->eventId,
      't' => $this->ticketId,
      'u' => $this->userId,
    ], JSON_THROW_ON_ERROR);
  }

  // transforma o json numa estrutura manipulável
  public static function fromCompactJson(string $json): self
  {
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    return new self(
      idempotencyKey: (string) $data['i'],
      eventId: (int) $data['e'],
      ticketId: (int) $data['t'],
      userId: (int) $data['u']
    );
  }
}
