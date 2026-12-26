<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/config/constants.php';

spl_autoload_register(static function (string $class) use ($root): void {
    $map = [
        'Domain\\' => $root . '/src/Domain/',
        'Services\\' => $root . '/src/Services/',
        'Repositories\\' => $root . '/src/Repositories/',
        'Http\\' => $root . '/src/Http/',
        'Support\\' => $root . '/src/Support/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = $dir . $relative . '.php';
            if (is_file($file)) {
                require_once $file;
            }
            return;
        }
    }
});

require_once $root . '/src/Domain/Exceptions/DomainException.php';
require_once $root . '/src/Domain/Exceptions/UnbalancedEntryException.php';
require_once $root . '/src/Domain/Exceptions/ClosedPeriodException.php';
require_once $root . '/src/Domain/Exceptions/CurrencyDisabledException.php';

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

return [
    'root' => $root,
    'config' => $config,
    'pdo' => $pdo,
];
