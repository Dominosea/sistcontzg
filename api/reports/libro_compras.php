<?php
declare(strict_types=1);

use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => false,
        'company' => true,
        'roles' => AccessService::READ_ROLES,
    ]);
    $periodId = isset($_GET['period_id']) ? (string) $_GET['period_id'] : null;
    JsonResponse::ok($api['reports']->libroFacturas($ctx['company_id'], 'COMPRA', $periodId));
});
