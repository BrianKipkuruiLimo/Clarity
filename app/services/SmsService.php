<?php

declare(strict_types=1);

/** Provider-independent HTTP SMS adapter (D-023): POSTs JSON to SMS_API_URL with a bearer token. */
final class SmsService
{
    public static function isConfigured(): bool
    {
        return (string) env('SMS_API_URL', '') !== '' && function_exists('curl_init');
    }

    public static function send(string $phone, string $message): bool
    {
        if (!self::isConfigured()) {
            return false;
        }

        $payload = json_encode(['to' => $phone, 'from' => env('SMS_FROM', ''), 'message' => $message], JSON_UNESCAPED_SLASHES);
        $handle = curl_init((string) env('SMS_API_URL'));
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . (string) env('SMS_API_TOKEN', ''),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ]);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if ($response === false || $status < 200 || $status >= 300) {
            // Log the failure, never the message: it contains the access code.
            error_log(sprintf('SMS delivery failed: HTTP %d %s', $status, curl_error($handle)));
            return false;
        }
        return true;
    }
}
