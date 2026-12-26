<?php
declare(strict_types=1);

$envFile = __DIR__ . '/env.php';
$fileEnv = is_file($envFile) ? require $envFile : [];
if (!is_array($fileEnv)) {
    $fileEnv = [];
}

$read = static function (string $key, string $default) use ($fileEnv): string {
    $fromGetenv = getenv($key);
    if ($fromGetenv !== false && $fromGetenv !== '') {
        return (string) $fromGetenv;
    }
    if (isset($_ENV[$key]) && (string) $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }
    if (isset($fileEnv[$key]) && (string) $fileEnv[$key] !== '') {
        return (string) $fileEnv[$key];
    }
    return $default;
};

return [
    'host' => $read('CONTARIA_DB_HOST', '127.0.0.1'),
    'port' => (int) $read('CONTARIA_DB_PORT', '3307'),
    'database' => $read('CONTARIA_DB_NAME', 'contaria_db'),
    'username' => $read('CONTARIA_DB_USER', 'root'),
    'password' => $read('CONTARIA_DB_PASS', ''),
    'charset' => $read('CONTARIA_DB_CHARSET', 'utf8mb4'),
];
