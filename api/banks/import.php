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
    $result = $api['bankService']->importStatement(
        $ctx['company_id'],
        $ctx['user']['id'],
        $ctx['body'],
        $ctx['idempotency_key']
    );
    if (!$result['idempotent_replay']) {
        $api['audit']->insert(
            $ctx['company_id'],
            $ctx['user']['id'],
            'BANK_STATEMENT_IMPORTED',
            'bank_statement_imports',
            (string) $result['import']['id'],
            null,
            [
                'imported_count' => $result['import']['imported_count'] ?? 0,
                'skipped_count' => $result['import']['skipped_count'] ?? 0,
            ],
            $_SERVER['REMOTE_ADDR'] ?? null
        );
    }
    JsonResponse::ok($result, $result['idempotent_replay'] ? 200 : 201);
});
