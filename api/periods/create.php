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
    $year = (int) ($ctx['body']['fiscal_year'] ?? 0);
    $month = (int) ($ctx['body']['fiscal_month'] ?? 0);
    if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
        JsonResponse::error('fiscal_year y fiscal_month son obligatorios y válidos.', 400);
    }

    $period = $api['periods']->create($ctx['company_id'], $year, $month);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'PERIOD_CREATED',
        'fiscal_periods',
        $period['id'],
        null,
        $period,
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['period' => $period], 201);
});
