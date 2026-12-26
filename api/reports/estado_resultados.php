<?php
declare(strict_types=1);

use Services\AccessService;
use Support\ReportResponder;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect([
        'write' => false,
        'company' => true,
        'roles' => AccessService::READ_ROLES,
    ]);
    $periodId = (string) ($_GET['period_id'] ?? '');
    $report = $api['closingReports']->estadoResultados($ctx['company_id'], $periodId);
    [$headers, $rows] = $api['closingReports']->tabularEstadoResultados($report);
    ReportResponder::send($report, $headers, $rows, 'estado_resultados');
});
