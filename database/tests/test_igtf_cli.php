<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/src/bootstrap.php';
require_once $root . '/src/Domain/Money.php';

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

$passed = 0;
$failed = 0;
$phpBin = 'C:\\wamp64\\bin\\php\\php8.3.6\\php.exe';
$host = '127.0.0.1';
$port = 18083;
$base = 'http://' . $host . ':' . $port;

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

function http_json(
    string $method,
    string $url,
    ?array $body,
    array $headers,
    string &$cookie
): array {
    $headerLines = ['Accept: application/json'];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    if ($cookie !== '') {
        $headerLines[] = 'Cookie: ' . $cookie;
    }
    $content = $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE);
    if ($content !== null) {
        $headerLines[] = 'Content-Type: application/json';
    }
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $content ?? '',
            'ignore_errors' => true,
            'timeout' => 20,
        ],
    ]);
    $raw = file_get_contents($url, false, $context);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    foreach ($http_response_header ?? [] as $line) {
        if (stripos($line, 'Set-Cookie:') === 0) {
            $cookie = trim(explode(';', substr($line, strlen('Set-Cookie:')))[0]);
        }
    }
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return [
        'status' => $status,
        'body' => is_array($decoded) ? $decoded : ['raw' => $raw],
    ];
}

function wait_for_server(string $host, int $port, int $tries = 40): bool
{
    for ($i = 0; $i < $tries; $i++) {
        $fp = @fsockopen($host, $port, $errno, $errstr, 0.2);
        if (is_resource($fp)) {
            fclose($fp);
            return true;
        }
        usleep(150000);
    }
    return false;
}

function account_id(array $accounts, string $code): ?string
{
    foreach ($accounts as $account) {
        if (($account['code'] ?? '') === $code) {
            return (string) $account['id'];
        }
    }
    return null;
}

