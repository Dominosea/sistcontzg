<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class BankRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createAccount(array $data): array
    {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO bank_accounts (
                id, company_id, gl_account_id, bank_name, account_number, currency_code, is_active
             ) VALUES (
                :id, :company_id, :gl_account_id, :bank_name, :account_number, :currency_code, 1
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $data['company_id'],
            ':gl_account_id' => $data['gl_account_id'],
            ':bank_name' => $data['bank_name'],
            ':account_number' => $data['account_number'],
            ':currency_code' => $data['currency_code'],
        ]);
        return $this->requireAccount($data['company_id'], $id);
    }

    public function listAccounts(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM bank_accounts WHERE company_id = :company_id ORDER BY bank_name, account_number'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findAccount(string $companyId, string $bankAccountId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM bank_accounts WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([':id' => $bankAccountId, ':company_id' => $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function requireAccount(string $companyId, string $bankAccountId): array
    {
        $row = $this->findAccount($companyId, $bankAccountId);
        if ($row === null) {
            throw new DomainException('Cuenta bancaria no encontrada para la empresa.');
        }
        return $row;
    }

    public function findImportByIdempotency(string $companyId, string $key): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM bank_statement_imports
             WHERE company_id = :company_id AND idempotency_key = :idempotency_key
             LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId, ':idempotency_key' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function insertImport(array $data): string
    {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO bank_statement_imports (
                id, company_id, bank_account_id, source_format, source_name, content_hash,
                imported_count, skipped_count, idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :bank_account_id, :source_format, :source_name, :content_hash,
                :imported_count, :skipped_count, :idempotency_key, :created_by
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $data['company_id'],
            ':bank_account_id' => $data['bank_account_id'],
            ':source_format' => $data['source_format'],
            ':source_name' => $data['source_name'],
            ':content_hash' => $data['content_hash'],
            ':imported_count' => $data['imported_count'],
            ':skipped_count' => $data['skipped_count'],
            ':idempotency_key' => $data['idempotency_key'],
            ':created_by' => $data['created_by'],
        ]);
        return $id;
    }

    public function updateImportCounts(string $companyId, string $importId, int $imported, int $skipped): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE bank_statement_imports
             SET imported_count = :imported_count, skipped_count = :skipped_count
             WHERE id = :id AND company_id = :company_id'
        );
        $stmt->execute([
            ':imported_count' => $imported,
            ':skipped_count' => $skipped,
            ':id' => $importId,
            ':company_id' => $companyId,
        ]);
    }

    public function findImport(string $companyId, string $importId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM bank_statement_imports WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([':id' => $importId, ':company_id' => $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findLineByHash(string $companyId, string $bankAccountId, string $hash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM bank_statement_lines
             WHERE company_id = :company_id AND bank_account_id = :bank_account_id AND line_hash = :line_hash
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':bank_account_id' => $bankAccountId,
            ':line_hash' => $hash,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function insertLine(array $data): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO bank_statement_lines (
                id, company_id, bank_account_id, import_id, statement_date, description, reference,
                amount_orig, currency_code, line_hash, match_status
             ) VALUES (
                :id, :company_id, :bank_account_id, :import_id, :statement_date, :description, :reference,
                :amount_orig, :currency_code, :line_hash, \'UNMATCHED\'
             )'
        );
        $stmt->execute($data);
    }

    public function listLines(string $companyId, string $bankAccountId, ?string $status = null): array
    {
        $sql = 'SELECT * FROM bank_statement_lines
                WHERE company_id = :company_id AND bank_account_id = :bank_account_id';
        $params = [
            ':company_id' => $companyId,
            ':bank_account_id' => $bankAccountId,
        ];
        if ($status !== null) {
            $sql .= ' AND match_status = :match_status';
            $params[':match_status'] = $status;
        }
        $sql .= ' ORDER BY statement_date ASC, created_at ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findLine(string $companyId, string $lineId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM bank_statement_lines WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([':id' => $lineId, ':company_id' => $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findJournalLine(string $companyId, string $journalLineId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT jl.*, je.status AS entry_status, je.entry_date
             FROM journal_lines jl
             INNER JOIN journal_entries je ON je.id = jl.entry_id
             WHERE jl.id = :id AND jl.company_id = :company_id
             LIMIT 1'
        );
        $stmt->execute([':id' => $journalLineId, ':company_id' => $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function unmatchedJournalCandidates(
        string $companyId,
        string $glAccountId,
        string $currency,
        string $amountAbs,
        string $side
    ): array {
        $sideSql = $side === 'DEBIT' ? 'jl.debit_ves > 0' : 'jl.credit_ves > 0';
        $stmt = $this->pdo->prepare(
            "SELECT jl.*, je.entry_date, je.entry_number, je.description AS entry_description
             FROM journal_lines jl
             INNER JOIN journal_entries je ON je.id = jl.entry_id
             WHERE jl.company_id = :company_id
               AND jl.account_id = :account_id
               AND jl.currency_code = :currency_code
               AND jl.amount_orig = :amount_orig
               AND je.status = 'PUBLISHED'
               AND {$sideSql}
               AND jl.id NOT IN (
                    SELECT matched_journal_line_id FROM bank_statement_lines
                    WHERE company_id = :company_id_match
                      AND matched_journal_line_id IS NOT NULL
               )
             ORDER BY je.entry_date ASC, jl.line_no ASC"
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':account_id' => $glAccountId,
            ':currency_code' => $currency,
            ':amount_orig' => $amountAbs,
            ':company_id_match' => $companyId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function matchLine(string $companyId, string $lineId, string $journalLineId, string $userId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE bank_statement_lines
             SET match_status = \'MATCHED\',
                 matched_journal_line_id = :journal_line_id,
                 matched_at = NOW(),
                 matched_by = :user_id
             WHERE id = :id AND company_id = :company_id AND match_status = \'UNMATCHED\''
        );
        $stmt->execute([
            ':journal_line_id' => $journalLineId,
            ':user_id' => $userId,
            ':id' => $lineId,
            ':company_id' => $companyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo conciliar la línea del extracto.');
        }
    }
}
