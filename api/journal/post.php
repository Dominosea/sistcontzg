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
    $entryId = (string) ($ctx['body']['entry_id'] ?? '');
    if ($entryId === '') {
        JsonResponse::error('entry_id es obligatorio.', 400);
    }
    $current = $api['journal']->getEntry($ctx['company_id'], $entryId);
    if ($current['status'] === 'PUBLISHED') {
        JsonResponse::ok([
            'entry' => $api['ledger']->getEntry($ctx['company_id'], $ctx['user']['id'], $entryId),
            'idempotent_replay' => true,
        ]);
    }
    $api['ledger']->publish($ctx['company_id'], $ctx['user']['id'], $entryId);
    JsonResponse::ok([
        'entry' => $api['ledger']->getEntry($ctx['company_id'], $ctx['user']['id'], $entryId),
        'idempotent_replay' => false,
    ]);
});
