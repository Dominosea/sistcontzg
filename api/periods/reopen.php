<?php
declare(strict_types=1);

use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => true,
        'company' => true,
        'roles' => AccessService::ADMIN_WRITE_ROLES,
    ]);
    $periodId = (string) ($ctx['body']['period_id'] ?? '');
    if ($periodId === '') {
        JsonResponse::error('period_id es obligatorio.', 400);
    }
    $api['ledger']->reopenPeriod($ctx['company_id'], $ctx['user']['id'], $periodId);
    JsonResponse::ok(['reopened' => true, 'period_id' => $periodId]);
});
