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
    $periodId = (string) ($_GET['period_id'] ?? '');
    if ($periodId === '') {
        throw new DomainException('period_id es obligatorio.');
    }
    $period = $api['periods']->findById($ctx['company_id'], $periodId);
    if ($period === null) {
        throw new DomainException('Período no encontrado para la empresa.');
    }
    JsonResponse::ok($api['reports']->comprobacion($ctx['company_id'], $periodId) + [
        'period' => $period,
    ]);
});
