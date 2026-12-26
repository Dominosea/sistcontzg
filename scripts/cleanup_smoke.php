<?php
declare(strict_types=1);

/**
 * Limpieza/aislamiento de datos de humo documentados en docs/checkpoint_fase4.md.
 * Conserva la plantilla VEN-NIF, Empresa Pruebas Contaria, usuarios de roles y Trino Amezquita.
 * No borra cuentas ni empresas legítimas de Trino.
 * El orden respeta las FK de 005_phase4_inflation_reports.sql: primero líneas y corridas
 * de inflación, snapshots y exportaciones; después el resto de tablas con company_id.
 * inflation_indices no tiene company_id: se depuran solo fixtures de prueba.
 */

$root = dirname(__DIR__);
$app = require $root . '/src/bootstrap.php';
$pdo = $app['pdo'];

$keepCompanyIds = [
    'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    '593413cd-0d90-4c2e-a9ea-ee552cd718a7',
];
$keepEmails = [
    'viajacontrino@gmail.com',
    'admin.pruebas@contaria.local',
    'contador.pruebas@contaria.local',
    'operador.pruebas@contaria.local',
    'auditor.pruebas@contaria.local',
];
$testCompanyId = '593413cd-0d90-4c2e-a9ea-ee552cd718a7';

function placeholders(int $count): string
{
    return implode(',', array_fill(0, $count, '?'));
}

$companyStmt = $pdo->query('SELECT id, rif, legal_name FROM companies');
$companies = $companyStmt->fetchAll(PDO::FETCH_ASSOC);
$deleteCompanyIds = [];
foreach ($companies as $company) {
    if (!in_array($company['id'], $keepCompanyIds, true)) {
        $deleteCompanyIds[] = $company['id'];
        echo 'Empresa de humo: ' . $company['rif'] . ' ' . $company['legal_name'] . PHP_EOL;
    }
}

$userStmt = $pdo->query('SELECT id, email FROM users');
$users = $userStmt->fetchAll(PDO::FETCH_ASSOC);
$deleteUserIds = [];
foreach ($users as $user) {
    if (!in_array($user['email'], $keepEmails, true)) {
        $deleteUserIds[] = $user['id'];
        echo 'Usuario de humo: ' . $user['email'] . PHP_EOL;
    }
}

$pdo->beginTransaction();
try {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

    if ($deleteCompanyIds !== []) {
        $in = placeholders(count($deleteCompanyIds));
        $tables = [
            'inflation_adjustment_lines',
            'inflation_adjustment_runs',
            'closing_snapshots',
            'company_export_runs',
            'bank_statement_lines',
            'bank_statement_imports',
            'bank_accounts',
            'depreciation_schedules',
            'fixed_assets',
            'budgets',
            'payment_allocations',
            'payments',
            'invoice_lines',
            'invoices',
            'parties',
            'tax_rules',
            'withholding_rules',
            'accounting_templates',
            'journal_lines',
            'account_period_balances',
            'journal_entries',
            'journal_sequences',
            'fiscal_periods',
            'exchange_rates',
            'accounts',
            'company_currencies',
            'memberships',
            'audit_logs',
        ];
        // 005: inflation_adjustment_runs referencia journal_entries y fiscal_periods;
        // closing_snapshots referencia fiscal_periods. Esas tablas van antes que diario y períodos.
        foreach ($tables as $table) {
            $stmt = $pdo->prepare("DELETE FROM {$table} WHERE company_id IN ({$in})");
            $stmt->execute($deleteCompanyIds);
        }
        $stmt = $pdo->prepare("DELETE FROM companies WHERE id IN ({$in})");
        $stmt->execute($deleteCompanyIds);
    }

    if ($deleteUserIds !== []) {
        $in = placeholders(count($deleteUserIds));
        $stmt = $pdo->prepare("DELETE FROM memberships WHERE user_id IN ({$in})");
        $stmt->execute($deleteUserIds);
        $stmt = $pdo->prepare("DELETE FROM users WHERE id IN ({$in})");
        $stmt->execute($deleteUserIds);
    }

    $smokeEntries = $pdo->prepare(
        'SELECT id FROM journal_entries
         WHERE company_id = :company_id
           AND description IN (
                \'Prueba check cuenta con movimientos\',
                \'Prueba asiento compacto\',
                \'Reverso de prueba asiento compacto\'
           )'
    );
    $smokeEntries->execute([':company_id' => $testCompanyId]);
    $entryIds = $smokeEntries->fetchAll(PDO::FETCH_COLUMN);
    if ($entryIds !== []) {
        $in = placeholders(count($entryIds));
        $stmt = $pdo->prepare("DELETE FROM journal_lines WHERE entry_id IN ({$in})");
        $stmt->execute($entryIds);
        $stmt = $pdo->prepare("DELETE FROM journal_entries WHERE id IN ({$in})");
        $stmt->execute($entryIds);
        echo 'Asientos de humo eliminados: ' . count($entryIds) . PHP_EOL;
    }

    $pdo->prepare('DELETE FROM account_period_balances WHERE company_id = :company_id')
        ->execute([':company_id' => $testCompanyId]);
    $pdo->prepare('DELETE FROM journal_sequences WHERE company_id = :company_id')
        ->execute([':company_id' => $testCompanyId]);

    $pdo->prepare(
        'DELETE FROM accounts WHERE company_id = :company_id AND code = \'9\' AND name = \'CUENTA PRUEBA COMPACTA\''
    )->execute([':company_id' => $testCompanyId]);

    $pdo->prepare(
        'DELETE FROM exchange_rates
         WHERE company_id = :company_id
           AND currency_code = \'USD\'
           AND rate_date = \'2026-12-25\'
           AND source = \'MANUAL_BACKUP\''
    )->execute([':company_id' => $testCompanyId]);

    $fixtureInpc = $pdo->prepare(
        'DELETE FROM inflation_indices WHERE source_ref = :source_ref'
    );
    $fixtureInpc->execute([':source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR']);
    if ($fixtureInpc->rowCount() > 0) {
        echo 'Índices INPC de fixture eliminados: ' . $fixtureInpc->rowCount() . PHP_EOL;
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $pdo->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}

$leftCompanies = $pdo->query('SELECT rif, legal_name, is_active FROM companies ORDER BY legal_name')->fetchAll(PDO::FETCH_ASSOC);
$leftUsers = $pdo->query('SELECT email FROM users ORDER BY email')->fetchAll(PDO::FETCH_COLUMN);
echo PHP_EOL . 'Empresas conservadas:' . PHP_EOL;
foreach ($leftCompanies as $company) {
    echo '- ' . $company['rif'] . ' ' . $company['legal_name'] . ' activa=' . $company['is_active'] . PHP_EOL;
}
echo 'Usuarios conservados:' . PHP_EOL;
foreach ($leftUsers as $email) {
    echo '- ' . $email . PHP_EOL;
}
