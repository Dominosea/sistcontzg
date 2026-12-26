<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/src/bootstrap.php';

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
$port = 18080;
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
            'timeout' => 10,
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

$userA = uuid_v4();
$userB = uuid_v4();
$userAuditor = uuid_v4();
$emailA = 'admin-a-' . $suffix . '@test.local';
$emailB = 'admin-b-' . $suffix . '@test.local';
$emailAuditor = 'auditor-a-' . $suffix . '@test.local';

$insertUser = $pdo->prepare(
    'INSERT INTO users (id, email, password_hash, full_name, is_active) VALUES (:id, :email, :hash, :name, 1)'
);
$insertUser->execute([':id' => $userA, ':email' => $emailA, ':hash' => $hash, ':name' => 'Admin A']);
$insertUser->execute([':id' => $userB, ':email' => $emailB, ':hash' => $hash, ':name' => 'Admin B']);
$insertUser->execute([':id' => $userAuditor, ':email' => $emailAuditor, ':hash' => $hash, ':name' => 'Auditor A']);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root . '/database/tests/_api_server_out.log', 'w'],
    2 => ['file', $root . '/database/tests/_api_server_err.log', 'w'],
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

echo "Contaría — test_api_rbac_cli\n";
echo "API: {$base}\n";
echo "Base: {$config['database']} @ {$config['host']}:{$config['port']}\n\n";

