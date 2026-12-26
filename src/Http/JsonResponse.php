<?php
declare(strict_types=1);

namespace Http;

final class JsonResponse
{
    public static function send(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function ok(array $payload = [], int $status = 200): never
    {
        self::send(['ok' => true] + $payload, $status);
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        self::send(['ok' => false, 'error' => $message] + $extra, $status);
    }
}
