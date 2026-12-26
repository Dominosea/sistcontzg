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
    $ledger = strtoupper((string) ($_GET['ledger'] ?? 'CXC'));
    if ($ledger !== 'CXC' && $ledger !== 'CXP') {
        throw new DomainException('ledger debe ser CXC o CXP.');
    }
    $asOf = (string) ($_GET['as_of'] ?? '');
    if ($asOf === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
        throw new DomainException('as_of es obligatorio en formato aaaa-mm-dd.');
    }
    JsonResponse::ok($api['reports']->antiguedad($ctx['company_id'], $ledger, $asOf));
});
