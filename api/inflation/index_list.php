<?php
declare(strict_types=1);

use Http\JsonResponse;
use Services\AccessService;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $api['middleware']->protect([
        'write' => false,
        'company' => true,
        'roles' => AccessService::READ_ROLES,
    ]);
    JsonResponse::ok([
        'indices' => $api['inflationService']->listIndices(),
        'revisar_contador' => [
            'REVISAR_CONTADOR: confirmar fuente, periodicidad y fecha de publicación del INPC BCV.',
        ],
    ]);
});
