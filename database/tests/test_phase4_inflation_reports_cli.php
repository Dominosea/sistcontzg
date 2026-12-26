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
$port = 18085;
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
    $raw = http_raw($method, $url, $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE), $headers, $cookie, $body !== null);
    $decoded = is_string($raw['raw']) ? json_decode($raw['raw'], true) : null;
    return [
        'status' => $raw['status'],
        'body' => is_array($decoded) ? $decoded : ['raw' => $raw['raw']],
        'content_type' => $raw['content_type'],
    ];
}

function http_raw(
    string $method,
    string $url,
    ?string $content,
    array $headers,
    string &$cookie,
    bool $jsonBody = false
): array {
    $headerLines = ['Accept: */*'];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    if ($cookie !== '') {
        $headerLines[] = 'Cookie: ' . $cookie;
    }
    if ($jsonBody) {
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
    $contentType = '';
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    foreach ($http_response_header ?? [] as $line) {
        if (stripos($line, 'Set-Cookie:') === 0) {
            $cookie = trim(explode(';', substr($line, strlen('Set-Cookie:')))[0]);
        }
        if (stripos($line, 'Content-Type:') === 0) {
            $contentType = trim(substr($line, strlen('Content-Type:')));
        }
    }
    return [
        'status' => $status,
        'raw' => is_string($raw) ? $raw : '',
        'content_type' => $contentType,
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

function publish_entry(
    string $base,
    string $companyId,
    string $periodId,
    string $csrf,
    string &$cookie,
    string $suffix,
    string $key,
    string $description,
    array $lines
): bool {
    $draft = http_json('POST', $base . '/api/journal/create_draft.php', [
        'company_id' => $companyId,
        'period_id' => $periodId,
        'entry_date' => '2026-12-20',
        'description' => $description,
        'lines' => $lines,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => $key . '-draft-' . $suffix,
    ], $cookie);
    $entryId = (string) ($draft['body']['entry']['id'] ?? '');
    $publish = http_json('POST', $base . '/api/journal/post.php', [
        'company_id' => $companyId,
        'entry_id' => $entryId,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => $key . '-post-' . $suffix,
    ], $cookie);
    return ($publish['body']['entry']['status'] ?? '') === 'PUBLISHED';
}

$suffix = bin2hex(random_bytes(3));
$password = 'ClavePrueba1!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$userA = uuid_v4();
$userB = uuid_v4();
$userAuditor = uuid_v4();
$emailA = 'p4-a-' . $suffix . '@test.local';
$emailB = 'p4-b-' . $suffix . '@test.local';
$emailAuditor = 'p4-aud-' . $suffix . '@test.local';

$insertUser = $pdo->prepare(
    'INSERT INTO users (id, email, password_hash, full_name, is_active) VALUES (:id, :email, :hash, :name, 1)'
);
$insertUser->execute([':id' => $userA, ':email' => $emailA, ':hash' => $hash, ':name' => 'Contador P4 A']);
$insertUser->execute([':id' => $userB, ':email' => $emailB, ':hash' => $hash, ':name' => 'Contador P4 B']);
$insertUser->execute([':id' => $userAuditor, ':email' => $emailAuditor, ':hash' => $hash, ':name' => 'Auditor P4']);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root . '/database/tests/_phase4_server_out.log', 'w'],
    2 => ['file', $root . '/database/tests/_phase4_server_err.log', 'w'],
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

echo "Contaría — test_phase4_inflation_reports_cli\n";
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
        'rif' => 'J-P4A-' . $suffix,
        'legal_name' => 'Empresa P4 A ' . $suffix,
        'functional_currency' => 'VES',
        'inflation_adjustment_enabled' => 1,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-company-a-' . $suffix,
    ], $cookieA);
    $companyA = (string) ($createA['body']['company']['id'] ?? '');
    assert_true($createA['status'] === 201 && $companyA !== '', 'Creación empresa VES con ajuste habilitado');

    $createUsd = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-P4U-' . $suffix,
        'legal_name' => 'Empresa P4 USD ' . $suffix,
        'functional_currency' => 'USD',
        'inflation_adjustment_enabled' => 1,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-company-usd-' . $suffix,
    ], $cookieA);
    $companyUsd = (string) ($createUsd['body']['company']['id'] ?? '');
    assert_true(
        $createUsd['status'] === 201
        && $companyUsd !== ''
        && ($createUsd['body']['company']['functional_currency'] ?? '') === 'USD',
        'Creación empresa USD'
    );

    $cookieB = '';
    $loginB = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailB,
        'password' => $password,
    ], [], $cookieB);
    $csrfB = (string) ($loginB['body']['csrf_token'] ?? '');
    $createB = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-P4B-' . $suffix,
        'legal_name' => 'Empresa P4 B ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfB,
        'Idempotency-Key' => 'p4-company-b-' . $suffix,
    ], $cookieB);
    $companyB = (string) ($createB['body']['company']['id'] ?? '');
    assert_true($createB['status'] === 201 && $companyB !== '', 'Creación empresa B');

    $periodA = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyA,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-period-a-' . $suffix,
    ], $cookieA);
    $periodIdA = (string) ($periodA['body']['period']['id'] ?? '');
    $periodUsd = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyUsd,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-period-usd-' . $suffix,
    ], $cookieA);
    $periodIdUsd = (string) ($periodUsd['body']['period']['id'] ?? '');
    assert_true($periodIdA !== '' && $periodIdUsd !== '', 'Períodos abiertos VES y USD');

    $accountsA = http_json('GET', $base . '/api/accounts/list.php?company_id=' . urlencode($companyA), null, [], $cookieA);
    $cash = account_id($accountsA['body']['accounts'] ?? [], '1.1.01.001');
    $equity = account_id($accountsA['body']['accounts'] ?? [], '3.1.01');
    $sales = account_id($accountsA['body']['accounts'] ?? [], '4.1.01');
    $expense = account_id($accountsA['body']['accounts'] ?? [], '6.1.01');
    $ppe = account_id($accountsA['body']['accounts'] ?? [], '1.2.01.001');
    assert_true(
        $cash !== null && $equity !== null && $sales !== null && $expense !== null && $ppe !== null,
        'Cuentas caja, capital, ventas, gasto y PPE'
    );

    $okCapital = publish_entry($base, $companyA, $periodIdA, $csrfA, $cookieA, $suffix, 'p4-cap', 'Aporte de capital', [
        ['account_id' => $cash, 'currency_code' => 'VES', 'amount_orig' => '1000.0000', 'side' => 'DEBIT'],
        ['account_id' => $equity, 'currency_code' => 'VES', 'amount_orig' => '1000.0000', 'side' => 'CREDIT'],
    ]);
    $okSale = publish_entry($base, $companyA, $periodIdA, $csrfA, $cookieA, $suffix, 'p4-sale', 'Venta contado', [
        ['account_id' => $cash, 'currency_code' => 'VES', 'amount_orig' => '500.0000', 'side' => 'DEBIT'],
        ['account_id' => $sales, 'currency_code' => 'VES', 'amount_orig' => '500.0000', 'side' => 'CREDIT'],
    ]);
    $okExp = publish_entry($base, $companyA, $periodIdA, $csrfA, $cookieA, $suffix, 'p4-exp', 'Gasto administración', [
        ['account_id' => $expense, 'currency_code' => 'VES', 'amount_orig' => '200.0000', 'side' => 'DEBIT'],
        ['account_id' => $cash, 'currency_code' => 'VES', 'amount_orig' => '200.0000', 'side' => 'CREDIT'],
    ]);
    $okPpe = publish_entry($base, $companyA, $periodIdA, $csrfA, $cookieA, $suffix, 'p4-ppe', 'Alta PPE', [
        ['account_id' => $ppe, 'currency_code' => 'VES', 'amount_orig' => '300.0000', 'side' => 'DEBIT'],
        ['account_id' => $cash, 'currency_code' => 'VES', 'amount_orig' => '300.0000', 'side' => 'CREDIT'],
    ]);
    assert_true($okCapital && $okSale && $okExp && $okPpe, 'Asientos publicados para reportes de cierre');

    $bg = http_json(
        'GET',
        $base . '/api/reports/balance_general.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA),
        null,
        [],
        $cookieA
    );
    assert_true(
        ($bg['body']['ok'] ?? false) === true
        && ($bg['body']['balanced'] ?? false) === true
        && Domain\Money::compare((string) ($bg['body']['activo_ves'] ?? '0'), '1300.0000') === 0
        && Domain\Money::compare((string) ($bg['body']['resultado_ves'] ?? '0'), '300.0000') === 0,
        'Balance General cuadrado en VES'
    );

    $er = http_json(
        'GET',
        $base . '/api/reports/estado_resultados.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA),
        null,
        [],
        $cookieA
    );
    assert_true(
        ($er['body']['ok'] ?? false) === true
        && Domain\Money::compare((string) ($er['body']['ingresos_ves'] ?? '0'), '500.0000') === 0
        && Domain\Money::compare((string) ($er['body']['egresos_ves'] ?? '0'), '200.0000') === 0
        && Domain\Money::compare((string) ($er['body']['resultado_ves'] ?? '0'), '300.0000') === 0,
        'Estado de Resultados del período'
    );

    $inv = http_json(
        'GET',
        $base . '/api/reports/inventarios_balances.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA),
        null,
        [],
        $cookieA
    );
    assert_true(
        ($inv['body']['ok'] ?? false) === true && ($inv['body']['balanced'] ?? false) === true,
        'Libro de Inventarios y Balances cuadrado'
    );

    $csv = http_raw(
        'GET',
        $base . '/api/reports/balance_general.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA) . '&format=CSV',
        null,
        [],
        $cookieA
    );
    assert_true(
        $csv['status'] === 200
        && str_contains($csv['content_type'], 'text/csv')
        && str_contains($csv['raw'], '1.300,00'),
        'Exportación CSV de Balance General en formato es-VE'
    );

    $xlsx = http_raw(
        'GET',
        $base . '/api/reports/estado_resultados.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA) . '&format=XLSX',
        null,
        [],
        $cookieA
    );
    assert_true(
        $xlsx['status'] === 200
        && str_contains($xlsx['content_type'], 'spreadsheetml')
        && str_starts_with($xlsx['raw'], 'PK'),
        'Exportación Excel de Estado de Resultados'
    );

    $export = http_json(
        'GET',
        $base . '/api/reports/export_company.php?company_id=' . urlencode($companyA),
        null,
        [],
        $cookieA
    );
    assert_true(
        ($export['body']['ok'] ?? false) === true
        && ($export['body']['company']['id'] ?? '') === $companyA
        && count($export['body']['journal_entries'] ?? []) >= 4
        && count($export['body']['accounts'] ?? []) > 0,
        'Exportación completa de datos de la empresa'
    );

    $cross = http_json(
        'GET',
        $base . '/api/reports/export_company.php?company_id=' . urlencode($companyA),
        null,
        [],
        $cookieB
    );
    assert_true(($cross['body']['ok'] ?? true) === false, 'Aislamiento: empresa B no exporta datos de A');

    $snapshot = http_json('POST', $base . '/api/reports/closing_snapshot.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-snap-' . $suffix,
    ], $cookieA);
    $snapshotReplay = http_json('POST', $base . '/api/reports/closing_snapshot.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-snap-' . $suffix,
    ], $cookieA);
    assert_true(
        $snapshot['status'] === 201
        && ($snapshotReplay['body']['idempotent_replay'] ?? false) === true,
        'Snapshot de cierre e idempotencia'
    );

    $inpcOrigin = http_json('POST', $base . '/api/inflation/index_upsert.php', [
        'company_id' => $companyA,
        'index_date' => '2026-11-30',
        'inpc_value' => '100.000000',
        'source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        'notes' => 'REVISAR_CONTADOR: INPC de prueba, no es valor oficial BCV',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-inpc-origin-' . $suffix,
    ], $cookieA);
    $inpcClose = http_json('POST', $base . '/api/inflation/index_upsert.php', [
        'company_id' => $companyA,
        'index_date' => '2026-12-31',
        'inpc_value' => '110.000000',
        'source_ref' => 'FIXTURE_TEST_REVISAR_CONTADOR',
        'notes' => 'REVISAR_CONTADOR: INPC de prueba, no es valor oficial BCV',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-inpc-close-' . $suffix,
    ], $cookieA);
    assert_true(
        ($inpcOrigin['body']['ok'] ?? false) === true && ($inpcClose['body']['ok'] ?? false) === true,
        'Carga de INPC de prueba'
    );

    $usdRun = http_json('POST', $base . '/api/inflation/run.php', [
        'company_id' => $companyUsd,
        'period_id' => $periodIdUsd,
        'origin_index_date' => '2026-11-30',
        'closing_index_date' => '2026-12-31',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-usd-run-' . $suffix,
    ], $cookieA);
    assert_true(
        $usdRun['status'] === 422
        && str_contains((string) ($usdRun['body']['error'] ?? ''), 'USD'),
        'Bloqueo de ajuste por inflación en empresa USD'
    );

    $vesRun = http_json('POST', $base . '/api/inflation/run.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'origin_index_date' => '2026-11-30',
        'closing_index_date' => '2026-12-31',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-ves-run-' . $suffix,
    ], $cookieA);
    $ppeLine = null;
    foreach ($vesRun['body']['lines'] ?? [] as $line) {
        if (($line['account_code'] ?? '') === '1.2.01.001') {
            $ppeLine = $line;
        }
    }
    assert_true(
        $vesRun['status'] === 201
        && ($vesRun['body']['run']['status'] ?? '') === 'CALCULATED'
        && Domain\Money::compare((string) ($vesRun['body']['run']['factor'] ?? '0'), '1.100000', 6) === 0
        && $ppeLine !== null
        && Domain\Money::compare((string) ($ppeLine['historical_ves'] ?? '0'), '300.0000') === 0
        && Domain\Money::compare((string) ($ppeLine['restated_ves'] ?? '0'), '330.0000') === 0,
        'Corrida VEN-NIF de empresa VES reexpresa partida no monetaria'
    );

    $vesReplay = http_json('POST', $base . '/api/inflation/run.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'origin_index_date' => '2026-11-30',
        'closing_index_date' => '2026-12-31',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p4-ves-run-' . $suffix,
    ], $cookieA);
    assert_true(($vesReplay['body']['idempotent_replay'] ?? false) === true, 'Reintento Idempotency-Key de ajuste por inflación');

    $pdo->prepare(
        'INSERT INTO memberships (id, user_id, company_id, role, is_active) VALUES (:id, :user_id, :company_id, \'AUDITOR\', 1)'
    )->execute([
        ':id' => uuid_v4(),
        ':user_id' => $userAuditor,
        ':company_id' => $companyA,
    ]);
    $cookieAud = '';
    $loginAud = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailAuditor,
        'password' => $password,
    ], [], $cookieAud);
    $csrfAud = (string) ($loginAud['body']['csrf_token'] ?? '');
    $audRead = http_json(
        'GET',
        $base . '/api/reports/balance_general.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA),
        null,
        [],
        $cookieAud
    );
    $audWrite = http_json('POST', $base . '/api/inflation/run.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'origin_index_date' => '2026-11-30',
        'closing_index_date' => '2026-12-31',
    ], [
        'X-CSRF-Token' => $csrfAud,
        'Idempotency-Key' => 'p4-aud-run-' . $suffix,
    ], $cookieAud);
    assert_true(($audRead['body']['ok'] ?? false) === true, 'AUDITOR consulta Balance General');
    assert_true($audWrite['status'] === 403, 'AUDITOR no ejecuta ajuste por inflación');

    $noCsrf = http_json('POST', $base . '/api/reports/closing_snapshot.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
    ], [
        'Idempotency-Key' => 'p4-nocsrf-' . $suffix,
    ], $cookieA);
    assert_true($noCsrf['status'] === 400, 'Snapshot sin CSRF es rechazado');
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
}

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
