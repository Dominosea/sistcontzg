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
    $body = $ctx['body'];
    foreach (['entry_id', 'period_id', 'entry_date', 'description'] as $field) {
        if (trim((string) ($body[$field] ?? '')) === '') {
            JsonResponse::error($field . ' es obligatorio.', 400);
        }
    }
    $reverse = $api['ledger']->reverse(
        $ctx['company_id'],
        $ctx['user']['id'],
        (string) $body['entry_id'],
        (string) $body['period_id'],
        (string) $body['entry_date'],
        (string) $body['description']
    );
    JsonResponse::ok(['entry' => $reverse]);
});
