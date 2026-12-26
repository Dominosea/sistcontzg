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
    $result = $api['inflationService']->run(
        $ctx['company_id'],
        $ctx['user']['id'],
        $ctx['body'],
        $ctx['idempotency_key']
    );
    if (!$result['idempotent_replay']) {
        $api['audit']->insert(
            $ctx['company_id'],
            $ctx['user']['id'],
            'INFLATION_ADJUSTMENT_RUN',
            'inflation_adjustment_runs',
            (string) $result['run']['id'],
            null,
            ['period_id' => $result['run']['period_id'], 'status' => $result['run']['status']],
            $_SERVER['REMOTE_ADDR'] ?? null
        );
    }
    JsonResponse::ok($result, $result['idempotent_replay'] ? 200 : 201);
});