function journal_lines(PDO $pdo, string $entryId): array
{
    $stmt = $pdo->prepare(
        'SELECT jl.*, a.code AS account_code
         FROM journal_lines jl
         INNER JOIN accounts a ON a.id = jl.account_id
         WHERE jl.entry_id = :entry_id
         ORDER BY jl.line_no ASC'
    );
    $stmt->execute([':entry_id' => $entryId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function sum_side(array $lines, string $field): string
{
    $total = '0.0000';
    foreach ($lines as $line) {
        $total = Domain\Money::add($total, (string) $line[$field]);
    }
    return $total;
}

$suffix = bin2hex(random_bytes(3));
$password = 'ClavePrueba1!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$userId = uuid_v4();
$email = 'igtf-' . $suffix . '@test.local';

$insertUser = $pdo->prepare(
    'INSERT INTO users (id, email, password_hash, full_name, is_active) VALUES (:id, :email, :hash, :name, 1)'
);
$insertUser->execute([':id' => $userId, ':email' => $email, ':hash' => $hash, ':name' => 'Contador IGTF']);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root . '/database/tests/_igtf_server_out.log', 'w'],
    2 => ['file', $root . '/database/tests/_igtf_server_err.log', 'w'],
];
$server = proc_open(
    [$phpBin, '-S', $host . ':' . $port, '-t', $root],
    $descriptors,
    $pipes,
    $root
);
if (!is_resource($server) || !wait_for_server($host, $port)) {
    fwrite(STDERR, "No se pudo iniciar el servidor PHP embebido.\n");
    exit(1);
}

echo "Contaría — test_igtf_cli\n";
echo "API: {$base}\n";
echo "Base: {$config['database']} @ {$config['host']}:{$config['port']}\n\n";

try {
    $cookie = '';
    $login = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $email,
        'password' => $password,
    ], [], $cookie);
    $csrf = (string) ($login['body']['csrf_token'] ?? '');
    assert_true(($login['body']['ok'] ?? false) === true && $csrf !== '', 'Login IGTF');

    $create = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-IGTF-' . $suffix,
        'legal_name' => 'Empresa IGTF ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-company-' . $suffix,
    ], $cookie);
    $companyId = (string) ($create['body']['company']['id'] ?? '');
    assert_true($create['status'] === 201 && $companyId !== '', 'Creación empresa IGTF');

    $period = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyId,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-period-' . $suffix,
    ], $cookie);
    $periodId = (string) ($period['body']['period']['id'] ?? '');
    assert_true($periodId !== '', 'Período abierto IGTF');

    // REVISAR_CONTADOR: alícuotas de prueba, no son tasas oficiales.
    $taxIns = $pdo->prepare(
        'INSERT INTO tax_rules (id, company_id, tax_code, rate_value, valid_from, valid_to, source_ref, notes)
         VALUES (:id, :company_id, :tax_code, :rate_value, \'2026-01-01\', NULL, :source_ref, :notes)'
    );
    $taxIns->execute([
        ':id' => uuid_v4(),
        ':company_id' => $companyId,
        ':tax_code' => 'IVA',
        ':rate_value' => '0.160000',
        ':source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        ':notes' => 'REVISAR_CONTADOR: alícuota IVA de prueba',
    ]);
    $taxIns->execute([
        ':id' => uuid_v4(),
        ':company_id' => $companyId,
        ':tax_code' => 'IGTF',
        ':rate_value' => '0.030000',
        ':source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        ':notes' => 'REVISAR_CONTADOR: alícuota IGTF de prueba',
    ]);

    $accounts = http_json('GET', $base . '/api/accounts/list.php?company_id=' . urlencode($companyId), null, [], $cookie);
    $cashFx = account_id($accounts['body']['accounts'] ?? [], '1.1.01.002');
    $arId = account_id($accounts['body']['accounts'] ?? [], '1.1.02.001');
    $apId = account_id($accounts['body']['accounts'] ?? [], '2.1.01.001');
    $igtfId = account_id($accounts['body']['accounts'] ?? [], '2.1.02.003');
    assert_true($cashFx !== null && $arId !== null && $apId !== null && $igtfId !== null, 'Cuentas caja FX, CxC, CxP e IGTF');

    $client = http_json('POST', $base . '/api/parties/create.php', [
        'company_id' => $companyId,
        'rif' => 'J-12345678-4',
        'legal_name' => 'Cliente IGTF',
        'party_type' => 'CLIENTE',
        'tax_condition' => 'ORDINARIO',
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-client-' . $suffix,
    ], $cookie);
    $clientId = (string) ($client['body']['party']['id'] ?? '');
    assert_true($client['status'] === 201 && $clientId !== '', 'Alta de cliente IGTF');

    $supplier = http_json('POST', $base . '/api/parties/create.php', [
        'company_id' => $companyId,
        'rif' => 'J-87654321-3',
        'legal_name' => 'Proveedor IGTF',
        'party_type' => 'PROVEEDOR',
        'tax_condition' => 'CONTRIBUYENTE_ESPECIAL',
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-supplier-' . $suffix,
    ], $cookie);
    $supplierId = (string) ($supplier['body']['party']['id'] ?? '');
    assert_true($supplier['status'] === 201 && $supplierId !== '', 'Alta de proveedor IGTF');

    $saleUsd = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyId,
        'party_id' => $clientId,
        'period_id' => $periodId,
        'invoice_type' => 'VENTA',
        'invoice_number' => 'FV-USD-IGTF',
        'invoice_date' => '2026-12-10',
        'currency_code' => 'USD',
        'fx_rate_to_ves' => '36.500000',
        'publish' => true,
        'lines' => [[
            'description' => 'Venta USD IGTF',
            'quantity' => '1.0000',
            'unit_price_orig' => '100.0000',
            'tax_code' => 'IVA',
        ]],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-sale-usd-' . $suffix,
    ], $cookie);
    $saleUsdId = (string) ($saleUsd['body']['invoice']['id'] ?? '');
    assert_true($saleUsd['status'] === 201 && $saleUsdId !== '', 'Venta USD para cobro con IGTF');

    $cobroUsd = http_json('POST', $base . '/api/payments/allocate.php', [
        'company_id' => $companyId,
        'party_id' => $clientId,
        'period_id' => $periodId,
        'payment_type' => 'COBRO',
        'payment_date' => '2026-12-20',
        'currency_code' => 'USD',
        'amount_orig' => '50.0000',
        'fx_rate_to_ves' => '37.000000',
        'cash_account_id' => $cashFx,
        'allocations' => [
            [
                'invoice_id' => $saleUsdId,
                'allocation_type' => 'cash',
                'amount_orig' => '50.0000',
            ],
            [
                'invoice_id' => $saleUsdId,
                'allocation_type' => 'igtf',
                'amount_orig' => '3.4800',
            ],
        ],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-cobro-usd-' . $suffix,
    ], $cookie);
    $cobroUsdEntry = (string) ($cobroUsd['body']['payment']['journal_entry_id'] ?? '');
    $usdLines = $cobroUsdEntry !== '' ? journal_lines($pdo, $cobroUsdEntry) : [];
    $usdDebit = $usdLines !== [] ? sum_side($usdLines, 'debit_ves') : '0';
    $usdCredit = $usdLines !== [] ? sum_side($usdLines, 'credit_ves') : '0';
    $arCreditsUsd = 0;
    $igtfDebitUsd = false;
    $igtfCreditUsd = false;
    foreach ($usdLines as $line) {
        if ($line['account_id'] === $arId && Domain\Money::compare((string) $line['credit_ves'], '0') > 0) {
            $arCreditsUsd++;
        }
        if ($line['account_id'] === $igtfId && Domain\Money::compare((string) $line['debit_ves'], '0') > 0) {
            $igtfDebitUsd = true;
        }
        if ($line['account_id'] === $igtfId && Domain\Money::compare((string) $line['credit_ves'], '0') > 0) {
            $igtfCreditUsd = true;
        }
    }
    $saleUsdAfter = $pdo->prepare('SELECT balance_orig, status FROM invoices WHERE id = :id');
    $saleUsdAfter->execute([':id' => $saleUsdId]);
    $saleUsdRow = $saleUsdAfter->fetch(PDO::FETCH_ASSOC);
    assert_true(
        $cobroUsd['status'] === 201
        && $cobroUsdEntry !== ''
        && Domain\Money::compare($usdDebit, $usdCredit) === 0
        && $arCreditsUsd === 2
        && $igtfDebitUsd
        && !$igtfCreditUsd
        && ($saleUsdRow['status'] ?? '') === 'PARTIAL'
        && Domain\Money::compare((string) ($saleUsdRow['balance_orig'] ?? '0'), '62.5200') === 0,
        'Cobro USD con IGTF cuadra en VES sin duplicar créditos de IGTF sobre CxC'
    );

    $saleEur = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyId,
        'party_id' => $clientId,
        'period_id' => $periodId,
        'invoice_type' => 'VENTA',
        'invoice_number' => 'FV-EUR-IGTF',
        'invoice_date' => '2026-12-11',
        'currency_code' => 'EUR',
        'fx_rate_to_ves' => '40.000000',
        'publish' => true,
        'lines' => [[
            'description' => 'Venta EUR IGTF',
            'quantity' => '1.0000',
            'unit_price_orig' => '100.0000',
            'tax_code' => 'IVA',
        ]],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-sale-eur-' . $suffix,
    ], $cookie);
    $saleEurId = (string) ($saleEur['body']['invoice']['id'] ?? '');
    assert_true($saleEur['status'] === 201 && $saleEurId !== '', 'Venta EUR para cobro con IGTF');

    $cobroEur = http_json('POST', $base . '/api/payments/allocate.php', [
        'company_id' => $companyId,
        'party_id' => $clientId,
        'period_id' => $periodId,
        'payment_type' => 'COBRO',
        'payment_date' => '2026-12-21',
        'currency_code' => 'EUR',
        'amount_orig' => '40.0000',
        'fx_rate_to_ves' => '41.000000',
        'cash_account_id' => $cashFx,
        'allocations' => [
            [
                'invoice_id' => $saleEurId,
                'allocation_type' => 'cash',
                'amount_orig' => '40.0000',
            ],
            [
                'invoice_id' => $saleEurId,
                'allocation_type' => 'igtf',
                'amount_orig' => '3.4800',
            ],
        ],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-cobro-eur-' . $suffix,
    ], $cookie);
    $cobroEurEntry = (string) ($cobroEur['body']['payment']['journal_entry_id'] ?? '');
    $eurLines = $cobroEurEntry !== '' ? journal_lines($pdo, $cobroEurEntry) : [];
    $eurDebit = $eurLines !== [] ? sum_side($eurLines, 'debit_ves') : '0';
    $eurCredit = $eurLines !== [] ? sum_side($eurLines, 'credit_ves') : '0';
    $arCreditsEur = 0;
    $igtfDebitEur = false;
    foreach ($eurLines as $line) {
        if ($line['account_id'] === $arId && Domain\Money::compare((string) $line['credit_ves'], '0') > 0) {
            $arCreditsEur++;
        }
        if ($line['account_id'] === $igtfId && Domain\Money::compare((string) $line['debit_ves'], '0') > 0) {
            $igtfDebitEur = true;
        }
    }
    assert_true(
        $cobroEur['status'] === 201
        && Domain\Money::compare($eurDebit, $eurCredit) === 0
        && $arCreditsEur === 2
        && $igtfDebitEur,
        'Cobro EUR con IGTF cuadra en VES y acredita CxC una vez por cash y una por IGTF'
    );

    $buyEur = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyId,
        'party_id' => $supplierId,
        'period_id' => $periodId,
        'invoice_type' => 'COMPRA',
        'invoice_number' => 'FC-EUR-IGTF',
        'invoice_date' => '2026-12-12',
        'currency_code' => 'EUR',
        'fx_rate_to_ves' => '40.250000',
        'publish' => true,
        'lines' => [[
            'description' => 'Compra EUR IGTF',
            'quantity' => '1.0000',
            'unit_price_orig' => '50.0000',
            'tax_code' => 'IVA',
        ]],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-buy-eur-' . $suffix,
    ], $cookie);
    $buyEurId = (string) ($buyEur['body']['invoice']['id'] ?? '');
    assert_true($buyEur['status'] === 201 && $buyEurId !== '', 'Compra EUR para pago con IGTF');

    $pagoEur = http_json('POST', $base . '/api/payments/allocate.php', [
        'company_id' => $companyId,
        'party_id' => $supplierId,
        'period_id' => $periodId,
        'payment_type' => 'PAGO',
        'payment_date' => '2026-12-22',
        'currency_code' => 'EUR',
        'amount_orig' => '20.0000',
        'fx_rate_to_ves' => '41.000000',
        'cash_account_id' => $cashFx,
        'allocations' => [
            [
                'invoice_id' => $buyEurId,
                'allocation_type' => 'cash',
                'amount_orig' => '20.0000',
            ],
            [
                'invoice_id' => $buyEurId,
                'allocation_type' => 'igtf',
                'amount_orig' => '1.7400',
            ],
        ],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'igtf-pago-eur-' . $suffix,
    ], $cookie);
    $pagoEurEntry = (string) ($pagoEur['body']['payment']['journal_entry_id'] ?? '');
    $pagoLines = $pagoEurEntry !== '' ? journal_lines($pdo, $pagoEurEntry) : [];
    $pagoDebit = $pagoLines !== [] ? sum_side($pagoLines, 'debit_ves') : '0';
    $pagoCredit = $pagoLines !== [] ? sum_side($pagoLines, 'credit_ves') : '0';
    $igtfCreditPago = false;
    $apDebits = 0;
    foreach ($pagoLines as $line) {
        if ($line['account_id'] === $igtfId && Domain\Money::compare((string) $line['credit_ves'], '0') > 0) {
            $igtfCreditPago = true;
        }
        if ($line['account_id'] === $apId && Domain\Money::compare((string) $line['debit_ves'], '0') > 0) {
            $apDebits++;
        }
    }
    assert_true(
        $pagoEur['status'] === 201
        && Domain\Money::compare($pagoDebit, $pagoCredit) === 0
        && $igtfCreditPago
        && $apDebits === 2,
        'Pago EUR con IGTF cuadra en VES y debita CxP una vez por cash y una por IGTF'
    );
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
}

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
