<?php

declare(strict_types=1);

final class SmsService
{
    public static function send(string $phone, string $message): bool
    {
        $url = (string) env('SMS_API_URL', '');
        $token = (string) env('SMS_API_TOKEN', '');
        if ($url === '') {
            return false;
        }

        $payload = json_encode(['to' => $phone, 'from' => env('SMS_FROM', ''), 'message' => $message], JSON_UNESCAPED_SLASHES);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $response !== false && $status >= 200 && $status < 300;
    }
}
