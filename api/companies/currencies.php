<?php
declare(strict_types=1);

use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'GET') {
        $ctx = $api['middleware']->protect([
            'write' => false,
            'company' => true,
            'roles' => AccessService::READ_ROLES,
        ]);
        JsonResponse::ok([
            'currencies' => $api['currenciesRepo']->listForCompany($ctx['company_id']),
        ]);
    }

    $ctx = $api['middleware']->protect([
        'write' => true,
        'company' => true,
        'roles' => AccessService::ADMIN_WRITE_ROLES,
    ]);
    $body = $ctx['body'];
    $code = strtoupper(trim((string) ($body['currency_code'] ?? '')));
    if ($code === '') {
        JsonResponse::error('currency_code es obligatorio.', 400);
    }
    $api['currenciesRepo']->upsertCompanyCurrency($ctx['company_id'], [
        'currency_code' => $code,
        'is_enabled' => $body['is_enabled'] ?? 1,
        'is_default_input' => $body['is_default_input'] ?? 0,
        'rate_source' => $body['rate_source'] ?? 'BCV_OFFICIAL',
        'allow_fx_revaluation' => $body['allow_fx_revaluation'] ?? 1,
    ]);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'COMPANY_CURRENCY_UPSERT',
        'company_currencies',
        $ctx['company_id'] . ':' . $code,
        null,
        ['currency_code' => $code, 'is_enabled' => $body['is_enabled'] ?? 1],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok([
        'currencies' => $api['currenciesRepo']->listForCompany($ctx['company_id']),
    ]);
});
