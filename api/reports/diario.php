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
    $dateFrom = isset($_GET['date_from']) ? (string) $_GET['date_from'] : null;
    $dateTo = isset($_GET['date_to']) ? (string) $_GET['date_to'] : null;
    JsonResponse::ok($api['reports']->diario($ctx['company_id'], $periodId, $dateFrom, $dateTo));
});
