<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\RabbiitMQ;

use App\Application\Contracts\NotificationPublishInterface;
use App\Application\DTO\NotificationMessage;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;

final readonly class RabbitMqNotificationPublish implements NotificationPublishInterface
{
  public function __construct(private AMQPChannel $channel) {}

  public function publishBatch(array $messages): void
  {
    if ($messages === []) {
      return;
    }

    foreach ($messages as $message) {
      $amqpMessage = new AMQPMessage(
        body: $message->toCompactJson(),
        properties: [
          'content_type' => 'application/json',
          'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]
      );

      $this->channel->batch_basic_publish(
        $amqpMessage,
        RabbitMqTopologyDeclare::MAIN_EXCHANGE,
        RabbitMqTopologyDeclare::ROUTING_KEY
      );
    }

    $this->channel->publish_batch();
  }

  public function sendToDQL(NotificationMessage $message, ?string $description): void
  {
    $payload = json_encode([
      'idempotency_key' => $message->idempotencyKey,
      'event_id'        => $message->eventId,
      'ticket_id'       => $message->ticketId,
      'user_id'         => $message->userId,
      'reason'          => $description,
      'failed_at'       => date(DATE_ATOM),
    ], JSON_THROW_ON_ERROR);

    $amqpMessage = new AMQPMessage(
      $payload,
      [
        'content_type'  => 'application/json',
        'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
      ]
    );

    // Exchange vazia ('') publica direto na fila cujo nome bate com routing_key
    $this->channel->basic_publish(
      $amqpMessage,
      '',
      RabbitMqTopologyDeclare::DLQ_QUEUE
    );
  }
}
