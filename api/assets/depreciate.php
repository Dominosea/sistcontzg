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
    $result = $api['depreciationService']->runMonthly(
        $ctx['company_id'],
        $ctx['user']['id'],
        $ctx['body'],
        $ctx['idempotency_key']
    );
    if (!$result['idempotent_replay']) {
        $api['audit']->insert(
            $ctx['company_id'],
            $ctx['user']['id'],
            'DEPRECIATION_RUN',
            'depreciation_schedules',
            (string) ($ctx['body']['period_id'] ?? ''),
            null,
            ['created' => count($result['created']), 'replayed' => count($result['replayed'])],
            $_SERVER['REMOTE_ADDR'] ?? null
        );
    }
    JsonResponse::ok($result, $result['idempotent_replay'] ? 200 : 201);
});
