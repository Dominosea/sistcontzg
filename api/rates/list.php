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
    $currency = isset($_GET['currency_code']) ? (string) $_GET['currency_code'] : null;
    JsonResponse::ok([
        'rates' => $api['rates']->listForCompany($ctx['company_id'], $currency),
    ]);
});
