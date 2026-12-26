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
    $line = $api['bankService']->match($ctx['company_id'], $ctx['user']['id'], $ctx['body']);
    $api['audit']->insert(
        $ctx['company_id'],
        $ctx['user']['id'],
        'BANK_STATEMENT_MATCHED',
        'bank_statement_lines',
        (string) $line['id'],
        null,
        ['journal_line_id' => $line['matched_journal_line_id']],
        $_SERVER['REMOTE_ADDR'] ?? null
    );
    JsonResponse::ok(['line' => $line]);
});
