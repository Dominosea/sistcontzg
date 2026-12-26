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
    $asset = $api['depreciationService']->createAsset($ctx['company_id'], $ctx['user']['id'], $ctx['body']);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'FIXED_ASSET_CREATED',
        'fixed_assets',
        $asset['id'],
        null,
        ['asset_code' => $asset['asset_code'], 'is_monetary' => 0],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['asset' => $asset], 201);
});
