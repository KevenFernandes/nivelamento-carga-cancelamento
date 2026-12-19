<?php

declare(strict_types=1);

namespace App\Presentation\Queue;

use App\Application\DTO\NotificationMessage;
use App\Application\UseCases\ProcessCancellationNotificationUseCase;
use App\Infrastructure\Messaging\RabbiitMQ\RabbitMqTopologyDeclare;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Throwable;

final readonly class CancellationQueueConsumer
{
  public function __construct(
    private AMQPChannel $channel,
    private ProcessCancellationNotificationUseCase $useCase,
    private int $prefetchCount = 10,
  ) {}

  public function consume(): void
  {
    // Backpressure: entrega no máximo N mensagens não confirmadas por vez para este worker
    $this->channel->basic_qos(0, $this->prefetchCount, false);

    $callback = function (AMQPMessage $amqpMessage): void {
      try {
        $message    = NotificationMessage::fromCompactJson($amqpMessage->getBody());
        $retryCount = $this->extractRetryCount($amqpMessage);

        $shouldAck = $this->useCase->execute($message, $retryCount);

        if ($shouldAck) {
          $amqpMessage->ack();
        } else {
          // requeue=false dispara o Dead Letter Exchange (vai para notifications.retry com TTL)
          $amqpMessage->nack(false);
        }
      } catch (Throwable $e) {
        error_log(sprintf('[CONSUMER_FATAL] error=%s body=%s', $e->getMessage(), $amqpMessage->getBody()));
        $amqpMessage->nack(false);
      }
    };

    $this->channel->basic_consume(
      RabbitMqTopologyDeclare::MAIN_QUEUE,
      '',    // consumer_tag gerado pelo broker
      false, // no_local
      false, // no_ack (manual ack/nack habilitado)
      false, // exclusive
      false, // nowait
      $callback
    );

    while ($this->channel->is_consuming()) {
      $this->channel->wait();
    }
  }

  private function extractRetryCount(AMQPMessage $message): int
  {
    if (!$message->has('application_headers')) {
      return 0;
    }

    $headers = $message->get('application_headers');
    if (!$headers instanceof AMQPTable) {
      return 0;
    }

    $data = $headers->getNativeData();
    if (!isset($data['x-death']) || !is_array($data['x-death'])) {
      return 0;
    }

    $attempts = 0;
    foreach ($data['x-death'] as $entry) {
      if (($entry['queue'] ?? '') === RabbitMqTopologyDeclare::MAIN_QUEUE) {
        $attempts += (int) ($entry['count'] ?? 0);
      }
    }

    return $attempts;
  }
}
