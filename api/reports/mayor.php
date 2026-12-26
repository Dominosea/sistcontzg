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
    $accountId = (string) ($_GET['account_id'] ?? '');
    if ($accountId === '') {
        throw new DomainException('account_id es obligatorio.');
    }
    $periodId = isset($_GET['period_id']) ? (string) $_GET['period_id'] : null;
    $report = $api['reports']->mayor($ctx['company_id'], $accountId, $periodId);
    if ($report === []) {
        throw new DomainException('Cuenta no encontrada para la empresa.');
    }
    JsonResponse::ok($report);
});
