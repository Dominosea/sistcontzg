<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/config/constants.php';
require_once $root . '/src/Domain/Exceptions/DomainException.php';
require_once $root . '/src/Domain/Exceptions/UnbalancedEntryException.php';
require_once $root . '/src/Domain/Exceptions/ClosedPeriodException.php';
require_once $root . '/src/Domain/Exceptions/CurrencyDisabledException.php';
require_once $root . '/src/Domain/Money.php';
require_once $root . '/src/Services/CurrencyService.php';
require_once $root . '/src/Repositories/JournalRepository.php';
require_once $root . '/src/Services/LedgerService.php';

use Domain\Exceptions\ClosedPeriodException;
use Domain\Exceptions\DomainException;
use Domain\Exceptions\UnbalancedEntryException;
use Domain\Money;
use Repositories\JournalRepository;
use Services\CurrencyService;
use Services\LedgerService;

$config = require $root . '/config/database.php';
$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $config['host'],
    $config['port'],
    $config['database'],
    $config['charset']
);
$pdo = new PDO($dsn, $config['username'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$journal = new JournalRepository($pdo);
$currencies = new CurrencyService($pdo);
$ledger = new LedgerService($pdo, $journal, $currencies);

$passed = 0;
$failed = 0;

function uuid_v4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return sprintf(
        '%s-%s-%s-%s-%s',
        substr($hex, 0, 8),
        substr($hex, 8, 4),
        substr($hex, 12, 4),
        substr($hex, 16, 4),
        substr($hex, 20, 12)
    );
}

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$label}\n";
}

function insert_company(PDO $pdo, string $id, string $rif, string $name): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO companies (id, rif, legal_name, reporting_currency, functional_currency)
         VALUES (:id, :rif, :legal_name, \'VES\', \'VES\')'
    );
    $stmt->execute([':id' => $id, ':rif' => $rif, ':legal_name' => $name]);

    $curr = $pdo->prepare(
        'INSERT INTO company_currencies (company_id, currency_code, is_enabled, is_default_input, rate_source, allow_fx_revaluation)
         VALUES (:company_id, :currency_code, 1, :is_default, \'BCV_OFFICIAL\', 1)'
    );
    foreach (['VES' => 1, 'USD' => 0, 'EUR' => 0] as $code => $isDefault) {
        $curr->execute([
            ':company_id' => $id,
            ':currency_code' => $code,
            ':is_default' => $isDefault,
        ]);
    }
}

function insert_user_membership(PDO $pdo, string $userId, string $companyId, string $email): void
{
    $user = $pdo->prepare(
        'INSERT INTO users (id, email, password_hash, full_name) VALUES (:id, :email, :hash, :name)'
    );
    $user->execute([
        ':id' => $userId,
        ':email' => $email,
        ':hash' => 'test-hash',
        ':name' => 'Usuario prueba',
    ]);
    $mem = $pdo->prepare(
        'INSERT INTO memberships (id, user_id, company_id, role) VALUES (:id, :user_id, :company_id, \'ADMIN\')'
    );
    $mem->execute([
        ':id' => uuid_v4(),
        ':user_id' => $userId,
        ':company_id' => $companyId,
    ]);
}

function insert_account(PDO $pdo, string $id, string $companyId, string $code, string $name, string $type): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO accounts (id, company_id, parent_id, code, name, account_type, is_monetary, is_postable, default_currency, is_active)
         VALUES (:id, :company_id, NULL, :code, :name, :account_type, 1, 1, \'VES\', 1)'
    );
    $stmt->execute([
        ':id' => $id,
        ':company_id' => $companyId,
        ':code' => $code,
        ':name' => $name,
        ':account_type' => $type,
    ]);
}

function insert_period(PDO $pdo, string $id, string $companyId, int $year, int $month, string $status = 'ABIERTO'): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO fiscal_periods (id, company_id, fiscal_year, fiscal_month, status)
         VALUES (:id, :company_id, :fiscal_year, :fiscal_month, :status)'
    );
    $stmt->execute([
        ':id' => $id,
        ':company_id' => $companyId,
        ':fiscal_year' => $year,
        ':fiscal_month' => $month,
        ':status' => $status,
    ]);
}

function insert_rate(PDO $pdo, string $companyId, string $currency, string $date, string $rate): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO exchange_rates (id, company_id, currency_code, rate_date, rate_to_ves, source)
         VALUES (:id, :company_id, :currency_code, :rate_date, :rate_to_ves, \'BCV_OFFICIAL\')'
    );
    $stmt->execute([
        ':id' => uuid_v4(),
        ':company_id' => $companyId,
        ':currency_code' => $currency,
        ':rate_date' => $date,
        ':rate_to_ves' => $rate,
    ]);
}

echo "Contaría — test_ledger_cli\n";
echo "Motor: " . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n";
echo "Base: " . $config['database'] . " @ " . $config['host'] . ':' . $config['port'] . "\n\n";

