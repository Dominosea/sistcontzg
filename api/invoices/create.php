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
    $existing = $api['invoices']->findByIdempotencyKey($ctx['company_id'], $ctx['idempotency_key']);
    if ($existing !== null) {
        JsonResponse::ok([
            'invoice' => $api['invoices']->require($ctx['company_id'], $existing['id']),
            'idempotent_replay' => true,
        ]);
    }

    $body = $ctx['body'];
    $body['idempotency_key'] = $ctx['idempotency_key'];
    $invoice = $api['invoiceService']->create($ctx['company_id'], $ctx['user']['id'], $body);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'INVOICE_CREATED',
        'invoices',
        $invoice['id'],
        null,
        ['invoice_number' => $invoice['invoice_number'], 'status' => $invoice['status']],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok([
        'invoice' => $invoice,
        'idempotent_replay' => false,
    ], 201);
});
