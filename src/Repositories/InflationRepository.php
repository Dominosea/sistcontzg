<?php
declare(strict_types=1);

namespace Repositories;

use PDO;
use Support\Uuid;

final class InflationRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findIndexByDate(string $indexDate): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inflation_indices WHERE index_date = :index_date LIMIT 1');
        $stmt->execute([':index_date' => $indexDate]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function listIndices(): array
    {
        return $this->pdo->query(
            'SELECT * FROM inflation_indices ORDER BY index_date ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function upsertIndex(array $data): array
    {
        $existing = $this->findIndexByDate($data['index_date']);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE inflation_indices
                 SET inpc_value = :inpc_value, source_ref = :source_ref, notes = :notes, created_by = :created_by
                 WHERE id = :id'
            );
            $stmt->execute([
                ':inpc_value' => $data['inpc_value'],
                ':source_ref' => $data['source_ref'],
                ':notes' => $data['notes'],
                ':created_by' => $data['created_by'],
                ':id' => $existing['id'],
            ]);
            return $this->findIndexByDate($data['index_date']) ?? $existing;
        }

        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO inflation_indices (id, index_date, inpc_value, source_ref, notes, created_by)
             VALUES (:id, :index_date, :inpc_value, :source_ref, :notes, :created_by)'
        );
        $stmt->execute([
            ':id' => $id,
            ':index_date' => $data['index_date'],
            ':inpc_value' => $data['inpc_value'],
            ':source_ref' => $data['source_ref'],
            ':notes' => $data['notes'],
            ':created_by' => $data['created_by'],
        ]);
        return $this->findIndexByDate($data['index_date']) ?? ['id' => $id] + $data;
    }

    public function findRunByIdempotency(string $companyId, string $key): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM inflation_adjustment_runs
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

    public function findRunByPeriod(string $companyId, string $periodId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM inflation_adjustment_runs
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

    public function insertRun(array $run, array $lines): array
    {
        $id = $run['id'] ?? Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO inflation_adjustment_runs (
                id, company_id, period_id, origin_index_date, closing_index_date,
                origin_inpc, closing_inpc, factor, status, block_reason,
                journal_entry_id, idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :period_id, :origin_index_date, :closing_index_date,
                :origin_inpc, :closing_inpc, :factor, :status, :block_reason,
                :journal_entry_id, :idempotency_key, :created_by
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $run['company_id'],
            ':period_id' => $run['period_id'],
            ':origin_index_date' => $run['origin_index_date'],
            ':closing_index_date' => $run['closing_index_date'],
            ':origin_inpc' => $run['origin_inpc'],
            ':closing_inpc' => $run['closing_inpc'],
            ':factor' => $run['factor'],
            ':status' => $run['status'],
            ':block_reason' => $run['block_reason'],
            ':journal_entry_id' => $run['journal_entry_id'],
            ':idempotency_key' => $run['idempotency_key'],
            ':created_by' => $run['created_by'],
        ]);

        $lineStmt = $this->pdo->prepare(
            'INSERT INTO inflation_adjustment_lines (
                id, company_id, run_id, account_id, is_monetary,
                historical_ves, restated_ves, difference_ves
             ) VALUES (
                :id, :company_id, :run_id, :account_id, :is_monetary,
                :historical_ves, :restated_ves, :difference_ves
             )'
        );
        foreach ($lines as $line) {
            $lineStmt->execute([
                ':id' => Uuid::v4(),
                ':company_id' => $run['company_id'],
                ':run_id' => $id,
                ':account_id' => $line['account_id'],
                ':is_monetary' => $line['is_monetary'],
                ':historical_ves' => $line['historical_ves'],
                ':restated_ves' => $line['restated_ves'],
                ':difference_ves' => $line['difference_ves'],
            ]);
        }

        return $this->findRunByPeriod($run['company_id'], $run['period_id']) ?? ['id' => $id] + $run;
    }

    public function listLines(string $companyId, string $runId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.*, a.code AS account_code, a.name AS account_name
             FROM inflation_adjustment_lines l
             INNER JOIN accounts a ON a.id = l.account_id AND a.company_id = l.company_id
             WHERE l.company_id = :company_id AND l.run_id = :run_id
             ORDER BY a.code ASC'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':run_id' => $runId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