$suffix = bin2hex(random_bytes(3));
$companyA = uuid_v4();
$companyB = uuid_v4();
$userA = uuid_v4();
$userB = uuid_v4();
$periodA = uuid_v4();
$periodB = uuid_v4();
$cashA = uuid_v4();
$incomeA = uuid_v4();
$cashB = uuid_v4();
$incomeB = uuid_v4();
$date = '2026-12-15';

insert_company($pdo, $companyA, 'J-TESTA-' . $suffix, 'Empresa A ' . $suffix);
insert_company($pdo, $companyB, 'J-TESTB-' . $suffix, 'Empresa B ' . $suffix);
insert_user_membership($pdo, $userA, $companyA, 'a-' . $suffix . '@test.local');
insert_user_membership($pdo, $userB, $companyB, 'b-' . $suffix . '@test.local');
insert_period($pdo, $periodA, $companyA, 2026, 12);
insert_period($pdo, $periodB, $companyB, 2026, 12);
insert_account($pdo, $cashA, $companyA, '1.1.01.001', 'Caja A', 'ACTIVO');
insert_account($pdo, $incomeA, $companyA, '4.1.01', 'Ventas A', 'INGRESO');
insert_account($pdo, $cashB, $companyB, '1.1.01.001', 'Caja B', 'ACTIVO');
insert_account($pdo, $incomeB, $companyB, '4.1.01', 'Ventas B', 'INGRESO');
insert_rate($pdo, $companyA, 'USD', $date, '36.500000');
insert_rate($pdo, $companyA, 'EUR', $date, '40.250000');

try {
    $draftVes = $ledger->createDraft($companyA, $userA, [
        'period_id' => $periodA,
        'entry_date' => $date,
        'description' => 'Venta contado VES',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '100.0000', 'side' => 'DEBIT'],
            ['account_id' => $incomeA, 'currency_code' => 'VES', 'amount_orig' => '100.0000', 'side' => 'CREDIT'],
        ],
    ]);
    $publishedVes = $ledger->publish($companyA, $userA, $draftVes);
    $linesVes = $journal->getLines($companyA, $draftVes);
    $debit = Money::amount('0');
    $credit = Money::amount('0');
    foreach ($linesVes as $line) {
        $debit = Money::add($debit, (string) $line['debit_ves']);
        $credit = Money::add($credit, (string) $line['credit_ves']);
    }
    assert_true(
        $publishedVes['status'] === 'PUBLISHED'
        && (int) $publishedVes['entry_number'] === 1
        && Money::compare($debit, $credit) === 0
        && Money::compare($debit, '100.0000') === 0,
        'Cuadre VES y publicación correlativa #1'
    );
} catch (Throwable $e) {
    assert_true(false, 'Cuadre VES: ' . $e->getMessage());
}

try {
    $draftUsd = $ledger->createDraft($companyA, $userA, [
        'period_id' => $periodA,
        'entry_date' => $date,
        'description' => 'Venta contado USD',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'USD', 'amount_orig' => '10.0000', 'side' => 'DEBIT'],
            ['account_id' => $incomeA, 'currency_code' => 'USD', 'amount_orig' => '10.0000', 'side' => 'CREDIT'],
        ],
    ]);
    $publishedUsd = $ledger->publish($companyA, $userA, $draftUsd);
    $linesUsd = $journal->getLines($companyA, $draftUsd);
    $expected = Money::convertToVes('10.0000', '36.500000');
    assert_true(
        $publishedUsd['status'] === 'PUBLISHED'
        && (int) $publishedUsd['entry_number'] === 2
        && Money::compare((string) $linesUsd[0]['debit_ves'], $expected) === 0
        && Money::compare((string) $linesUsd[1]['credit_ves'], $expected) === 0,
        'Cuadre USD convertido a VES con tasa vigente'
    );
} catch (Throwable $e) {
    assert_true(false, 'Cuadre USD: ' . $e->getMessage());
}

try {
    $draftEur = $ledger->createDraft($companyA, $userA, [
        'period_id' => $periodA,
        'entry_date' => $date,
        'description' => 'Venta contado EUR',
        'lines' => [
            [
                'account_id' => $cashA,
                'currency_code' => 'EUR',
                'amount_orig' => '8.0000',
                'side' => 'DEBIT',
                'fx_rate_to_ves' => '40.250000',
            ],
            [
                'account_id' => $incomeA,
                'currency_code' => 'EUR',
                'amount_orig' => '8.0000',
                'side' => 'CREDIT',
                'fx_rate_to_ves' => '40.250000',
            ],
        ],
    ]);
    $publishedEur = $ledger->publish($companyA, $userA, $draftEur);
    $linesEur = $journal->getLines($companyA, $draftEur);
    $expectedEur = Money::convertToVes('8.0000', '40.250000');
    assert_true(
        $publishedEur['status'] === 'PUBLISHED'
        && (int) $publishedEur['entry_number'] === 3
        && Money::compare((string) $linesEur[0]['debit_ves'], $expectedEur) === 0
        && Money::compare((string) $linesEur[1]['credit_ves'], $expectedEur) === 0,
        'Cuadre EUR con tasa manual'
    );
} catch (Throwable $e) {
    assert_true(false, 'Cuadre EUR: ' . $e->getMessage());
}

