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
$port = 18084;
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

function build_xlsx(array $rows): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'p3x');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Hoja1" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>');
    $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $rIndex => $cols) {
        $rowNum = $rIndex + 1;
        $sheet .= '<row r="' . $rowNum . '">';
        foreach ($cols as $cIndex => $value) {
            $col = chr(65 + $cIndex);
            $ref = $col . $rowNum;
            $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . htmlspecialchars((string) $value, ENT_XML1) . '</t></is></c>';
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();
    $binary = (string) file_get_contents($tmp);
    unlink($tmp);
    return $binary;
}

$suffix = bin2hex(random_bytes(3));
$password = 'ClavePrueba1!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$userA = uuid_v4();
$userB = uuid_v4();
$userAuditor = uuid_v4();
$emailA = 'p3-a-' . $suffix . '@test.local';
$emailB = 'p3-b-' . $suffix . '@test.local';
$emailAuditor = 'p3-aud-' . $suffix . '@test.local';

$insertUser = $pdo->prepare(
    'INSERT INTO users (id, email, password_hash, full_name, is_active) VALUES (:id, :email, :hash, :name, 1)'
);
$insertUser->execute([':id' => $userA, ':email' => $emailA, ':hash' => $hash, ':name' => 'Contador P3 A']);
$insertUser->execute([':id' => $userB, ':email' => $emailB, ':hash' => $hash, ':name' => 'Contador P3 B']);
$insertUser->execute([':id' => $userAuditor, ':email' => $emailAuditor, ':hash' => $hash, ':name' => 'Auditor P3']);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root . '/database/tests/_phase3_server_out.log', 'w'],
    2 => ['file', $root . '/database/tests/_phase3_server_err.log', 'w'],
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

