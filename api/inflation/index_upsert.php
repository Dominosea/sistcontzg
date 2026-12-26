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
    $index = $api['inflationService']->upsertIndex($ctx['user']['id'], $ctx['body']);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'INFLATION_INDEX_UPSERT',
        'inflation_indices',
        (string) $index['id'],
        null,
        ['index_date' => $index['index_date'], 'inpc_value' => $index['inpc_value']],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['index' => $index], 201);
});
