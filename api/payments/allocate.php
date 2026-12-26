<?php
declare(strict_types=1);

use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => true,
        'company' => true,
        'roles' => AccessService::JOURNAL_WRITE_ROLES,
    ]);
    $existing = $api['payments']->findByIdempotencyKey($ctx['company_id'], $ctx['idempotency_key']);
    if ($existing !== null) {
        JsonResponse::ok([
            'payment' => $api['payments']->require($ctx['company_id'], $existing['id']),
            'idempotent_replay' => true,
        ]);
    }

    $body = $ctx['body'];
    $body['idempotency_key'] = $ctx['idempotency_key'];
    $payment = $api['paymentService']->allocate($ctx['company_id'], $ctx['user']['id'], $body);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'PAYMENT_ALLOCATED',
        'payments',
        $payment['id'],
        null,
        ['payment_type' => $payment['payment_type'], 'amount_orig' => $payment['amount_orig']],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok([
        'payment' => $payment,
        'idempotent_replay' => false,
    ], 201);
});
