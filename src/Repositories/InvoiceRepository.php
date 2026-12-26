<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class InvoiceRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listByCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoices WHERE company_id = :company_id ORDER BY invoice_date DESC, created_at DESC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $companyId, string $invoiceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoices WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([
            ':id' => $invoiceId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findByIdempotencyKey(string $companyId, string $key): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoices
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

    public function getLines(string $companyId, string $invoiceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoice_lines
             WHERE company_id = :company_id AND invoice_id = :invoice_id
             ORDER BY line_no ASC'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':invoice_id' => $invoiceId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insert(array $invoice, array $lines): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoices (
                id, company_id, party_id, period_id, invoice_type, invoice_number, invoice_date,
                currency_code, fx_rate_to_ves, fx_rate_date, subtotal_orig, tax_orig, total_orig,
                subtotal_ves, tax_ves, total_ves, balance_orig, status, journal_entry_id,
                idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :party_id, :period_id, :invoice_type, :invoice_number, :invoice_date,
                :currency_code, :fx_rate_to_ves, :fx_rate_date, :subtotal_orig, :tax_orig, :total_orig,
                :subtotal_ves, :tax_ves, :total_ves, :balance_orig, :status, :journal_entry_id,
                :idempotency_key, :created_by
             )'
        );
        $stmt->execute($invoice);

        $lineStmt = $this->pdo->prepare(
            'INSERT INTO invoice_lines (
                id, company_id, invoice_id, line_no, description, quantity, unit_price_orig,
                line_subtotal_orig, tax_code, tax_rule_id, tax_rate, tax_orig, account_id
             ) VALUES (
                :id, :company_id, :invoice_id, :line_no, :description, :quantity, :unit_price_orig,
                :line_subtotal_orig, :tax_code, :tax_rule_id, :tax_rate, :tax_orig, :account_id
             )'
        );
        foreach ($lines as $index => $line) {
            $lineStmt->execute([
                ':id' => $line['id'] ?? Uuid::v4(),
                ':company_id' => $invoice[':company_id'],
                ':invoice_id' => $invoice[':id'],
                ':line_no' => $index + 1,
                ':description' => $line['description'],
                ':quantity' => $line['quantity'],
                ':unit_price_orig' => $line['unit_price_orig'],
                ':line_subtotal_orig' => $line['line_subtotal_orig'],
                ':tax_code' => $line['tax_code'],
                ':tax_rule_id' => $line['tax_rule_id'],
                ':tax_rate' => $line['tax_rate'],
                ':tax_orig' => $line['tax_orig'],
                ':account_id' => $line['account_id'],
            ]);
        }
    }

    public function updateBalance(string $companyId, string $invoiceId, string $balanceOrig, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE invoices
             SET balance_orig = :balance_orig, status = :status
             WHERE id = :id AND company_id = :company_id'
        );
        $stmt->execute([
            ':balance_orig' => $balanceOrig,
            ':status' => $status,
            ':id' => $invoiceId,
            ':company_id' => $companyId,
        ]);
    }

    public function require(string $companyId, string $invoiceId): array
    {
        $invoice = $this->find($companyId, $invoiceId);
        if ($invoice === null) {
            throw new DomainException('Factura no encontrada para la empresa.');
        }
        $invoice['lines'] = $this->getLines($companyId, $invoiceId);
        return $invoice;
    }
}
