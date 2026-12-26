<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use Domain\Money;
use PDO;

final class JournalRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function assertMembership(string $companyId, string $userId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM memberships
             WHERE company_id = :company_id AND user_id = :user_id AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':user_id' => $userId,
        ]);
        if ($stmt->fetch(PDO::FETCH_ASSOC) === false) {
            throw new DomainException('Acceso denegado: el usuario no pertenece a la empresa.');
        }
    }

    public function getPeriod(string $companyId, string $periodId, bool $forUpdate = false): array
    {
        $sql = 'SELECT * FROM fiscal_periods
                WHERE id = :id AND company_id = :company_id
                LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':id' => $periodId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('Período no encontrado para la empresa.');
        }
        return $row;
    }

    public function getAccount(string $companyId, string $accountId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM accounts
             WHERE id = :id AND company_id = :company_id
             LIMIT 1'
        );
        $stmt->execute([
            ':id' => $accountId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('Cuenta no encontrada para la empresa.');
        }
        return $row;
    }

    public function getEntry(string $companyId, string $entryId, bool $forUpdate = false): array
    {
        $sql = 'SELECT * FROM journal_entries
                WHERE id = :id AND company_id = :company_id
                LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':id' => $entryId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('Asiento no encontrado para la empresa.');
        }
        return $row;
    }

    public function listEntries(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM journal_entries
             WHERE company_id = :company_id
             ORDER BY entry_date DESC, created_at DESC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByIdempotencyKey(string $companyId, string $idempotencyKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM journal_entries
             WHERE company_id = :company_id AND idempotency_key = :idempotency_key
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':idempotency_key' => $idempotencyKey,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function getLines(string $companyId, string $entryId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM journal_lines
             WHERE company_id = :company_id AND entry_id = :entry_id
             ORDER BY line_no ASC'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':entry_id' => $entryId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertEntry(array $entry): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO journal_entries (
                id, company_id, period_id, entry_number, entry_date, entry_type,
                description, status, reversed_entry_id, idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :period_id, NULL, :entry_date, :entry_type,
                :description, :status, :reversed_entry_id, :idempotency_key, :created_by
             )'
        );
        $stmt->execute([
            ':id' => $entry['id'],
            ':company_id' => $entry['company_id'],
            ':period_id' => $entry['period_id'],
            ':entry_date' => $entry['entry_date'],
            ':entry_type' => $entry['entry_type'],
            ':description' => $entry['description'],
            ':status' => $entry['status'],
            ':reversed_entry_id' => $entry['reversed_entry_id'],
            ':idempotency_key' => $entry['idempotency_key'],
            ':created_by' => $entry['created_by'],
        ]);
    }

    public function insertLine(array $line): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO journal_lines (
                id, company_id, entry_id, line_no, account_id, description,
                currency_code, amount_orig, fx_rate_to_ves, fx_rate_date, debit_ves, credit_ves
             ) VALUES (
                :id, :company_id, :entry_id, :line_no, :account_id, :description,
                :currency_code, :amount_orig, :fx_rate_to_ves, :fx_rate_date, :debit_ves, :credit_ves
             )'
        );
        $stmt->execute([
            ':id' => $line['id'],
            ':company_id' => $line['company_id'],
            ':entry_id' => $line['entry_id'],
            ':line_no' => $line['line_no'],
            ':account_id' => $line['account_id'],
            ':description' => $line['description'],
            ':currency_code' => $line['currency_code'],
            ':amount_orig' => $line['amount_orig'],
            ':fx_rate_to_ves' => $line['fx_rate_to_ves'],
            ':fx_rate_date' => $line['fx_rate_date'],
            ':debit_ves' => $line['debit_ves'],
            ':credit_ves' => $line['credit_ves'],
        ]);
    }

    public function nextEntryNumber(string $companyId, int $fiscalYear): int
    {
        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO journal_sequences (company_id, fiscal_year, last_number)
             VALUES (:company_id, :fiscal_year, 0)'
        );
        $insert->execute([
            ':company_id' => $companyId,
            ':fiscal_year' => $fiscalYear,
        ]);

        $lock = $this->pdo->prepare(
            'SELECT last_number FROM journal_sequences
             WHERE company_id = :company_id AND fiscal_year = :fiscal_year
             FOR UPDATE'
        );
        $lock->execute([
            ':company_id' => $companyId,
            ':fiscal_year' => $fiscalYear,
        ]);
        $row = $lock->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('No se pudo bloquear la secuencia de asientos.');
        }

        $next = ((int) $row['last_number']) + 1;
        $update = $this->pdo->prepare(
            'UPDATE journal_sequences
             SET last_number = :last_number
             WHERE company_id = :company_id AND fiscal_year = :fiscal_year'
        );
        $update->execute([
            ':last_number' => $next,
            ':company_id' => $companyId,
            ':fiscal_year' => $fiscalYear,
        ]);

        return $next;
    }

    public function markPublished(
        string $companyId,
        string $entryId,
        int $entryNumber,
        string $publishedBy
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE journal_entries
             SET status = \'PUBLISHED\',
                 entry_number = :entry_number,
                 published_by = :published_by,
                 published_at = NOW()
             WHERE id = :id
               AND company_id = :company_id
               AND status = \'DRAFT\''
        );
        $stmt->execute([
            ':entry_number' => $entryNumber,
            ':published_by' => $publishedBy,
            ':id' => $entryId,
            ':company_id' => $companyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('El asiento no está en borrador o no pertenece a la empresa.');
        }
    }

    public function markReversed(string $companyId, string $entryId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE journal_entries
             SET status = \'REVERSED\'
             WHERE id = :id
               AND company_id = :company_id
               AND status = \'PUBLISHED\''
        );
        $stmt->execute([
            ':id' => $entryId,
            ':company_id' => $companyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Solo un asiento publicado de la empresa puede marcarse como revertido.');
        }
    }

    public function applyBalances(string $companyId, string $periodId, array $lines): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO account_period_balances (
                company_id, period_id, account_id, debit_total_ves, credit_total_ves
             ) VALUES (
                :company_id, :period_id, :account_id, :debit_total_ves, :credit_total_ves
             )
             ON DUPLICATE KEY UPDATE
                debit_total_ves = debit_total_ves + VALUES(debit_total_ves),
                credit_total_ves = credit_total_ves + VALUES(credit_total_ves)'
        );

        foreach ($lines as $line) {
            $stmt->execute([
                ':company_id' => $companyId,
                ':period_id' => $periodId,
                ':account_id' => $line['account_id'],
                ':debit_total_ves' => Money::amount((string) $line['debit_ves']),
                ':credit_total_ves' => Money::amount((string) $line['credit_ves']),
            ]);
        }
    }

    public function getBalances(string $companyId, string $periodId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM account_period_balances
             WHERE company_id = :company_id AND period_id = :period_id'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':period_id' => $periodId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function closePeriod(string $companyId, string $periodId, string $userId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE fiscal_periods
             SET status = \'CERRADO\', closed_at = NOW(), closed_by = :user_id
             WHERE id = :id AND company_id = :company_id AND status = \'ABIERTO\''
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':id' => $periodId,
            ':company_id' => $companyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo cerrar el período de la empresa.');
        }
    }

    public function reopenPeriod(string $companyId, string $periodId, string $userId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE fiscal_periods
             SET status = \'ABIERTO\', reopened_at = NOW(), reopened_by = :user_id
             WHERE id = :id AND company_id = :company_id AND status = \'CERRADO\''
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':id' => $periodId,
            ':company_id' => $companyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo reabrir el período de la empresa.');
        }
    }

    public function insertAudit(
        ?string $companyId,
        ?string $userId,
        string $action,
        string $entityType,
        string $entityId,
        ?array $before,
        ?array $after
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs (
                company_id, user_id, action, entity_type, entity_id, before_json, after_json
             ) VALUES (
                :company_id, :user_id, :action, :entity_type, :entity_id, :before_json, :after_json
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':user_id' => $userId,
            ':action' => $action,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':before_json' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            ':after_json' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
