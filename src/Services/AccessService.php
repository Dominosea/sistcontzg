<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Repositories\CompanyRepository;

final class AccessService
{
    public const ROLE_CONTADOR = 'CONTADOR';
    public const ROLE_ADMIN = 'ADMIN';
    public const ROLE_OPERADOR = 'OPERADOR';
    public const ROLE_AUDITOR = 'AUDITOR';

    public const READ_ROLES = [
        self::ROLE_CONTADOR,
        self::ROLE_ADMIN,
        self::ROLE_OPERADOR,
        self::ROLE_AUDITOR,
    ];

    public const JOURNAL_WRITE_ROLES = [
        self::ROLE_CONTADOR,
        self::ROLE_ADMIN,
        self::ROLE_OPERADOR,
    ];

    public const ADMIN_WRITE_ROLES = [
        self::ROLE_CONTADOR,
        self::ROLE_ADMIN,
    ];

    public function __construct(private CompanyRepository $companies)
    {
    }

    public function requireActiveMembership(string $userId, string $companyId): array
    {
        $membership = $this->companies->findMembership($userId, $companyId);
        if ($membership === null || (int) $membership['is_active'] !== 1) {
            throw new DomainException('Acceso denegado: membresía inactiva o inexistente para la empresa.');
        }
        $company = $this->companies->findById($companyId);
        if ($company === null || (int) $company['is_active'] !== 1) {
            throw new DomainException('Acceso denegado: empresa inactiva o inexistente.');
        }
        return $membership;
    }

    public function requireRoles(string $userId, string $companyId, array $roles): array
    {
        $membership = $this->requireActiveMembership($userId, $companyId);
        if (!in_array($membership['role'], $roles, true)) {
            throw new DomainException('Acceso denegado: el rol no autoriza esta operación.');
        }
        return $membership;
    }
}
