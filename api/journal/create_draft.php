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
    $existing = $api['journal']->findByIdempotencyKey($ctx['company_id'], $ctx['idempotency_key']);
    if ($existing !== null) {
        JsonResponse::ok([
            'entry' => $api['ledger']->getEntry($ctx['company_id'], $ctx['user']['id'], $existing['id']),
            'idempotent_replay' => true,
        ]);
    }

    $body = $ctx['body'];
    $body['idempotency_key'] = $ctx['idempotency_key'];
    $entryId = $api['ledger']->createDraft($ctx['company_id'], $ctx['user']['id'], $body);
    JsonResponse::ok([
        'entry' => $api['ledger']->getEntry($ctx['company_id'], $ctx['user']['id'], $entryId),
        'idempotent_replay' => false,
    ], 201);
});
