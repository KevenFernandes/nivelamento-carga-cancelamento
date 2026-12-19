<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Application\UseCases\CancelEventUseCase;
use App\Infrastructure\Messaging\RabbiitMQ\RabbitMqNotificationPublish;
use App\Infrastructure\Messaging\RabbiitMQ\RabbitMqTopologyDeclare;
use App\Infrastructure\Repositories\Postgres\PostgresEventRepository;
use App\Infrastructure\Repositories\Postgres\PostgresTicketRepository;
use App\Presentation\Http\CancelEventController;
use PhpAmqpLib\Connection\AMQPStreamConnection;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($method !== 'POST' || !preg_match('#^/events/(\d+)/cancel$#', $path, $matches)) {
  header('Content-Type: application/json; charset=utf-8');
  http_response_code(404);
  echo json_encode([
    'error' => 'Rota não encontrada.',
  ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
  exit;
}

$eventId = (int) $matches[1];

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

  $eventRepo  = new PostgresEventRepository($pdo);
  $ticketRepo = new PostgresTicketRepository($pdo);
  $publisher  = new RabbitMqNotificationPublish($channel);

  $useCase    = new CancelEventUseCase($eventRepo, $ticketRepo, $publisher);
  $controller = new CancelEventController($useCase);

  $controller->handle($eventId);
} finally {
  if ($channel->is_open()) {
    $channel->close();
  }
  if ($amqpConnection->isConnected()) {
    $amqpConnection->close();
  }
}
