<?php
declare(strict_types=1);

use Http\JsonResponse;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $api['auth']->startSecureSession();
    $body = $api['middleware']->readJsonBody();
    $code = (string) ($body['code'] ?? '');
    $result = $api['auth']->verifyTotp($code);
    JsonResponse::ok($result);
});
