<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\UseCases\CancelEventUseCase;
use DomainException;
use Throwable;

final readonly class CancelEventController
{
  public function __construct(private CancelEventUseCase $useCase) {}

  public function handle(int $eventId): void
  {
    header('Content-Type: application/json; charset=utf-8');

    try {
      $queuedCount = $this->useCase->execute($eventId);

      http_response_code(202);

      echo json_encode([
        'status'   => 'accepted',
        'event_id' => $eventId,
        'queued'   => $queuedCount,
      ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } catch (DomainException $e) {
      http_response_code(409);
      echo json_encode([
        'error' => $e->getMessage(),
      ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
      error_log(sprintf('[CANCEL_EVENT_ERROR] event_id=%d error=%s', $eventId, $e->getMessage()));
      http_response_code(500);
      echo json_encode([
        'error' => 'Erro interno ao processar cancelamento.',
      ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
  }
}
