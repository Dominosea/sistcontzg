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
    $format = (string) ($_GET['format'] ?? 'JSON');
    $export = $api['companyExport']->export($ctx['company_id'], $ctx['user']['id'], $format);
    ReportResponder::send(
        $export['payload'] + ['format' => $export['format']],
        $export['tabular'][0],
        $export['tabular'][1],
        'exportacion_empresa'
    );
});
