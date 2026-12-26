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
    foreach (['code', 'name', 'account_type'] as $field) {
        if (trim((string) ($body[$field] ?? '')) === '') {
            JsonResponse::error($field . ' es obligatorio.', 400);
        }
    }
    if (!empty($body['parent_id'])) {
        $parent = $api['accounts']->find($ctx['company_id'], (string) $body['parent_id']);
        if ($parent === null) {
            throw new DomainException('La cuenta padre no pertenece a la empresa.');
        }
    }
    $id = $api['accounts']->create($ctx['company_id'], $body);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'ACCOUNT_CREATED',
        'accounts',
        $id,
        null,
        ['code' => $body['code'], 'name' => $body['name']],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['account' => $api['accounts']->find($ctx['company_id'], $id)], 201);
});