echo "Contaría — test_phase3_banking_assets_cli\n";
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
        'rif' => 'J-P3A-' . $suffix,
        'legal_name' => 'Empresa P3 A ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-company-a-' . $suffix,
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
        'rif' => 'J-P3B-' . $suffix,
        'legal_name' => 'Empresa P3 B ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfB,
        'Idempotency-Key' => 'p3-company-b-' . $suffix,
    ], $cookieB);
    $companyB = (string) ($createB['body']['company']['id'] ?? '');
    assert_true($createB['status'] === 201 && $companyB !== '', 'Creación empresa B');

    $periodA = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyA,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-period-a-' . $suffix,
    ], $cookieA);
    $periodIdA = (string) ($periodA['body']['period']['id'] ?? '');
    assert_true($periodIdA !== '', 'Período abierto empresa A');

    $accountsA = http_json('GET', $base . '/api/accounts/list.php?company_id=' . urlencode($companyA), null, [], $cookieA);
    $bankGl = account_id($accountsA['body']['accounts'] ?? [], '1.1.01.003');
    $equity = account_id($accountsA['body']['accounts'] ?? [], '3.1.01');
    $assetAcc = account_id($accountsA['body']['accounts'] ?? [], '1.2.01.001');
    $accumAcc = account_id($accountsA['body']['accounts'] ?? [], '1.2.01.002');
    $expenseAcc = account_id($accountsA['body']['accounts'] ?? [], '6.1.01');
    assert_true(
        $bankGl !== null && $equity !== null && $assetAcc !== null && $accumAcc !== null && $expenseAcc !== null,
        'Cuentas banco, patrimonio, PPE, acumulada y gasto'
    );

    $bankCreate = http_json('POST', $base . '/api/banks/accounts_create.php', [
        'company_id' => $companyA,
        'gl_account_id' => $bankGl,
        'bank_name' => 'Banco Prueba',
        'account_number' => '0102-0001',
        'currency_code' => 'VES',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-bank-' . $suffix,
    ], $cookieA);
    $bankAccountId = (string) ($bankCreate['body']['bank_account']['id'] ?? '');
    assert_true($bankCreate['status'] === 201 && $bankAccountId !== '', 'Alta de cuenta bancaria VES');

    $csv = "fecha,descripcion,monto,referencia\n"
        . "20/12/2026,Deposito cliente,1500.0000,DEP-1\n"
        . "21/12/2026,Pago proveedor,-250.0000,PAG-1\n";
    $import1 = http_json('POST', $base . '/api/banks/import.php', [
        'company_id' => $companyA,
        'bank_account_id' => $bankAccountId,
        'format' => 'CSV',
        'source_name' => 'extracto.csv',
        'content' => $csv,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-import-csv-' . $suffix,
    ], $cookieA);
    assert_true(
        $import1['status'] === 201
        && (int) ($import1['body']['import']['imported_count'] ?? 0) === 2
        && (int) ($import1['body']['import']['skipped_count'] ?? -1) === 0,
        'Importación CSV de extracto'
    );

    $importReplay = http_json('POST', $base . '/api/banks/import.php', [
        'company_id' => $companyA,
        'bank_account_id' => $bankAccountId,
        'format' => 'CSV',
        'source_name' => 'extracto.csv',
        'content' => $csv,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-import-csv-' . $suffix,
    ], $cookieA);
    assert_true(($importReplay['body']['idempotent_replay'] ?? false) === true, 'Reintento Idempotency-Key de importación');

    $import2 = http_json('POST', $base . '/api/banks/import.php', [
        'company_id' => $companyA,
        'bank_account_id' => $bankAccountId,
        'format' => 'CSV',
        'source_name' => 'extracto.csv',
        'content' => $csv,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-import-csv-again-' . $suffix,
    ], $cookieA);
    $lineCount = $pdo->prepare('SELECT COUNT(*) FROM bank_statement_lines WHERE company_id = :c AND bank_account_id = :b');
    $lineCount->execute([':c' => $companyA, ':b' => $bankAccountId]);
    assert_true(
        (int) ($import2['body']['import']['imported_count'] ?? -1) === 0
        && (int) ($import2['body']['import']['skipped_count'] ?? 0) === 2
        && (int) $lineCount->fetchColumn() === 2,
        'Reimportación CSV no duplica líneas por hash'
    );

    $xlsx = build_xlsx([
        ['fecha', 'descripcion', 'monto', 'referencia'],
        ['22/12/2026', 'Comision bancaria', '-15.0000', 'COM-1'],
    ]);
    $importXlsx = http_json('POST', $base . '/api/banks/import.php', [
        'company_id' => $companyA,
        'bank_account_id' => $bankAccountId,
        'format' => 'XLSX',
        'source_name' => 'extracto.xlsx',
        'content_base64' => base64_encode($xlsx),
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-import-xlsx-' . $suffix,
    ], $cookieA);
    assert_true(
        $importXlsx['status'] === 201 && (int) ($importXlsx['body']['import']['imported_count'] ?? 0) === 1,
        'Importación XLSX de extracto'
    );

    $draft = http_json('POST', $base . '/api/journal/create_draft.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'entry_date' => '2026-12-20',
        'description' => 'Deposito banco',
        'lines' => [
            [
                'account_id' => $bankGl,
                'currency_code' => 'VES',
                'amount_orig' => '1500.0000',
                'side' => 'DEBIT',
            ],
            [
                'account_id' => $equity,
                'currency_code' => 'VES',
                'amount_orig' => '1500.0000',
                'side' => 'CREDIT',
            ],
        ],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-journal-' . $suffix,
    ], $cookieA);
    $entryId = (string) ($draft['body']['entry']['id'] ?? '');
    $publish = http_json('POST', $base . '/api/journal/post.php', [
        'company_id' => $companyA,
        'entry_id' => $entryId,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-journal-post-' . $suffix,
    ], $cookieA);
    assert_true(($publish['body']['entry']['status'] ?? '') === 'PUBLISHED', 'Asiento bancario publicado para conciliar');

    $suggest = http_json(
        'GET',
        $base . '/api/banks/suggest.php?company_id=' . urlencode($companyA) . '&bank_account_id=' . urlencode($bankAccountId),
        null,
        [],
        $cookieA
    );
    $depositLineId = '';
    $journalLineId = '';
    foreach ($suggest['body']['suggestions'] ?? [] as $suggestion) {
        if (($suggestion['statement_line']['reference'] ?? '') === 'DEP-1') {
            $depositLineId = (string) ($suggestion['statement_line']['id'] ?? '');
            $journalLineId = (string) ($suggestion['candidates'][0]['id'] ?? '');
        }
    }
    assert_true($depositLineId !== '' && $journalLineId !== '', 'Sugerencia de conciliación por monto y cuenta');

    $match = http_json('POST', $base . '/api/banks/match.php', [
        'company_id' => $companyA,
        'statement_line_id' => $depositLineId,
        'journal_line_id' => $journalLineId,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-match-' . $suffix,
    ], $cookieA);
    assert_true(($match['body']['line']['match_status'] ?? '') === 'MATCHED', 'Conciliación asistida de línea de extracto');

    $cross = http_json(
        'GET',
        $base . '/api/banks/accounts_list.php?company_id=' . urlencode($companyA),
        null,
        [],
        $cookieB
    );
    assert_true(($cross['body']['ok'] ?? true) === false, 'Aislamiento: empresa B no lista bancos de A');

    $asset = http_json('POST', $base . '/api/assets/create.php', [
        'company_id' => $companyA,
        'asset_code' => 'AF-001',
        'name' => 'Mobiliario USD',
        'acquisition_date' => '2026-12-01',
        'currency_code' => 'USD',
        'cost_orig' => '1200.0000',
        'residual_value' => '0.0000',
        'useful_life_months' => 12,
        'fx_rate_to_ves' => '36.500000',
        'asset_account_id' => $assetAcc,
        'accum_account_id' => $accumAcc,
        'expense_account_id' => $expenseAcc,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-asset-' . $suffix,
    ], $cookieA);
    $assetId = (string) ($asset['body']['asset']['id'] ?? '');
    assert_true(
        $asset['status'] === 201
        && $assetId !== ''
        && (int) ($asset['body']['asset']['is_monetary'] ?? 1) === 0
        && ($asset['body']['asset']['currency_code'] ?? '') === 'USD',
        'Alta de activo fijo USD no monetario'
    );

    $depr1 = http_json('POST', $base . '/api/assets/depreciate.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'publish' => true,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-depr-' . $suffix,
    ], $cookieA);
    $created = $depr1['body']['created'][0] ?? [];
    $assetAfter = $pdo->prepare('SELECT accumulated_orig, last_depreciated_period, is_monetary FROM fixed_assets WHERE id = :id');
    $assetAfter->execute([':id' => $assetId]);
    $assetRow = $assetAfter->fetch(PDO::FETCH_ASSOC);
    $entryDepr = (string) ($created['journal_entry_id'] ?? '');
    $deprLines = $pdo->prepare('SELECT SUM(debit_ves) AS d, SUM(credit_ves) AS c FROM journal_lines WHERE entry_id = :id');
    $deprLines->execute([':id' => $entryDepr]);
    $deprSum = $deprLines->fetch(PDO::FETCH_ASSOC);
    assert_true(
        $depr1['status'] === 201
        && Domain\Money::compare((string) ($created['amount_orig'] ?? '0'), '100.0000') === 0
        && Domain\Money::compare((string) ($created['amount_ves'] ?? '0'), '3650.0000') === 0
        && ($created['status'] ?? '') === 'PUBLISHED'
        && Domain\Money::compare((string) ($assetRow['accumulated_orig'] ?? '0'), '100.0000') === 0
        && ($assetRow['last_depreciated_period'] ?? '') === $periodIdA
        && (int) ($assetRow['is_monetary'] ?? 1) === 0
        && Domain\Money::compare((string) ($deprSum['d'] ?? '0'), (string) ($deprSum['c'] ?? '1')) === 0,
        'Depreciación mensual publicada con tasa histórica y partida doble'
    );

    $depr2 = http_json('POST', $base . '/api/assets/depreciate.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'publish' => true,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-depr-again-' . $suffix,
    ], $cookieA);
    $schedCount = $pdo->prepare('SELECT COUNT(*) FROM depreciation_schedules WHERE fixed_asset_id = :id');
    $schedCount->execute([':id' => $assetId]);
    $assetAfter2 = $pdo->prepare('SELECT accumulated_orig FROM fixed_assets WHERE id = :id');
    $assetAfter2->execute([':id' => $assetId]);
    assert_true(
        ($depr2['body']['idempotent_replay'] ?? false) === true
        && (int) $schedCount->fetchColumn() === 1
        && Domain\Money::compare((string) $assetAfter2->fetchColumn(), '100.0000') === 0,
        'Segunda corrida de depreciación del mismo período es idempotente'
    );

    $budget = http_json('POST', $base . '/api/budgets/upsert.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
        'account_id' => $expenseAcc,
        'currency_code' => 'VES',
        'budget_amount_orig' => '4000.0000',
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'p3-budget-' . $suffix,
    ], $cookieA);
    $compare = http_json(
        'GET',
        $base . '/api/budgets/compare.php?company_id=' . urlencode($companyA) . '&period_id=' . urlencode($periodIdA),
        null,
        [],
        $cookieA
    );
    $compareRow = $compare['body']['rows'][0] ?? [];
    assert_true(
        $budget['status'] === 201
        && Domain\Money::compare((string) ($compareRow['budget_amount_ves'] ?? '0'), '4000.0000') === 0
        && Domain\Money::compare((string) ($compareRow['actual_ves'] ?? '0'), '3650.0000') === 0,
        'Presupuesto vs real del gasto de depreciación'
    );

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
    $audWrite = http_json('POST', $base . '/api/banks/import.php', [
        'company_id' => $companyA,
        'bank_account_id' => $bankAccountId,
        'format' => 'CSV',
        'content' => $csv,
    ], [
        'X-CSRF-Token' => $csrfAud,
        'Idempotency-Key' => 'p3-aud-import-' . $suffix,
    ], $cookieAud);
    $audRead = http_json(
        'GET',
        $base . '/api/assets/list.php?company_id=' . urlencode($companyA),
        null,
        [],
        $cookieAud
    );
    assert_true($audWrite['status'] === 403, 'AUDITOR no importa extractos');
    assert_true(($audRead['body']['ok'] ?? false) === true, 'AUDITOR lista activos');

    $noCsrf = http_json('POST', $base . '/api/assets/depreciate.php', [
        'company_id' => $companyA,
        'period_id' => $periodIdA,
    ], [
        'Idempotency-Key' => 'p3-nocsrf-' . $suffix,
    ], $cookieA);
    assert_true($noCsrf['status'] === 400, 'Depreciación sin CSRF es rechazada');
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
}

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
