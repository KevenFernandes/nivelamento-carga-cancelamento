<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\DTO\NotificationMessage;
use App\Application\Contracts\EventRepositoryInterface;
use App\Application\Contracts\TicketRepositoryInterface;
use App\Application\Contracts\NotificationPublishInterface;
use DomainException;

//Os comentários abaixo serviram de suporte para criaçao dos métodos nas interfaces
final readonly class CancelEventUseCase
{
  public function __construct(
    private EventRepositoryInterface $events,
    private TicketRepositoryInterface $tickers,
    private NotificationPublishInterface $publisher,
    private int $batchSize = 500
  ) {}

  public function execute(int $eventId): int
  {
    // banco precisa cancelar evento ativo
    $isEventActive = $this->events->cancelIfActive($eventId);
    if (!$isEventActive) {
      throw new DomainException('Evento não encontrado ou já cancelado');
    }

    // banco precisa cancelar todos tickers dos usuarios
    $this->tickers->cancelAllTickers($eventId);


    $lastTicketId = 0;
    $totalQueued = 0; // retorno do metodo
    while (true) {
      // banco precisa buscar usuarios do evento cancelado - busca em lotes
      $batchs = $this->tickers->fetchBatchAfterId($eventId, $lastTicketId, $this->batchSize);

      if ($batchs === []) {
        break;
      }

      $messages = [];
      foreach ($batchs as $batch) {
        $lastTicketId = (int) $batch['id'];
        $userId = (int) $batch['user_id'];

        $messages[] = NotificationMessage::forTicketCancellation($eventId, $lastTicketId, $userId);
      }

      // fila precisa recebe bloco de tickers
      $this->publisher->publishBatch($messages);
      $totalQueued += count($messages);

      if (count($batchs) < $this->batchSize) {
        break;
      }
    }

    // deve retorna total de messagens enviadas para fila
    return $totalQueued;
  }
}
