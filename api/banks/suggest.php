<?php
declare(strict_types=1);

use Domain\Exceptions\DomainException;
use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => false,
        'company' => true,
        'roles' => AccessService::READ_ROLES,
    ]);
    $bankAccountId = (string) ($_GET['bank_account_id'] ?? ($ctx['body']['bank_account_id'] ?? ''));
    if ($bankAccountId === '') {
        throw new DomainException('bank_account_id es obligatorio.');
    }
    JsonResponse::ok([
        'suggestions' => $api['bankService']->suggestMatches($ctx['company_id'], $bankAccountId),
    ]);
});
