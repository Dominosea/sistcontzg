<?php
declare(strict_types=1);

use Http\JsonResponse;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect(['write' => true, 'company' => false]);
    $api['auth']->logout();
    JsonResponse::ok(['logged_out' => true]);
});
