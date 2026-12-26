<?php
declare(strict_types=1);

use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => true,
        'company' => true,
        'roles' => AccessService::ADMIN_WRITE_ROLES,
    ]);

    $pdo = $api['pdo'];
    $pdo->beginTransaction();
    try {
        $result = $api['accounts']->copyMissingFromTemplate(
            CONTARIA_TEMPLATE_COMPANY_ID,
            $ctx['company_id']
        );
        $api['audit']->insert(
            $ctx['company_id'],
            $ctx['user']['id'],
            'ACCOUNT_TEMPLATE_LOADED',
            'accounts',
            $ctx['company_id'],
            null,
            ['created' => $result['created'], 'skipped' => $result['skipped']],
            $_SERVER['REMOTE_ADDR'] ?? null
        );
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    JsonResponse::ok([
        'created' => $result['created'],
        'skipped' => $result['skipped'],
        'accounts' => $result['accounts'],
    ]);
});
