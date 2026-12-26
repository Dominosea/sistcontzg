<?php
declare(strict_types=1);

use Http\JsonResponse;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $api['auth']->startSecureSession();
    $body = $api['middleware']->readJsonBody();
    $email = trim((string) ($body['email'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    if ($email === '' || $password === '') {
        JsonResponse::error('email y password son obligatorios.', 400);
    }
    $result = $api['auth']->login($email, $password);
    JsonResponse::ok($result);
});
