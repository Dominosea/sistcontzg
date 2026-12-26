<?php
declare(strict_types=1);

namespace Repositories;

use PDO;
use Support\Uuid;

final class CompanyRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listForUser(string $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, m.role, m.is_active AS membership_active
             FROM memberships m
             INNER JOIN companies c ON c.id = m.company_id
             WHERE m.user_id = :user_id
               AND m.is_active = 1
               AND c.is_active = 1
             ORDER BY c.legal_name ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(string $companyId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM companies WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findMembership(string $userId, string $companyId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM memberships
             WHERE user_id = :user_id AND company_id = :company_id
             LIMIT 1'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function create(array $company, string $adminUserId): string
    {
        $id = $company['id'] ?? Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO companies (
                id, rif, legal_name, tax_regime, reporting_currency, functional_currency,
                inflation_adjustment_enabled, is_active
             ) VALUES (
                :id, :rif, :legal_name, :tax_regime, :reporting_currency, :functional_currency,
                :inflation_adjustment_enabled, 1
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':rif' => $company['rif'],
            ':legal_name' => $company['legal_name'],
            ':tax_regime' => $company['tax_regime'] ?? 'ORDINARIO',
            ':reporting_currency' => $company['reporting_currency'] ?? 'VES',
            ':functional_currency' => $company['functional_currency'] ?? 'VES',
            ':inflation_adjustment_enabled' => (int) ($company['inflation_adjustment_enabled'] ?? 0),
        ]);

        $mem = $this->pdo->prepare(
            'INSERT INTO memberships (id, user_id, company_id, role, is_active)
             VALUES (:id, :user_id, :company_id, \'ADMIN\', 1)'
        );
        $mem->execute([
            ':id' => Uuid::v4(),
            ':user_id' => $adminUserId,
            ':company_id' => $id,
        ]);

        return $id;
    }
}
