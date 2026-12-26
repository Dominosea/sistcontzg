<?php
declare(strict_types=1);

use Domain\Exceptions\DomainException;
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
        throw new DomainException('period_id es obligatorio.');
    }
    $result = $api['closingReports']->saveSnapshot(
        $ctx['company_id'],
        $ctx['user']['id'],
        $periodId,
        $ctx['idempotency_key']
    );
    if (!$result['idempotent_replay']) {
        $api['audit']->insert(
            $ctx['company_id'],
            $ctx['user']['id'],
            'CLOSING_SNAPSHOT_SAVED',
            'closing_snapshots',
            (string) $result['snapshot']['id'],
            null,
            ['period_id' => $periodId],
            $_SERVER['REMOTE_ADDR'] ?? null
        );
    }
    JsonResponse::ok($result, $result['idempotent_replay'] ? 200 : 201);
});
