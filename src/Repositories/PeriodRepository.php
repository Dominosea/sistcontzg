<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class PeriodRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByYearMonth(string $companyId, int $year, int $month): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM fiscal_periods
             WHERE company_id = :company_id
               AND fiscal_year = :fiscal_year
               AND fiscal_month = :fiscal_month
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':fiscal_year' => $year,
            ':fiscal_month' => $month,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findById(string $companyId, string $periodId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM fiscal_periods
             WHERE id = :id AND company_id = :company_id
             LIMIT 1'
        );
        $stmt->execute([
            ':id' => $periodId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function create(string $companyId, int $year, int $month): array
    {
        if ($month < 1 || $month > 12) {
            throw new DomainException('El mes fiscal debe estar entre 1 y 12.');
        }
        if ($this->findByYearMonth($companyId, $year, $month) !== null) {
            throw new DomainException('Ya existe el período fiscal para ese mes y año.');
        }
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO fiscal_periods (id, company_id, fiscal_year, fiscal_month, status)
             VALUES (:id, :company_id, :fiscal_year, :fiscal_month, \'ABIERTO\')'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $companyId,
            ':fiscal_year' => $year,
            ':fiscal_month' => $month,
        ]);
        $created = $this->findById($companyId, $id);
        if ($created === null) {
            throw new DomainException('No se pudo crear el período fiscal.');
        }
        return $created;
    }

    public function listByCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM fiscal_periods
             WHERE company_id = :company_id
             ORDER BY fiscal_year DESC, fiscal_month DESC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
