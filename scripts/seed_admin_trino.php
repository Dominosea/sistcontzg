<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$app = require $root . '/src/bootstrap.php';

use Support\Uuid;

$pdo = $app['pdo'];
$config = $app['config'];

$email = 'viajacontrino@' . 'gmail.com';
$fullName = 'Trino Amezquita';
$password = 'trinoamez2027';
$hash = password_hash($password, PASSWORD_DEFAULT);

echo 'DB ' . $config['host'] . ':' . $config['port'] . '/' . $config['database'] . PHP_EOL;

$companies = $pdo->query('SELECT id, rif, legal_name, is_active FROM companies ORDER BY legal_name ASC')->fetchAll(PDO::FETCH_ASSOC);
if ($companies === []) {
    fwrite(STDERR, "No hay empresas en companies.\n");
}

$pdo->beginTransaction();
try {
    $find = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $find->execute([':email' => $email]);
    $user = $find->fetch(PDO::FETCH_ASSOC);

    if ($user === false) {
        $userId = Uuid::v4();
        $insert = $pdo->prepare(
            'INSERT INTO users (id, email, password_hash, full_name, totp_secret, totp_enabled, is_active)
             VALUES (:id, :email, :password_hash, :full_name, NULL, 0, 1)'
        );
        $insert->execute([
            ':id' => $userId,
            ':email' => $email,
            ':password_hash' => $hash,
            ':full_name' => $fullName,
        ]);
        echo "Usuario creado: {$userId}\n";
    } else {
        $userId = (string) $user['id'];
        $update = $pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 full_name = :full_name,
                 totp_secret = NULL,
                 totp_enabled = 0,
                 is_active = 1
             WHERE id = :id'
        );
        $update->execute([
            ':password_hash' => $hash,
            ':full_name' => $fullName,
            ':id' => $userId,
        ]);
        echo "Usuario actualizado: {$userId}\n";
    }

    $findMem = $pdo->prepare(
        'SELECT id FROM memberships WHERE user_id = :user_id AND company_id = :company_id LIMIT 1'
    );
    $insertMem = $pdo->prepare(
        'INSERT INTO memberships (id, user_id, company_id, role, is_active)
         VALUES (:id, :user_id, :company_id, \'CONTADOR\', 1)'
    );
    $updateMem = $pdo->prepare(
        'UPDATE memberships SET role = \'CONTADOR\', is_active = 1 WHERE id = :id'
    );

    $assigned = 0;
    foreach ($companies as $company) {
        $findMem->execute([
            ':user_id' => $userId,
            ':company_id' => $company['id'],
        ]);
        $memId = $findMem->fetchColumn();
        if ($memId === false) {
            $insertMem->execute([
                ':id' => Uuid::v4(),
                ':user_id' => $userId,
                ':company_id' => $company['id'],
            ]);
        } else {
            $updateMem->execute([':id' => $memId]);
        }
        $assigned++;
        echo 'Membresia CONTADOR ' . $company['rif'] . ' activa=' . $company['is_active'] . PHP_EOL;
    }

    $pdo->commit();
    echo "Empresas asignadas: {$assigned}\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
