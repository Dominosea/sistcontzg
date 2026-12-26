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
    $periodId = (string) ($_GET['period_id'] ?? ($ctx['body']['period_id'] ?? ''));
    if ($periodId === '') {
        throw new DomainException('period_id es obligatorio.');
    }
    JsonResponse::ok([
        'rows' => $api['budgetService']->compare($ctx['company_id'], $periodId),
        'notes' => ['REVISAR_CONTADOR: el real se calcula como débitos menos créditos del período.'],
    ]);
});
