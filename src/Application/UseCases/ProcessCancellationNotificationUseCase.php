<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Contracts\NotificationPublishInterface;
use App\Application\Contracts\NotifierGatewayInterface;
use App\Application\Contracts\TicketRepositoryInterface;
use App\Application\Contracts\LogRepositoryInterface;
use App\Application\DTO\NotificationMessage;
use Throwable;

//Os comentários abaixo serviram de suporte para criaçao dos métodos nas interfaces
final readonly class ProcessCancellationNotificationUseCase
{
  public function __construct(
    private LogRepositoryInterface $logs,
    private TicketRepositoryInterface $tickets,
    private NotificationPublishInterface $publisher,
    private NotifierGatewayInterface $notifier,
    private int $maxRetry = 3,
  ) {}

  public function execute(NotificationMessage $message, int $retryCount): bool
  {
    if ($retryCount >= $this->maxRetry) {
      // fila recebe messages que ultrapassaram limites de tantivas
      $this->publisher->sendToDQL($message, "Limite máximo de {$this->maxRetry} tentativas alcançado.");
      return true;
    }

    // banco precisa conferir idempotencia
    $lockAcquired = $this->logs->tryAcquireLock($message->idempotencyKey, $message->eventId, $message->ticketId);

    if (!$lockAcquired) {
      return true;
    }

    // banco precisa buscar email
    $email = $this->tickets->findTicketEmail($message->ticketId);

    if ($email === null) {
      // fila recebe message com falta de dados (email)
      $this->publisher->sendToDQL($message, "Ingresso (ticket) #{$message->ticketId} ou email do usuário não encontrado");
      return true;
    }

    try {
      // servico precisa mandar email - wiremock
      $this->notifier->sendCancellationEmail($email, $message->eventId, $message->ticketId);
      // banco precisa marca message como enviada
      $this->logs->markAsSent($message->idempotencyKey);
      return true;
    } catch (Throwable $e) {
      // banco precisa marcar message como falhou
      $this->logs->releaseLockOnFailure($message->idempotencyKey);
      error_log(sprintf(
        '[WORKER_RETRY] key=%s attempt=%d error=%s',
        $message->idempotencyKey,
        $retryCount + 1,
        $e->getMessage()
      ));

      return false;
    }
  }
}
