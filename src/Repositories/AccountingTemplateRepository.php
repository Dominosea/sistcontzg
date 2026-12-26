<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class AccountingTemplateRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listByCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM accounting_templates WHERE company_id = :company_id'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findRole(string $companyId, string $documentType, string $roleCode): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM accounting_templates
             WHERE company_id = :company_id
               AND document_type = :document_type
               AND role_code = :role_code
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':document_type' => $documentType,
            ':role_code' => $roleCode,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findAccountByCode(string $companyId, string $code): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM accounts
             WHERE company_id = :company_id AND code = :code AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':code' => $code,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('No existe la cuenta ' . $code . ' para la plantilla contable.');
        }
        return $row;
    }

    public function ensureDefaults(string $companyId): void
    {
        if ($this->listByCompany($companyId) !== []) {
            return;
        }

        // REVISAR_CONTADOR: plantillas iniciales alineadas al plan VEN-NIF copiado; validar cuentas y lados.
        $rows = [
            ['VENTA', 'AR', '1.1.02.001', 'DEBIT'],
            ['VENTA', 'SALES', '4.1.01', 'CREDIT'],
            ['VENTA', 'IVA_DEBIT', '2.1.02.001', 'CREDIT'],
            ['COMPRA', 'AP', '2.1.01.001', 'CREDIT'],
            ['COMPRA', 'PURCHASE', '1.1.03.001', 'DEBIT'],
            ['COMPRA', 'IVA_CREDIT', '1.1.04.001', 'DEBIT'],
            ['COBRO', 'CASH', '1.1.01.001', 'DEBIT'],
            ['COBRO', 'AR', '1.1.02.001', 'CREDIT'],
            ['COBRO', 'WH_RECEIVABLE', '1.1.04.002', 'DEBIT'],
            ['COBRO', 'IGTF', '2.1.02.003', 'CREDIT'],
            ['COBRO', 'FX_GAIN', '4.2.01', 'CREDIT'],
            ['COBRO', 'FX_LOSS', '6.2.01', 'DEBIT'],
            ['PAGO', 'CASH', '1.1.01.001', 'CREDIT'],
            ['PAGO', 'AP', '2.1.01.001', 'DEBIT'],
            ['PAGO', 'WH_PAYABLE', '2.1.02.002', 'CREDIT'],
            ['PAGO', 'IGTF', '2.1.02.003', 'CREDIT'],
            ['PAGO', 'FX_GAIN', '4.2.01', 'CREDIT'],
            ['PAGO', 'FX_LOSS', '6.2.01', 'DEBIT'],
        ];

        $stmt = $this->pdo->prepare(
            'INSERT INTO accounting_templates (
                id, company_id, document_type, role_code, account_code, side, notes
             ) VALUES (
                :id, :company_id, :document_type, :role_code, :account_code, :side, :notes
             )'
        );
        foreach ($rows as $row) {
            $this->findAccountByCode($companyId, $row[2]);
            $stmt->execute([
                ':id' => Uuid::v4(),
                ':company_id' => $companyId,
                ':document_type' => $row[0],
                ':role_code' => $row[1],
                ':account_code' => $row[2],
                ':side' => $row[3],
                ':notes' => 'REVISAR_CONTADOR: plantilla inicial Fase 2',
            ]);
        }
    }

    public function resolveAccount(string $companyId, string $documentType, string $roleCode): array
    {
        $this->ensureDefaults($companyId);
        $template = $this->findRole($companyId, $documentType, $roleCode);
        if ($template === null) {
            throw new DomainException('Plantilla contable incompleta: ' . $documentType . '/' . $roleCode . '.');
        }
        $account = $this->findAccountByCode($companyId, (string) $template['account_code']);
        $account['template_side'] = $template['side'];
        return $account;
    }
}
