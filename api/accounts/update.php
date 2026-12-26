<?php
declare(strict_types=1);

use Domain\Exceptions\DomainException;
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
    $accountId = (string) ($body['account_id'] ?? '');
    if ($accountId === '') {
        JsonResponse::error('account_id es obligatorio.', 400);
    }
    $before = $api['accounts']->find($ctx['company_id'], $accountId);
    if ($before === null) {
        throw new DomainException('Cuenta no encontrada para la empresa.');
    }
    $api['accounts']->update($ctx['company_id'], $accountId, $body);
    $after = $api['accounts']->find($ctx['company_id'], $accountId);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'ACCOUNT_UPDATED',
        'accounts',
        $accountId,
        $before,
        $after,
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['account' => $after]);
});