try {
    $cookieA = '';
    $loginA = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailA,
        'password' => $password,
    ], [], $cookieA);
    assert_true(($loginA['body']['ok'] ?? false) === true && $cookieA !== '', 'Login usuario A');
    $csrfA = (string) ($loginA['body']['csrf_token'] ?? '');

    $createA = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-RBACA-' . $suffix,
        'legal_name' => 'Empresa RBAC A ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'company-a-' . $suffix,
    ], $cookieA);
    $companyA = (string) ($createA['body']['company']['id'] ?? '');
    assert_true($createA['status'] === 201 && $companyA !== '', 'Creación de empresa A');

    $cookieB = '';
    $loginB = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailB,
        'password' => $password,
    ], [], $cookieB);
    $csrfB = (string) ($loginB['body']['csrf_token'] ?? '');
    $createB = http_json('POST', $base . '/api/companies/create.php', [
        'rif' => 'J-RBACB-' . $suffix,
        'legal_name' => 'Empresa RBAC B ' . $suffix,
    ], [
        'X-CSRF-Token' => $csrfB,
        'Idempotency-Key' => 'company-b-' . $suffix,
    ], $cookieB);
    $companyB = (string) ($createB['body']['company']['id'] ?? '');
    assert_true($createB['status'] === 201 && $companyB !== '', 'Creación de empresa B');

    $periodA = uuid_v4();
    $periodB = uuid_v4();
    $insPeriod = $pdo->prepare(
        'INSERT INTO fiscal_periods (id, company_id, fiscal_year, fiscal_month, status)
         VALUES (:id, :company_id, 2026, 12, \'ABIERTO\')'
    );
    $insPeriod->execute([':id' => $periodA, ':company_id' => $companyA]);
    $insPeriod->execute([':id' => $periodB, ':company_id' => $companyB]);

    $mem = $pdo->prepare(
        'INSERT INTO memberships (id, user_id, company_id, role, is_active)
         VALUES (:id, :user_id, :company_id, \'AUDITOR\', 1)'
    );
    $mem->execute([
        ':id' => uuid_v4(),
        ':user_id' => $userAuditor,
        ':company_id' => $companyA,
    ]);

    $accountsA = http_json(
        'GET',
        $base . '/api/accounts/list.php?company_id=' . urlencode($companyA),
        null,
        [],
        $cookieA
    );
    $cashA = null;
    $salesA = null;
    foreach (($accountsA['body']['accounts'] ?? []) as $account) {
        if (($account['code'] ?? '') === '1.1.01.001') {
            $cashA = $account['id'];
        }
        if (($account['code'] ?? '') === '4.1.01') {
            $salesA = $account['id'];
        }
    }
    assert_true($cashA !== null && $salesA !== null, 'Cuentas imputables de empresa A disponibles');

    $crossRead = http_json(
        'GET',
        $base . '/api/accounts/list.php?company_id=' . urlencode($companyB),
        null,
        [],
        $cookieA
    );
    assert_true(
        $crossRead['status'] === 403 && ($crossRead['body']['ok'] ?? true) === false,
        'Denegación cross-tenant en lectura'
    );

    $crossJournalRead = http_json(
        'GET',
        $base . '/api/journal/list.php?company_id=' . urlencode($companyB),
        null,
        [],
        $cookieA
    );
    assert_true(
        $crossJournalRead['status'] === 403,
        'Denegación cross-tenant en lectura de asientos'
    );

    $crossWrite = http_json('POST', $base . '/api/journal/create_draft.php', [
        'company_id' => $companyB,
        'period_id' => $periodB,
        'entry_date' => '2026-12-15',
        'description' => 'Intento cross-tenant',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '10.0000', 'side' => 'DEBIT'],
            ['account_id' => $salesA, 'currency_code' => 'VES', 'amount_orig' => '10.0000', 'side' => 'CREDIT'],
        ],
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'cross-write-' . $suffix,
    ], $cookieA);
    assert_true(
        $crossWrite['status'] === 403 && ($crossWrite['body']['ok'] ?? true) === false,
        'Denegación cross-tenant en escritura'
    );

    $cookieAud = '';
    $loginAud = http_json('POST', $base . '/api/auth/login.php', [
        'email' => $emailAuditor,
        'password' => $password,
    ], [], $cookieAud);
    $csrfAud = (string) ($loginAud['body']['csrf_token'] ?? '');
    $audRead = http_json(
        'GET',
        $base . '/api/journal/list.php?company_id=' . urlencode($companyA),
        null,
        [],
        $cookieAud
    );
    assert_true(($audRead['body']['ok'] ?? false) === true, 'AUDITOR puede leer asientos de su empresa');

    $audWrite = http_json('POST', $base . '/api/journal/create_draft.php', [
        'company_id' => $companyA,
        'period_id' => $periodA,
        'entry_date' => '2026-12-15',
        'description' => 'Intento de auditor',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '10.0000', 'side' => 'DEBIT'],
            ['account_id' => $salesA, 'currency_code' => 'VES', 'amount_orig' => '10.0000', 'side' => 'CREDIT'],
        ],
    ], [
        'X-CSRF-Token' => $csrfAud,
        'Idempotency-Key' => 'auditor-write-' . $suffix,
    ], $cookieAud);
    assert_true(
        $audWrite['status'] === 403 && ($audWrite['body']['ok'] ?? true) === false,
        'Bloqueo de AUDITOR en escrituras'
    );

    $idemKey = 'draft-' . $suffix;
    $draftPayload = [
        'company_id' => $companyA,
        'period_id' => $periodA,
        'entry_date' => '2026-12-15',
        'description' => 'Asiento idempotente',
        'lines' => [
            ['account_id' => $cashA, 'currency_code' => 'VES', 'amount_orig' => '15.0000', 'side' => 'DEBIT'],
            ['account_id' => $salesA, 'currency_code' => 'VES', 'amount_orig' => '15.0000', 'side' => 'CREDIT'],
        ],
    ];
    $draft1 = http_json('POST', $base . '/api/journal/create_draft.php', $draftPayload, [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => $idemKey,
    ], $cookieA);
    $draft2 = http_json('POST', $base . '/api/journal/create_draft.php', $draftPayload, [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => $idemKey,
    ], $cookieA);
    $entryId = (string) ($draft1['body']['entry']['id'] ?? '');
    assert_true(
        $entryId !== ''
        && $entryId === (string) ($draft2['body']['entry']['id'] ?? '')
        && ($draft2['body']['idempotent_replay'] ?? false) === true,
        'Idempotencia en creación de asiento'
    );

    $post1 = http_json('POST', $base . '/api/journal/post.php', [
        'company_id' => $companyA,
        'entry_id' => $entryId,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'post-' . $suffix,
    ], $cookieA);
    $post2 = http_json('POST', $base . '/api/journal/post.php', [
        'company_id' => $companyA,
        'entry_id' => $entryId,
    ], [
        'X-CSRF-Token' => $csrfA,
        'Idempotency-Key' => 'post-' . $suffix,
    ], $cookieA);
    assert_true(
        ($post1['body']['entry']['status'] ?? '') === 'PUBLISHED'
        && ($post2['body']['entry']['status'] ?? '') === 'PUBLISHED'
        && (string) ($post1['body']['entry']['id'] ?? '') === (string) ($post2['body']['entry']['id'] ?? '')
        && ($post2['body']['idempotent_replay'] ?? false) === true,
        'Idempotencia en publicación de asiento'
    );

    $audit = $pdo->prepare(
        'SELECT action FROM audit_logs WHERE company_id = :company_id ORDER BY id ASC'
    );
    $audit->execute([':company_id' => $companyA]);
    $actions = array_column($audit->fetchAll(PDO::FETCH_ASSOC), 'action');
    assert_true(
        in_array('COMPANY_CREATED', $actions, true)
        && in_array('ENTRY_DRAFT_CREATED', $actions, true)
        && in_array('ENTRY_PUBLISHED', $actions, true),
        'Registro en audit_logs de creación y publicación'
    );
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
}

echo "\nResultado: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
