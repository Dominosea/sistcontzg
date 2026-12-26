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
    $party = $api['parties']->create($ctx['company_id'], $ctx['body']);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'PARTY_CREATED',
        'parties',
        $party['id'],
        null,
        $party,
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['party' => $party], 201);
});
