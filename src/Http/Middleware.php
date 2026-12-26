<?php
declare(strict_types=1);

namespace Http;

use Domain\Exceptions\DomainException;
use Services\AccessService;
use Services\AuthService;

final class Middleware
{
    public function __construct(
        private AuthService $auth,
        private AccessService $access
    ) {
    }

    public function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new DomainException('JSON inválido.');
        }
        return $decoded;
    }

    public function requireAuth(): array
    {
        return $this->auth->requireUser();
    }

    public function requireCsrf(): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
        $this->auth->assertCsrf(is_string($token) ? $token : null);
    }

    public function requireIdempotencyKey(): string
    {
        $key = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
        if (!is_string($key) || trim($key) === '') {
            throw new DomainException('Idempotency-Key es obligatorio en escrituras.');
        }
        $key = trim($key);
        if (strlen($key) > 80) {
            throw new DomainException('Idempotency-Key excede 80 caracteres.');
        }
        return $key;
    }

    public function companyIdFrom(array $body): string
    {
        $companyId = $body['company_id'] ?? ($_GET['company_id'] ?? '');
        if (!is_string($companyId) || $companyId === '') {
            throw new DomainException('company_id es obligatorio.');
        }
        return $companyId;
    }

    public function requireCompanyAccess(string $userId, string $companyId, array $roles): array
    {
        return $this->access->requireRoles($userId, $companyId, $roles);
    }

    public function protect(array $options = []): array
    {
        $write = (bool) ($options['write'] ?? false);
        $requireCompany = (bool) ($options['company'] ?? false);
        $roles = $options['roles'] ?? AccessService::READ_ROLES;
        $requireAuth = (bool) ($options['auth'] ?? true);

        $this->auth->startSecureSession();
        $body = $this->readJsonBody();
        $user = null;
        if ($requireAuth) {
            $user = $this->requireAuth();
        }
        if ($write) {
            $this->requireCsrf();
            $idempotencyKey = $this->requireIdempotencyKey();
        } else {
            $idempotencyKey = null;
        }

        $companyId = null;
        $membership = null;
        if ($requireCompany) {
            if ($user === null) {
                throw new DomainException('Sesión no autenticada.');
            }
            $companyId = $this->companyIdFrom($body);
            $membership = $this->requireCompanyAccess($user['id'], $companyId, $roles);
        }

        return [
            'user' => $user,
            'body' => $body,
            'company_id' => $companyId,
            'membership' => $membership,
            'idempotency_key' => $idempotencyKey,
        ];
    }
}
