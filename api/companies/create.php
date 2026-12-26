<?php
declare(strict_types=1);

use Http\JsonResponse;

$api = require dirname(__DIR__) . '/_init.php';

api_handle(static function () use ($api): void {
    $ctx = $api['middleware']->protect(['write' => true, 'company' => false]);
    $body = $ctx['body'];
    $rif = trim((string) ($body['rif'] ?? ''));
    $legalName = trim((string) ($body['legal_name'] ?? ''));
    if ($rif === '' || $legalName === '') {
        JsonResponse::error('rif y legal_name son obligatorios.', 400);
    }

    $pdo = $api['pdo'];
    $pdo->beginTransaction();
    try {
        $companyId = $api['companies']->create([
            'rif' => $rif,
            'legal_name' => $legalName,
            'tax_regime' => $body['tax_regime'] ?? 'ORDINARIO',
            'reporting_currency' => $body['reporting_currency'] ?? 'VES',
            'functional_currency' => $body['functional_currency'] ?? 'VES',
            'inflation_adjustment_enabled' => $body['inflation_adjustment_enabled'] ?? 0,
        ], $ctx['user']['id']);
        $api['currenciesRepo']->enableDefaults($companyId);
        $api['accounts']->copyFromTemplate(CONTARIA_TEMPLATE_COMPANY_ID, $companyId);
        $api['audit']->insert(
            $companyId,
            $ctx['user']['id'],
            'COMPANY_CREATED',
            'companies',
            $companyId,
            null,
            ['rif' => $rif, 'legal_name' => $legalName],
            $_SERVER['REMOTE_ADDR'] ?? null
        );
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    JsonResponse::ok(['company' => $api['companies']->findById($companyId)], 201);
});
