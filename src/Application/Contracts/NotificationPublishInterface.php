<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\DTO\NotificationMessage;

interface NotificationPublishInterface
{
  public function publishBatch(array $messages): void;
  public function sendToDQL(NotificationMessage $message, ?string $description): void;
}
