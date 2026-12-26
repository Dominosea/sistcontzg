<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class PaymentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function find(string $companyId, string $paymentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM payments WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([
            ':id' => $paymentId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findByIdempotencyKey(string $companyId, string $key): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM payments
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

    public function getAllocations(string $companyId, string $paymentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM payment_allocations
             WHERE company_id = :company_id AND payment_id = :payment_id'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':payment_id' => $paymentId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insert(array $payment, array $allocations): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO payments (
                id, company_id, party_id, period_id, payment_type, payment_date, currency_code,
                amount_orig, fx_rate_to_ves, fx_rate_date, amount_ves, cash_account_id,
                journal_entry_id, idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :party_id, :period_id, :payment_type, :payment_date, :currency_code,
                :amount_orig, :fx_rate_to_ves, :fx_rate_date, :amount_ves, :cash_account_id,
                :journal_entry_id, :idempotency_key, :created_by
             )'
        );
        $stmt->execute($payment);

        $allocStmt = $this->pdo->prepare(
            'INSERT INTO payment_allocations (
                id, company_id, payment_id, invoice_id, allocation_type,
                amount_orig, amount_ves, withholding_rule_id, tax_rule_id
             ) VALUES (
                :id, :company_id, :payment_id, :invoice_id, :allocation_type,
                :amount_orig, :amount_ves, :withholding_rule_id, :tax_rule_id
             )'
        );
        foreach ($allocations as $allocation) {
            $allocStmt->execute([
                ':id' => $allocation['id'] ?? Uuid::v4(),
                ':company_id' => $payment[':company_id'],
                ':payment_id' => $payment[':id'],
                ':invoice_id' => $allocation['invoice_id'],
                ':allocation_type' => $allocation['allocation_type'],
                ':amount_orig' => $allocation['amount_orig'],
                ':amount_ves' => $allocation['amount_ves'],
                ':withholding_rule_id' => $allocation['withholding_rule_id'],
                ':tax_rule_id' => $allocation['tax_rule_id'],
            ]);
        }
    }

    public function require(string $companyId, string $paymentId): array
    {
        $payment = $this->find($companyId, $paymentId);
        if ($payment === null) {
            throw new DomainException('Pago no encontrado para la empresa.');
        }
        $payment['allocations'] = $this->getAllocations($companyId, $paymentId);
        return $payment;
    }
}
