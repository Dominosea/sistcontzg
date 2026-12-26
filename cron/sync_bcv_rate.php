<?php
declare(strict_types=1);

use Domain\Money;
use Repositories\ExchangeRateRepository;

$root = dirname(__DIR__);
$app = require $root . '/src/bootstrap.php';
require_once $root . '/src/Domain/Money.php';
require_once $root . '/src/Repositories/ExchangeRateRepository.php';

$cacheDir = __DIR__ . '/cache';
$lockDir = __DIR__ . '/locks';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0775, true);
}
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile = $lockDir . '/bcv_sync.lock';
$cacheFile = $cacheDir . '/bcv_rates.json';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false) {
    fwrite(STDERR, "No se pudo abrir el archivo de bloqueo.\n");
    exit(1);
}
if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Ya hay una sincronización BCV en curso.\n");
    fclose($lockHandle);
    exit(1);
}

$ratesRepo = new ExchangeRateRepository($app['pdo']);

function bcv_decimal(string $raw): string
{
    $normalized = str_replace('.', '', trim($raw));
    $normalized = str_replace(',', '.', $normalized);
    return Money::rate($normalized);
}

function fetch_bcv_html(): ?string
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 25,
            'header' => "User-Agent: ContariaBcvSync/1.0\r\nAccept: text/html\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $html = @file_get_contents('https://www.bcv.org.ve/', false, $context);
    return is_string($html) && $html !== '' ? $html : null;
}

function parse_bcv_html(string $html): ?array
{
    $usd = null;
    $eur = null;
    $date = null;
    if (preg_match('/id="dolar".*?<strong class="strong-tb">\s*([0-9\.\,]+)\s*<\/strong>/si', $html, $m)) {
        $usd = bcv_decimal($m[1]);
    }
    if (preg_match('/id="euro".*?<strong class="strong-tb">\s*([0-9\.\,]+)\s*<\/strong>/si', $html, $m)) {
        $eur = bcv_decimal($m[1]);
    }
    if (preg_match('/Fecha Valor:.*?content="(\d{4}-\d{2}-\d{2})/si', $html, $m)) {
        $date = $m[1];
    }
    if ($usd === null || $eur === null || $date === null) {
        return null;
    }
    if (Money::compare($usd, '0', Money::RATE_SCALE) <= 0 || Money::compare($eur, '0', Money::RATE_SCALE) <= 0) {
        return null;
    }
    return [
        'rate_date' => $date,
        'USD' => $usd,
        'EUR' => $eur,
        'source' => 'BCV_OFFICIAL',
        'fetched_at' => date('c'),
        'from_cache' => false,
    ];
}

function read_cache(string $cacheFile): ?array
{
    if (!is_file($cacheFile)) {
        return null;
    }
    $raw = file_get_contents($cacheFile);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['rate_date']) || empty($data['USD']) || empty($data['EUR'])) {
        return null;
    }
    $data['from_cache'] = true;
    return $data;
}

try {
    $payload = null;
    $html = fetch_bcv_html();
    if ($html !== null) {
        $payload = parse_bcv_html($html);
    }
    if ($payload === null) {
        $payload = read_cache($cacheFile);
        if ($payload === null) {
            throw new RuntimeException('No se pudo obtener la tasa BCV ni hay caché de respaldo.');
        }
        fwrite(STDOUT, "BCV no disponible. Se usa caché de respaldo.\n");
    } else {
        file_put_contents(
            $cacheFile,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    $usdId = $ratesRepo->insertOfficial('USD', (string) $payload['rate_date'], Money::rate((string) $payload['USD']));
    $eurId = $ratesRepo->insertOfficial('EUR', (string) $payload['rate_date'], Money::rate((string) $payload['EUR']));

    fwrite(STDOUT, 'USD ' . $payload['USD'] . ' EUR ' . $payload['EUR'] . ' fecha ' . $payload['rate_date'] . PHP_EOL);
    fwrite(STDOUT, 'ids ' . $usdId . ' ' . $eurId . PHP_EOL);
    fwrite(STDOUT, !empty($payload['from_cache']) ? "origen=cache\n" : "origen=bcv\n");
    $exit = 0;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $exit = 1;
}

flock($lockHandle, LOCK_UN);
fclose($lockHandle);
exit($exit);
