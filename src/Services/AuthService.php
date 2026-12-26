<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Repositories\AuditLogRepository;
use Repositories\CompanyRepository;
use Repositories\UserRepository;

final class AuthService
{
    public function __construct(
        private UserRepository $users,
        private CompanyRepository $companies,
        private AuditLogRepository $audit
    ) {
    }

    public function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('CONTARIASESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public function login(string $email, string $password): array
    {
        $this->startSecureSession();
        $user = $this->users->findByEmail($email);
        if ($user === null || (int) $user['is_active'] !== 1 || !password_verify($password, (string) $user['password_hash'])) {
            throw new DomainException('Credenciales inválidas.');
        }

        if ((int) $user['totp_enabled'] === 1) {
            $_SESSION['totp_pending_user_id'] = $user['id'];
            unset($_SESSION['user_id']);
            return [
                'totp_required' => true,
                'csrf_token' => $_SESSION['csrf_token'],
            ];
        }

        $this->establishSession($user['id']);
        $this->audit->insert(null, $user['id'], 'AUTH_LOGIN', 'users', $user['id'], null, ['email' => $user['email']], $this->ip());
        return $this->me();
    }

    public function verifyTotp(string $code): array
    {
        $this->startSecureSession();
        $pendingId = $_SESSION['totp_pending_user_id'] ?? null;
        if (!is_string($pendingId) || $pendingId === '') {
            throw new DomainException('No hay verificación TOTP pendiente.');
        }
        $user = $this->users->findById($pendingId);
        if ($user === null || (int) $user['totp_enabled'] !== 1 || empty($user['totp_secret'])) {
            throw new DomainException('No hay verificación TOTP pendiente.');
        }
        if (!$this->totpValid((string) $user['totp_secret'], $code)) {
            throw new DomainException('Código TOTP inválido.');
        }
        unset($_SESSION['totp_pending_user_id']);
        $this->establishSession($user['id']);
        $this->audit->insert(null, $user['id'], 'AUTH_TOTP_OK', 'users', $user['id'], null, ['email' => $user['email']], $this->ip());
        return $this->me();
    }

    public function logout(): void
    {
        $this->startSecureSession();
        $userId = $_SESSION['user_id'] ?? null;
        if (is_string($userId) && $userId !== '') {
            $this->audit->insert(null, $userId, 'AUTH_LOGOUT', 'users', $userId, null, null, $this->ip());
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }

    public function requireUser(): array
    {
        $this->startSecureSession();
        $userId = $_SESSION['user_id'] ?? null;
        if (!is_string($userId) || $userId === '') {
            throw new DomainException('Sesión no autenticada.');
        }
        $user = $this->users->findById($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            throw new DomainException('Sesión no autenticada.');
        }
        return $user;
    }

    public function me(): array
    {
        $user = $this->requireUser();
        return [
            'user' => [
                'id' => $user['id'],
                'email' => $user['email'],
                'full_name' => $user['full_name'],
                'totp_enabled' => (int) $user['totp_enabled'],
            ],
            'companies' => $this->companies->listForUser($user['id']),
            'csrf_token' => $_SESSION['csrf_token'],
            'totp_required' => false,
        ];
    }

    public function csrfToken(): string
    {
        $this->startSecureSession();
        return (string) $_SESSION['csrf_token'];
    }

    public function assertCsrf(?string $token): void
    {
        $this->startSecureSession();
        $expected = (string) ($_SESSION['csrf_token'] ?? '');
        if ($expected === '' || $token === null || !hash_equals($expected, $token)) {
            throw new DomainException('Token CSRF inválido.');
        }
    }

    private function establishSession(string $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    private function totpValid(string $secret, string $code): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }
        $timeSlice = (int) floor(time() / 30);
        for ($i = -1; $i <= 1; $i++) {
            if (hash_equals($this->totpCode($secret, $timeSlice + $i), $normalized)) {
                return true;
            }
        }
        return false;
    }

    private function totpCode(string $secret, int $timeSlice): string
    {
        $key = $this->base32Decode($secret);
        $binaryTime = pack('N*', 0, $timeSlice);
        $hash = hash_hmac('sha1', $binaryTime, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $truncated = (
            ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff)
        ) % 1000000;
        return str_pad((string) $truncated, 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bitsLeft = 0;
        $result = '';
        foreach (str_split($secret) as $char) {
            $buffer = ($buffer << 5) | strpos($alphabet, $char);
            $bitsLeft += 5;
            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $result .= chr(($buffer >> $bitsLeft) & 0xff);
            }
        }
        return $result;
    }

    private function ip(): ?string
    {
        return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null;
    }
}
