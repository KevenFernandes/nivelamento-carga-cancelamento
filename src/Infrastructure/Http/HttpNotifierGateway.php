<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Contracts\NotifierGatewayInterface;
use RuntimeException;

final readonly class HttpNotifierGateway implements NotifierGatewayInterface
{
  public function __construct(
    private string $baseUrl,
    private int $timeoutSeconds = 5
  ) {}

  public function sendCancellationEmail(string $email, int $eventId, int $ticketId): void
  {
    $url = rtrim($this->baseUrl, '/') . '/cancellation-email';

    $payload = json_encode([
      'to' => $email,
      'event_id' => $eventId,
      'ticket_id' => $ticketId
    ], JSON_THROW_ON_ERROR);

    // cURL + handle => inicia requisicao http
    $ch = curl_init($url);

    if ($ch === false) {
      throw new RuntimeException('Failed to initialize cURL handle');
    }

    curl_setopt_array($ch, [
      CURLOPT_POST           => true,
      CURLOPT_POSTFIELDS     => $payload,
      CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_CONNECTTIMEOUT => 2,
      CURLOPT_TIMEOUT        => $this->timeoutSeconds,
    ]);

    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($response === false || $errno !== 0) {
      throw new RuntimeException("Falha ao enviar o email de cancelamento. \n"  . "error: {$error} \n" . "errno: {$errno}");
    }

    if ($httpCode < 200 || $httpCode >= 300) {
      throw new RuntimeException("Falha ao enviar o email de cancelamento. \n"  . "HTTP Code: {$httpCode}" . "Response: {$response}");
    }
  }
}
