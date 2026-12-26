<?php
declare(strict_types=1);

use Http\JsonResponse;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $api['middleware']->protect(['write' => false, 'company' => false]);
    JsonResponse::ok($api['auth']->me());
});
