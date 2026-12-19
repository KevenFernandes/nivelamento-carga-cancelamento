<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Application\UseCases\ProcessCancellationNotificationUseCase;
use App\Infrastructure\Http\HttpNotifierGateway;
use App\Infrastructure\Messaging\RabbiitMQ\RabbitMqNotificationPublish;
use App\Infrastructure\Messaging\RabbiitMQ\RabbitMqTopologyDeclare;
use App\Infrastructure\Repositories\Postgres\PostgresLogRepository;
use App\Infrastructure\Repositories\Postgres\PostgresTicketRepository;
use App\Presentation\Queue\CancellationQueueConsumer;
use PhpAmqpLib\Connection\AMQPStreamConnection;

$pdo = new PDO(
  sprintf(
    'pgsql:host=%s;port=%s;dbname=%s',
    getenv('DB_HOST') ?: 'postgres',
    getenv('DB_PORT') ?: '5432',
    getenv('DB_NAME') ?: 'events_db'
  ),
  (string) (getenv('DB_USER') ?: 'postgres'),
  (string) (getenv('DB_PASS') ?: 'postgres'),
  [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
  ]
);

$amqpConnection = new AMQPStreamConnection(
  (string) (getenv('RABBITMQ_HOST') ?: 'rabbitmq'),
  (int) (getenv('RABBITMQ_PORT') ?: 5672),
  (string) (getenv('RABBITMQ_USER') ?: 'guest'),
  (string) (getenv('RABBITMQ_PASS') ?: 'guest')
);

$channel = $amqpConnection->channel();

try {
  (new RabbitMqTopologyDeclare())->declare($channel);

  $ticketRepo = new PostgresTicketRepository($pdo);
  $logRepo    = new PostgresLogRepository($pdo);
  $notifier   = new HttpNotifierGateway(
    baseUrl: (string) (getenv('NOTIFIER_BASE_URL') ?: 'http://wiremock:8080'),
    timeoutSeconds: 5
  );
  $publisher  = new RabbitMqNotificationPublish($channel);

  $useCase  = new ProcessCancellationNotificationUseCase($logRepo, $ticketRepo, $publisher, $notifier);
  $consumer = new CancellationQueueConsumer($channel, $useCase, prefetchCount: 10);

  fwrite(STDOUT, "[WORKER] Iniciado e aguardando mensagens em " . RabbitMqTopologyDeclare::MAIN_QUEUE . "...\n");
  $consumer->consume();
} finally {
  if ($channel->is_open()) {
    $channel->close();
  }
  if ($amqpConnection->isConnected()) {
    $amqpConnection->close();
  }
}
