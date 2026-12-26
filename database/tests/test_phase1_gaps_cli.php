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
$port = 18081;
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
            'timeout' => 15,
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

$suffix = bin2hex(random_bytes(3));
$password = 'ClavePrueba1!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$userId = uuid_v4();
$email = 'gaps-' . $suffix . '@test.local';

$insertUser = $pdo->prepare(
    'INSERT INTO users (id, email, password_hash, full_name, is_active) VALUES (:id, :email, :hash, :name, 1)'
);
$insertUser->execute([':id' => $userId, ':email' => $email, ':hash' => $hash, ':name' => 'Contador Gaps']);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root . '/database/tests/_gaps_server_out.log', 'w'],
    2 => ['file', $root . '/database/tests/_gaps_server_err.log', 'w'],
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

echo "Contaría — test_phase1_gaps_cli\n";
echo "API: {$base}\n";
echo "Base: {$config['database']} @ {$config['host']}:{$config['port']}\n\n";

try {
    $cookie = '';
    $login = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $email,
        'password' => $password,
    ], [], $cookie);
    assert_true(($login['body']['ok'] ?? false) === true && $cookie !== '', 'Login de prueba');
    $csrf = (string) ($login['body']['csrf_token'] ?? '');

    $createCompany = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-GAPS-' . $suffix,
        'legal_name' => 'Empresa Gaps ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'company-gaps-' . $suffix,
    ], $cookie);
    $companyId = (string) ($createCompany['body']['company']['id'] ?? '');
    assert_true($createCompany['status'] === 201 && $companyId !== '', 'Creación de empresa de prueba');

    $createPeriod = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyId,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'period-gaps-' . $suffix,
    ], $cookie);
    $periodId = (string) ($createPeriod['body']['period']['id'] ?? '');
    assert_true(
        $createPeriod['status'] === 201
        && $periodId !== ''
        && ($createPeriod['body']['period']['status'] ?? '') === 'ABIERTO'
        && (int) ($createPeriod['body']['period']['fiscal_year'] ?? 0) === 2026
        && (int) ($createPeriod['body']['period']['fiscal_month'] ?? 0) === 12,
        'Alta de período mes/año ABIERTO'
    );

    $dupPeriod = http_json('POST', $base . '/api/periods/create.php', [
        'company_id' => $companyId,
        'fiscal_year' => 2026,
        'fiscal_month' => 12,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'period-gaps-dup-' . $suffix,
    ], $cookie);
    assert_true(
        ($dupPeriod['body']['ok'] ?? true) === false,
        'Rechazo de período duplicado'
    );

    $accounts = http_json(
        'GET',
        $base . '/api/accounts/list.php?company_id=' . urlencode($companyId),
        null,
        [],
        $cookie
    );
    $cash = null;
    $sales = null;
    foreach (($accounts['body']['accounts'] ?? []) as $account) {
        if (($account['code'] ?? '') === '1.1.01.001') {
            $cash = $account['id'];
        }
        if (($account['code'] ?? '') === '4.1.01') {
            $sales = $account['id'];
        }
    }
    assert_true($cash !== null && $sales !== null, 'Cuentas imputables disponibles');

    $draft = http_json('POST', $base . '/api/journal/create_draft.php', [
        'company_id' => $companyId,
        'period_id' => $periodId,
        'entry_date' => '2026-12-15',
        'description' => 'Asiento de cuadre',
        'lines' => [
            ['account_id' => $cash, 'currency_code' => 'VES', 'amount_orig' => '25.0000', 'side' => 'DEBIT'],
            ['account_id' => $sales, 'currency_code' => 'VES', 'amount_orig' => '25.0000', 'side' => 'CREDIT'],
        ],
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'draft-gaps-' . $suffix,
    ], $cookie);
    $entryId = (string) ($draft['body']['entry']['id'] ?? '');
    assert_true($entryId !== '' && isset($draft['body']['entry']['lines'][0]), 'Borrador creado con líneas');

    $detail = http_json(
        'GET',
        $base . '/api/journal/detail.php?company_id=' . urlencode($companyId) . '&entry_id=' . urlencode($entryId),
        null,
        [],
        $cookie
    );
    $detailLines = $detail['body']['entry']['lines'] ?? [];
    $firstLine = $detailLines[0] ?? [];
    assert_true(
        ($detail['body']['ok'] ?? false) === true
        && ($detail['body']['entry']['id'] ?? '') === $entryId
        && count($detailLines) === 2
        && isset($firstLine['currency_code'], $firstLine['fx_rate_to_ves'], $firstLine['debit_ves'], $firstLine['credit_ves'])
        && ($firstLine['currency_code'] ?? '') === 'VES',
        'Detalle de asiento con moneda original, tasa y montos VES'
    );

    $post = http_json('POST', $base . '/api/journal/post.php', [
        'company_id' => $companyId,
        'entry_id' => $entryId,
    ], [
        'X-CSRF-Token' => $csrf,
        'Idempotency-Key' => 'post-gaps-' . $suffix,
    ], $cookie);
    $postLines = $post['body']['entry']['lines'] ?? [];
    assert_true(
        ($post['body']['entry']['status'] ?? '') === 'PUBLISHED'
        && ($post['body']['idempotent_replay'] ?? true) === false
        && count($postLines) === 2
        && isset($postLines[0]['debit_ves'], $postLines[0]['credit_ves']),
        'Publicación compatible e incluye líneas'
    );

    $comprobacion = http_json(
        'GET',
        $base . '/api/reports/comprobacion.php?company_id=' . urlencode($companyId) . '&period_id=' . urlencode($periodId),
        null,
        [],
        $cookie
    );
    $debit = (string) ($comprobacion['body']['debit_total_ves'] ?? '');
    $credit = (string) ($comprobacion['body']['credit_total_ves'] ?? '');
    assert_true(
        ($comprobacion['body']['ok'] ?? false) === true
        && ($comprobacion['body']['balanced'] ?? false) === true
        && $debit !== ''
        && Domain\Money::compare($debit, $credit) === 0
        && Domain\Money::compare($debit, '25.0000') === 0,
        'Cuadre de balance de comprobación'
    );

    $diario = http_json(
        'GET',
        $base . '/api/reports/diario.php?company_id=' . urlencode($companyId) . '&period_id=' . urlencode($periodId),
        null,
        [],
        $cookie
    );
    assert_true(
        ($diario['body']['ok'] ?? false) === true
        && ($diario['body']['balanced'] ?? false) === true
        && isset($diario['body']['entries'][0]['lines'][0]['currency_code']),
        'Libro diario publicado y cuadrado'
    );

    $mayor = http_json(
        'GET',
        $base . '/api/reports/mayor.php?company_id=' . urlencode($companyId)
            . '&period_id=' . urlencode($periodId)
            . '&account_id=' . urlencode((string) $cash),
        null,
        [],
        $cookie
    );
    assert_true(
        ($mayor['body']['ok'] ?? false) === true
        && Domain\Money::compare((string) ($mayor['body']['debit_total_ves'] ?? '0'), '25.0000') === 0,
        'Libro mayor de caja con movimiento publicado'
    );
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
}

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
