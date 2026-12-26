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
    $account = $api['bankService']->createAccount($ctx['company_id'], $ctx['body']);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'BANK_ACCOUNT_CREATED',
        'bank_accounts',
        $account['id'],
        null,
        ['account_number' => $account['account_number'], 'currency_code' => $account['currency_code']],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['bank_account' => $account], 201);
});
