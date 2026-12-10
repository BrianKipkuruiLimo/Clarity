<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Database.php';
require_once __DIR__ . '/EmailService.php';
require_once __DIR__ . '/SmsService.php';

final class NotificationService
{
    public static function queue(int $userId, string $channel, string $template, array $payload): void
    {
        $insert = Database::connection()->prepare(
            'INSERT INTO notifications (user_id, channel, template, payload) VALUES (:user_id, :channel, :template, :payload)'
        );
        $insert->execute([
            'user_id' => $userId,
            'channel' => $channel,
            'template' => $template,
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES),
        ]);
    }
}
