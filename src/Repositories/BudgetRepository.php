<?php
declare(strict_types=1);

namespace Repositories;

use PDO;
use Support\Uuid;

final class BudgetRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function upsert(array $data): array
    {
        $existing = $this->find($data['company_id'], $data['period_id'], $data['account_id']);
        if ($existing === null) {
            $id = Uuid::v4();
            $stmt = $this->pdo->prepare(
                'INSERT INTO budgets (
                    id, company_id, period_id, account_id, currency_code, budget_amount_orig,
                    budget_amount_ves, fx_rate_to_ves, notes, updated_by
                 ) VALUES (
                    :id, :company_id, :period_id, :account_id, :currency_code, :budget_amount_orig,
                    :budget_amount_ves, :fx_rate_to_ves, :notes, :updated_by
                 )'
            );
            $stmt->execute([
                ':id' => $id,
                ':company_id' => $data['company_id'],
                ':period_id' => $data['period_id'],
                ':account_id' => $data['account_id'],
                ':currency_code' => $data['currency_code'],
                ':budget_amount_orig' => $data['budget_amount_orig'],
                ':budget_amount_ves' => $data['budget_amount_ves'],
                ':fx_rate_to_ves' => $data['fx_rate_to_ves'],
                ':notes' => $data['notes'],
                ':updated_by' => $data['updated_by'],
            ]);
        } else {
            $stmt = $this->pdo->prepare(
                'UPDATE budgets
                 SET currency_code = :currency_code,
                     budget_amount_orig = :budget_amount_orig,
                     budget_amount_ves = :budget_amount_ves,
                     fx_rate_to_ves = :fx_rate_to_ves,
                     notes = :notes,
                     updated_by = :updated_by
                 WHERE id = :id AND company_id = :company_id'
            );
            $stmt->execute([
                ':currency_code' => $data['currency_code'],
                ':budget_amount_orig' => $data['budget_amount_orig'],
                ':budget_amount_ves' => $data['budget_amount_ves'],
                ':fx_rate_to_ves' => $data['fx_rate_to_ves'],
                ':notes' => $data['notes'],
                ':updated_by' => $data['updated_by'],
                ':id' => $existing['id'],
                ':company_id' => $data['company_id'],
            ]);
        }
        $saved = $this->find($data['company_id'], $data['period_id'], $data['account_id']);
        return $saved ?? [];
    }

    public function find(string $companyId, string $periodId, string $accountId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM budgets
             WHERE company_id = :company_id AND period_id = :period_id AND account_id = :account_id
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':period_id' => $periodId,
            ':account_id' => $accountId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function compare(string $companyId, string $periodId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, a.code AS account_code, a.name AS account_name, a.account_type,
                    COALESCE(apb.debit_total_ves, 0.0000) AS debit_total_ves,
                    COALESCE(apb.credit_total_ves, 0.0000) AS credit_total_ves
             FROM budgets b
             INNER JOIN accounts a ON a.id = b.account_id
             LEFT JOIN account_period_balances apb
               ON apb.company_id = b.company_id
              AND apb.period_id = b.period_id
              AND apb.account_id = b.account_id
             WHERE b.company_id = :company_id AND b.period_id = :period_id
             ORDER BY a.code ASC'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':period_id' => $periodId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
