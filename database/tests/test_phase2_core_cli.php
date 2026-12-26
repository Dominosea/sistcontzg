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
$port = 18082;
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

$suffix = bin2hex(random_bytes(3));
$password = 'ClavePrueba1!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$userA = uuid_v4();
$userB = uuid_v4();
$emailA = 'p2-a-' . $suffix . '@test.local';
$emailB = 'p2-b-' . $suffix . '@test.local';

$insertUser = $pdo->prepare(
    'INSERT INTO users (id, email, password_hash, full_name, is_active) VALUES (:id, :email, :hash, :name, 1)'
);
$insertUser->execute([':id' => $userA, ':email' => $emailA, ':hash' => $hash, ':name' => 'Contador P2 A']);
$insertUser->execute([':id' => $userB, ':email' => $emailB, ':hash' => $hash, ':name' => 'Contador P2 B']);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root . '/database/tests/_phase2_server_out.log', 'w'],
    2 => ['file', $root . '/database/tests/_phase2_server_err.log', 'w'],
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

echo "Contaría — test_phase2_core_cli\n";
echo "API: {$base}\n";
echo "Base: {$config['database']} @ {$config['host']}:{$config['port']}\n\n";

try {
    $cookieA = '';
    $loginA = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailA,
        'password' => $password,
    ], [], $cookieA);
    $csrfA = (string) ($loginA['body']['csrf_token'] ?? '');
    assert_true(($loginA['body']['ok'] ?? false) === true && $csrfA !== '', 'Login empresa A');

    $createA = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-P2A-' . $suffix,
        'legal_name' => 'Empresa P2 A ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-company-a-' . $suffix,
    ], $cookieA);
    $companyA = (string) ($createA['body']['company']['id'] ?? '');
    assert_true($createA['status'] === 201 && $companyA !== '', 'Creación empresa A');

    $cookieB = '';
    $loginB = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailB,
        'password' => $password,
    ], [], $cookieB);
    $csrfB = (string) ($loginB['body']['csrf_token'] ?? '');
    $createB = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-P2B-' . $suffix,
        'legal_name' => 'Empresa P2 B ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfB,
        'Idempotency-Key' => 'p2-company-b-' . $suffix,
    ], $cookieB);
    $companyB = (string) ($createB['body']['company']['id'] ?? '');
    assert_true($createB['status'] === 201 && $companyB !== '', 'Creación empresa B');

    $periodA = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyA,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-period-a-' . $suffix,
    ], $cookieA);
    $periodIdA = (string) ($periodA['body']['period']['id'] ?? '');
    assert_true($periodIdA !== '', 'Período abierto empresa A');

    $periodB = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyB,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrfB,
        'Idempotency-Key' => 'p2-period-b-' . $suffix,
    ], $cookieB);
    $periodIdB = (string) ($periodB['body']['period']['id'] ?? '');
    assert_true($periodIdB !== '', 'Período abierto empresa B');

    // REVISAR_CONTADOR: alícuotas de prueba, no son tasas oficiales.
    $taxIns = $pdo->prepare(
        'INSERT INTO tax_rules (id, company_id, tax_code, rate_value, valid_from, valid_to, source_ref, notes)
         VALUES (:id, :company_id, :tax_code, :rate_value, \'2026-01-01\', NULL, :source_ref, :notes)'
    );
    $taxIns->execute([
        ':id' => uuid_v4(),
        ':company_id' => $companyA,
        ':tax_code' => 'IVA',
        ':rate_value' => '0.160000',
        ':source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        ':notes' => 'REVISAR_CONTADOR: alícuota de prueba',
    ]);
    $whIns = $pdo->prepare(
        'INSERT INTO withholding_rules (id, company_id, withholding_code, rate_value, base_code, valid_from, valid_to, source_ref, notes)
         VALUES (:id, :company_id, :withholding_code, :rate_value, :base_code, \'2026-01-01\', NULL, :source_ref, :notes)'
    );
    $whIns->execute([
        ':id' => uuid_v4(),
        ':company_id' => $companyA,
        ':withholding_code' => 'IVA',
        ':rate_value' => '0.750000',
        ':base_code' => 'TAX',
        ':source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        ':notes' => 'REVISAR_CONTADOR: retención IVA de prueba',
    ]);
    $whIns->execute([
        ':id' => uuid_v4(),
        ':company_id' => $companyA,
        ':withholding_code' => 'ISLR',
        ':rate_value' => '0.020000',
        ':base_code' => 'NET',
        ':source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        ':notes' => 'REVISAR_CONTADOR: retención ISLR de prueba',
    ]);

    $accountsA = http_json('GET', $base . '/api/accounts/list.php?company_id=' . urlencode($companyA), null, [], $cookieA);
    $cashVes = account_id($accountsA['body']['accounts'] ?? [], '1.1.01.001');
    $cashFx = account_id($accountsA['body']['accounts'] ?? [], '1.1.01.002');
    assert_true($cashVes !== null && $cashFx !== null, 'Cuentas de caja disponibles');

    $client = http_json('POST', $base . '/api/parties/create.php', [
        'company_id' => $companyA,
        'rif' => 'J-12345678-4',
        'legal_name' => 'Cliente Multimoneda',
        'party_type' => 'CLIENTE',
        'tax_condition' => 'ORDINARIO',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-client-' . $suffix,
    ], $cookieA);
    $clientId = (string) ($client['body']['party']['id'] ?? '');
    assert_true($client['status'] === 201 && $clientId !== '', 'Alta de cliente con RIF validado');

    $supplier = http_json('POST', $base . '/api/parties/create.php', [
        'company_id' => $companyA,
        'rif' => 'J-87654321-3',
        'legal_name' => 'Proveedor Multimoneda',
        'party_type' => 'PROVEEDOR',
        'tax_condition' => 'CONTRIBUYENTE_ESPECIAL',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-supplier-' . $suffix,
    ], $cookieA);
    $supplierId = (string) ($supplier['body']['party']['id'] ?? '');
    assert_true($supplier['status'] === 201 && $supplierId !== '', 'Alta de proveedor con RIF validado');

    $badRif = http_json('POST', $base . '/api/parties/create.php', [
        'company_id' => $companyA,
        'rif' => '123',
        'legal_name' => 'RIF malo',
        'party_type' => 'CLIENTE',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-badrif-' . $suffix,
    ], $cookieA);
    assert_true(($badRif['body']['ok'] ?? true) === false, 'Rechazo de RIF inválido');

    $saleUsd = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyA,
        'party_id' => $clientId,
        'period_id' => $periodIdA,
        'invoice_type' => 'VENTA',
        'invoice_number' => 'FV-USD-1',
        'invoice_date' => '2026-12-10',
        'currency_code' => 'USD',
        'fx_rate_to_ves' => '36.500000',
        'publish' => true,
        'lines' => [[
            'description' => 'Venta USD',
            'quantity' => '1.0000',
            'unit_price_orig' => '100.0000',
            'tax_code' => 'IVA',
        ]],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-sale-usd-' . $suffix,
    ], $cookieA);
    $saleUsdId = (string) ($saleUsd['body']['invoice']['id'] ?? '');
    assert_true(
        $saleUsd['status'] === 201
        && ($saleUsd['body']['invoice']['currency_code'] ?? '') === 'USD'
        && Domain\Money::compare((string) ($saleUsd['body']['invoice']['total_orig'] ?? '0'), '116.0000') === 0
        && ($saleUsd['body']['invoice']['status'] ?? '') === 'OPEN',
        'Venta multimoneda USD con IVA de regla vigente'
    );

    $buyEur = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyA,
        'party_id' => $supplierId,
        'period_id' => $periodIdA,
        'invoice_type' => 'COMPRA',
        'invoice_number' => 'FC-EUR-1',
        'invoice_date' => '2026-12-11',
        'currency_code' => 'EUR',
        'fx_rate_to_ves' => '40.250000',
        'publish' => true,
        'lines' => [[
            'description' => 'Compra EUR',
            'quantity' => '2.0000',
            'unit_price_orig' => '50.0000',
            'tax_code' => 'IVA',
        ]],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-buy-eur-' . $suffix,
    ], $cookieA);
    $buyEurId = (string) ($buyEur['body']['invoice']['id'] ?? '');
    assert_true(
        $buyEur['status'] === 201
        && ($buyEur['body']['invoice']['currency_code'] ?? '') === 'EUR'
        && Domain\Money::compare((string) ($buyEur['body']['invoice']['total_orig'] ?? '0'), '116.0000') === 0,
        'Compra multimoneda EUR con IVA de regla vigente'
    );

    $partial = http_json('POST', $base . '/api/payments/allocate.php', [
        'company_id' => $companyA,
        'party_id' => $clientId,
        'period_id' => $periodIdA,
        'payment_type' => 'COBRO',
        'payment_date' => '2026-12-20',
        'currency_code' => 'USD',
        'amount_orig' => '50.0000',
        'fx_rate_to_ves' => '40.000000',
        'cash_account_id' => $cashFx,
        'allocations' => [[
            'invoice_id' => $saleUsdId,
            'allocation_type' => 'cash',
            'amount_orig' => '50.0000',
        ]],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-partial-' . $suffix,
    ], $cookieA);
    $partialTypes = array_column($partial['body']['payment']['allocations'] ?? [], 'allocation_type');
    $saleAfterPartial = $pdo->prepare('SELECT balance_orig, status FROM invoices WHERE id = :id');
    $saleAfterPartial->execute([':id' => $saleUsdId]);
    $saleRow = $saleAfterPartial->fetch(PDO::FETCH_ASSOC);
    assert_true(
        ($partial['status'] === 201)
        && in_array('cash', $partialTypes, true)
        && in_array('fx_diff', $partialTypes, true)
        && ($saleRow['status'] ?? '') === 'PARTIAL'
        && Domain\Money::compare((string) ($saleRow['balance_orig'] ?? '0'), '66.0000') === 0,
        'Abono parcial USD con diferencial cambiario'
    );

    $saleVes = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyA,
        'party_id' => $clientId,
        'period_id' => $periodIdA,
        'invoice_type' => 'VENTA',
        'invoice_number' => 'FV-VES-1',
        'invoice_date' => '2026-12-12',
        'currency_code' => 'VES',
        'publish' => true,
        'lines' => [[
            'description' => 'Venta VES',
            'quantity' => '1.0000',
            'unit_price_orig' => '1000.0000',
            'tax_code' => 'IVA',
        ]],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-sale-ves-' . $suffix,
    ], $cookieA);
    $saleVesId = (string) ($saleVes['body']['invoice']['id'] ?? '');
    assert_true(
        $saleVesId !== ''
        && Domain\Money::compare((string) ($saleVes['body']['invoice']['tax_orig'] ?? '0'), '160.0000') === 0,
        'Venta VES para retenciones'
    );

    $whPay = http_json('POST', $base . '/api/payments/allocate.php', [
        'company_id' => $companyA,
        'party_id' => $clientId,
        'period_id' => $periodIdA,
        'payment_type' => 'COBRO',
        'payment_date' => '2026-12-21',
        'currency_code' => 'VES',
        'amount_orig' => '1020.0000',
        'cash_account_id' => $cashVes,
        'allocations' => [
            ['invoice_id' => $saleVesId, 'allocation_type' => 'cash', 'amount_orig' => '1020.0000'],
            ['invoice_id' => $saleVesId, 'allocation_type' => 'withholding_iva', 'amount_orig' => '120.0000'],
            ['invoice_id' => $saleVesId, 'allocation_type' => 'withholding_islr', 'amount_orig' => '20.0000'],
        ],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-wh-' . $suffix,
    ], $cookieA);
    $whTypes = array_column($whPay['body']['payment']['allocations'] ?? [], 'allocation_type');
    $saleVesAfter = $pdo->prepare('SELECT balance_orig, status FROM invoices WHERE id = :id');
    $saleVesAfter->execute([':id' => $saleVesId]);
    $vesRow = $saleVesAfter->fetch(PDO::FETCH_ASSOC);
    assert_true(
        $whPay['status'] === 201
        && in_array('withholding_iva', $whTypes, true)
        && in_array('withholding_islr', $whTypes, true)
        && ($vesRow['status'] ?? '') === 'PAID'
        && Domain\Money::isZero((string) ($vesRow['balance_orig'] ?? '1')),
        'Cobro con retención IVA e ISLR'
    );

    $crossList = http_json(
        'GET',
        $base . '/api/parties/list.php?company_id=' . urlencode($companyB),
        null,
        [],
        $cookieA
    );
    assert_true($crossList['status'] === 403, 'Aislamiento cross-tenant en listado de terceros');

    $crossInvoice = http_json('POST', $base . '/api/invoices/create.php', [
        'company_id' => $companyB,
        'party_id' => $clientId,
        'period_id' => $periodIdB,
        'invoice_type' => 'VENTA',
        'invoice_number' => 'FV-X',
        'invoice_date' => '2026-12-10',
        'currency_code' => 'VES',
        'lines' => [[
            'description' => 'Cruce',
            'quantity' => '1.0000',
            'unit_price_orig' => '10.0000',
        ]],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-cross-inv-' . $suffix,
    ], $cookieA);
    assert_true($crossInvoice['status'] === 403, 'Aislamiento cross-tenant en alta de factura');

    $crossPay = http_json('POST', $base . '/api/payments/allocate.php', [
        'company_id' => $companyB,
        'party_id' => $clientId,
        'period_id' => $periodIdB,
        'payment_type' => 'COBRO',
        'payment_date' => '2026-12-20',
        'currency_code' => 'USD',
        'amount_orig' => '10.0000',
        'cash_account_id' => $cashFx,
        'allocations' => [[
            'invoice_id' => $saleUsdId,
            'allocation_type' => 'cash',
            'amount_orig' => '10.0000',
        ]],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p2-cross-pay-' . $suffix,
    ], $cookieA);
    assert_true($crossPay['status'] === 403, 'Aislamiento cross-tenant en asignación de pago');
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
}

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
