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
    $entryId = (string) ($_GET['entry_id'] ?? ($ctx['body']['entry_id'] ?? ''));
    if ($entryId === '') {
        throw new DomainException('entry_id es obligatorio.');
    }
    JsonResponse::ok([
        'entry' => $api['ledger']->getEntry($ctx['company_id'], $ctx['user']['id'], $entryId),
    ]);
});