try {
    $ledger->createDraft($companyA, $userA, [
        'period_id' => $periodA,
        'entry_date' => $date,
        'description' => 'Asiento descuadrado',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '50.0000', 'side' => 'DEBIT'],
            ['account_id' => $incomeA, 'currency_code' => 'VES', 'amount_orig' => '40.0000', 'side' => 'CREDIT'],
        ],
    ]);
    assert_true(false, 'Rechazo de desbalance VES');
} catch (UnbalancedEntryException $e) {
    assert_true(true, 'Rechazo de desbalance VES');
} catch (Throwable $e) {
    assert_true(false, 'Rechazo de desbalance VES lanzó ' . $e::class . ': ' . $e->getMessage());
}

try {
    $ledger->closePeriod($companyA, $userA, $periodA);
    $ledger->createDraft($companyA, $userA, [
        'period_id' => $periodA,
        'entry_date' => $date,
        'description' => 'Intento en período cerrado',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '10.0000', 'side' => 'DEBIT'],
            ['account_id' => $incomeA, 'currency_code' => 'VES', 'amount_orig' => '10.0000', 'side' => 'CREDIT'],
        ],
    ]);
    assert_true(false, 'Bloqueo de período cerrado');
} catch (ClosedPeriodException $e) {
    assert_true(true, 'Bloqueo de período cerrado');
} catch (Throwable $e) {
    assert_true(false, 'Bloqueo de período cerrado lanzó ' . $e::class . ': ' . $e->getMessage());
}

try {
    $ledger->reopenPeriod($companyA, $userA, $periodA);
    $audit = $pdo->prepare(
        'SELECT action FROM audit_logs WHERE company_id = :company_id AND entity_id = :entity_id AND action = \'PERIOD_REOPENED\''
    );
    $audit->execute([':company_id' => $companyA, ':entity_id' => $periodA]);
    assert_true($audit->fetch() !== false, 'Reapertura auditada del período');
} catch (Throwable $e) {
    assert_true(false, 'Reapertura auditada: ' . $e->getMessage());
}

try {
    $toReverse = $ledger->createDraft($companyA, $userA, [
        'period_id' => $periodA,
        'entry_date' => $date,
        'description' => 'Asiento a revertir',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '25.0000', 'side' => 'DEBIT'],
            ['account_id' => $incomeA, 'currency_code' => 'VES', 'amount_orig' => '25.0000', 'side' => 'CREDIT'],
        ],
    ]);
    $ledger->publish($companyA, $userA, $toReverse);
    $reverse = $ledger->reverse(
        $companyA,
        $userA,
        $toReverse,
        $periodA,
        $date,
        'Reverso de asiento de prueba'
    );
    $original = $journal->getEntry($companyA, $toReverse);
    $reverseLines = $journal->getLines($companyA, $reverse['id']);
    assert_true(
        $original['status'] === 'REVERSED'
        && $reverse['status'] === 'PUBLISHED'
        && $reverse['entry_type'] === 'REVERSO'
        && $reverse['reversed_entry_id'] === $toReverse
        && Money::compare((string) $reverseLines[0]['credit_ves'], '25.0000') === 0
        && Money::compare((string) $reverseLines[1]['debit_ves'], '25.0000') === 0,
        'Reverso vinculado a reversed_entry_id'
    );
} catch (Throwable $e) {
    assert_true(false, 'Reverso: ' . $e->getMessage());
}

try {
    $ledger->getEntry($companyB, $userB, $draftVes ?? '');
    assert_true(false, 'Rechazo de acceso cross-tenant');
} catch (DomainException $e) {
    assert_true(true, 'Rechazo de acceso cross-tenant');
} catch (Throwable $e) {
    assert_true(false, 'Cross-tenant lanzó ' . $e::class . ': ' . $e->getMessage());
}

try {
    $ledger->publish($companyB, $userA, $draftVes ?? '');
    assert_true(false, 'Rechazo de publicación cross-tenant');
} catch (DomainException $e) {
    assert_true(true, 'Rechazo de publicación cross-tenant');
} catch (Throwable $e) {
    assert_true(false, 'Publicación cross-tenant lanzó ' . $e::class . ': ' . $e->getMessage());
}

$balances = $journal->getBalances($companyA, $periodA);
assert_true($balances !== [], 'account_period_balances actualizado al publicar');

$auditCount = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE company_id = :company_id');
$auditCount->execute([':company_id' => $companyA]);
assert_true((int) $auditCount->fetchColumn() > 0, 'audit_logs append-only con eventos de la empresa');

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
