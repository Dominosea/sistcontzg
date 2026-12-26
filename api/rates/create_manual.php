<?php
declare(strict_types=1);

use Domain\Money;
use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => true,
        'company' => true,
        'roles' => AccessService::ADMIN_WRITE_ROLES,
    ]);
    $body = $ctx['body'];
    $currency = strtoupper(trim((string) ($body['currency_code'] ?? '')));
    $rateDate = (string) ($body['rate_date'] ?? '');
    $rate = (string) ($body['rate_to_ves'] ?? '');
    if ($currency === '' || $rateDate === '' || $rate === '') {
        JsonResponse::error('currency_code, rate_date y rate_to_ves son obligatorios.', 400);
    }
    $api['currencyService']->assertEnabled($ctx['company_id'], $currency);
    $normalized = Money::rate($rate);
    $id = $api['rates']->insertManual($ctx['company_id'], $currency, $rateDate, $normalized, $ctx['user']['id']);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'RATE_MANUAL_CREATED',
        'exchange_rates',
        $id,
        null,
        ['currency_code' => $currency, 'rate_date' => $rateDate, 'rate_to_ves' => $normalized],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['rate_id' => $id], 201);
});
