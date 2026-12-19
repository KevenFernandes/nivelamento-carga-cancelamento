<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\RabbiitMQ;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

final readonly class RabbitMqTopologyDeclare
{
  public const MAIN_EXCHANGE  = 'notifications.main.ex';
  public const RETRY_EXCHANGE = 'notifications.retry.ex';
  public const MAIN_QUEUE     = 'notifications.main';
  public const RETRY_QUEUE    = 'notifications.retry';
  public const DLQ_QUEUE      = 'notifications.dlq';
  public const ROUTING_KEY    = 'notify';

  public function declare(AMQPChannel $channel, int $retryTtlMs = 15000): void
  {
    // 1. Exchanges duráveis (sobrevivem a reinicializações do broker)
    $channel->exchange_declare(
      exchange: self::MAIN_EXCHANGE,
      type: 'direct',
      passive: false,
      durable: true,
      auto_delete: false
    );

    $channel->exchange_declare(
      exchange: self::RETRY_EXCHANGE,
      type: 'direct',
      passive: false,
      durable: true,
      auto_delete: false
    );

    // 2. Fila Principal: quando o worker dá NACK (requeue=false), envia para RETRY_EXCHANGE
    $channel->queue_declare(
      queue: self::MAIN_QUEUE,
      passive: false,
      durable: true,
      exclusive: false,
      auto_delete: false,
      nowait: false,
      arguments: new AMQPTable([
        'x-dead-letter-exchange'    => self::RETRY_EXCHANGE,
        'x-dead-letter-routing-key' => self::ROUTING_KEY,
      ])
    );

    // 3. Fila de Espera (Delay): segura a msg por 15s (TTL) e devolve para MAIN_EXCHANGE
    $channel->queue_declare(
      queue: self::RETRY_QUEUE,
      passive: false,
      durable: true,
      exclusive: false,
      auto_delete: false,
      nowait: false,
      arguments: new AMQPTable([
        'x-message-ttl'             => $retryTtlMs,
        'x-dead-letter-exchange'    => self::MAIN_EXCHANGE,
        'x-dead-letter-routing-key' => self::ROUTING_KEY,
      ])
    );

    // 4. Fila de Quarentena (Cemitério): sem DLX para não entrar em loop infinito
    $channel->queue_declare(
      queue: self::DLQ_QUEUE,
      passive: false,
      durable: true,
      exclusive: false,
      auto_delete: false
    );

    // 5. Ligações (Bindings) entre Exchanges e Filas
    $channel->queue_bind(
      queue: self::MAIN_QUEUE,
      exchange: self::MAIN_EXCHANGE,
      routing_key: self::ROUTING_KEY
    );

    $channel->queue_bind(
      queue: self::RETRY_QUEUE,
      exchange: self::RETRY_EXCHANGE,
      routing_key: self::ROUTING_KEY
    );
  }
}
