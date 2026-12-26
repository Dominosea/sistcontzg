<?php
declare(strict_types=1);

namespace Repositories;

use PDO;
use Support\Uuid;

final class ClosingSnapshotRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByPeriod(string $companyId, string $periodId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM closing_snapshots
             WHERE company_id = :company_id AND period_id = :period_id
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':period_id' => $periodId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findByIdempotency(string $companyId, string $key): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM closing_snapshots
             WHERE company_id = :company_id AND idempotency_key = :idempotency_key
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':idempotency_key' => $key,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function insert(array $data): array
    {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO closing_snapshots (
                id, company_id, period_id, snapshot_json, idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :period_id, :snapshot_json, :idempotency_key, :created_by
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $data['company_id'],
            ':period_id' => $data['period_id'],
            ':snapshot_json' => $data['snapshot_json'],
            ':idempotency_key' => $data['idempotency_key'],
            ':created_by' => $data['created_by'],
        ]);
        return $this->findByPeriod($data['company_id'], $data['period_id']) ?? ['id' => $id] + $data;
    }

    public function insertExportRun(string $companyId, string $userId, string $format): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO company_export_runs (id, company_id, export_format, created_by)
             VALUES (:id, :company_id, :export_format, :created_by)'
        );
        $stmt->execute([
            ':id' => Uuid::v4(),
            ':company_id' => $companyId,
            ':export_format' => $format,
            ':created_by' => $userId,
        ]);
    }
}
