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
    $budget = $api['budgetService']->upsert($ctx['company_id'], $ctx['user']['id'], $ctx['body']);
    JsonResponse::ok(['budget' => $budget], 201);
});
