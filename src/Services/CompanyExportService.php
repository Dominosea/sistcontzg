<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use PDO;
use Repositories\ClosingSnapshotRepository;
use Repositories\CompanyRepository;

final class CompanyExportService
{
    public function __construct(
        private PDO $pdo,
        private CompanyRepository $companies,
        private ClosingSnapshotRepository $snapshots
    ) {
    }

    public function export(string $companyId, string $userId, string $format): array
    {
        $company = $this->companies->findById($companyId);
        if ($company === null) {
            throw new DomainException('Empresa no encontrada.');
        }
        $format = strtoupper($format === '' ? 'JSON' : $format);
        if (!in_array($format, ['JSON', 'CSV', 'XLSX', 'EXCEL'], true)) {
            throw new DomainException('format debe ser JSON, CSV o XLSX.');
        }
        if ($format === 'EXCEL') {
            $format = 'XLSX';
        }

        $payload = [
            'company' => $company,
            'company_currencies' => $this->fetchAll('SELECT * FROM company_currencies WHERE company_id = :company_id', $companyId),
            'memberships' => $this->fetchAll(
                'SELECT m.id, m.user_id, m.company_id, m.role, m.is_active, m.created_at, u.email, u.full_name
                 FROM memberships m
                 INNER JOIN users u ON u.id = m.user_id
                 WHERE m.company_id = :company_id',
                $companyId
            ),
            'accounts' => $this->fetchAll('SELECT * FROM accounts WHERE company_id = :company_id ORDER BY code ASC', $companyId),
            'fiscal_periods' => $this->fetchAll('SELECT * FROM fiscal_periods WHERE company_id = :company_id', $companyId),
            'exchange_rates' => $this->fetchAll(
                'SELECT * FROM exchange_rates WHERE company_id = :company_id OR company_id IS NULL',
                $companyId
            ),
            'journal_entries' => $this->fetchAll('SELECT * FROM journal_entries WHERE company_id = :company_id', $companyId),
            'journal_lines' => $this->fetchAll('SELECT * FROM v_export_journal_lines WHERE company_id = :company_id', $companyId),
            'parties' => $this->fetchAll('SELECT * FROM parties WHERE company_id = :company_id', $companyId),
            'invoices' => $this->fetchAll('SELECT * FROM invoices WHERE company_id = :company_id', $companyId),
            'invoice_lines' => $this->fetchAll('SELECT * FROM invoice_lines WHERE company_id = :company_id', $companyId),
            'payments' => $this->fetchAll('SELECT * FROM payments WHERE company_id = :company_id', $companyId),
            'payment_allocations' => $this->fetchAll('SELECT * FROM payment_allocations WHERE company_id = :company_id', $companyId),
            'tax_rules' => $this->fetchAll('SELECT * FROM tax_rules WHERE company_id = :company_id', $companyId),
            'withholding_rules' => $this->fetchAll('SELECT * FROM withholding_rules WHERE company_id = :company_id', $companyId),
            'accounting_templates' => $this->fetchAll('SELECT * FROM accounting_templates WHERE company_id = :company_id', $companyId),
            'bank_accounts' => $this->fetchAll('SELECT * FROM bank_accounts WHERE company_id = :company_id', $companyId),
            'bank_statement_imports' => $this->fetchAll('SELECT * FROM bank_statement_imports WHERE company_id = :company_id', $companyId),
            'bank_statement_lines' => $this->fetchAll('SELECT * FROM bank_statement_lines WHERE company_id = :company_id', $companyId),
            'fixed_assets' => $this->fetchAll('SELECT * FROM fixed_assets WHERE company_id = :company_id', $companyId),
            'depreciation_schedules' => $this->fetchAll('SELECT * FROM depreciation_schedules WHERE company_id = :company_id', $companyId),
            'budgets' => $this->fetchAll('SELECT * FROM budgets WHERE company_id = :company_id', $companyId),
            'inflation_adjustment_runs' => $this->fetchAll('SELECT * FROM inflation_adjustment_runs WHERE company_id = :company_id', $companyId),
            'inflation_adjustment_lines' => $this->fetchAll('SELECT * FROM inflation_adjustment_lines WHERE company_id = :company_id', $companyId),
            'closing_snapshots' => $this->fetchAll('SELECT * FROM closing_snapshots WHERE company_id = :company_id', $companyId),
            'audit_logs' => $this->fetchAll('SELECT * FROM audit_logs WHERE company_id = :company_id', $companyId),
            'revisar_contador' => [
                'REVISAR_CONTADOR: la exportación entrega los datos operativos de la empresa. Confirmar si deben excluirse bitácoras o datos de membresía.',
            ],
        ];

        $this->snapshots->insertExportRun($companyId, $userId, $format);

        return [
            'format' => $format,
            'payload' => $payload,
            'tabular' => $this->tabular($payload),
        ];
    }

    private function fetchAll(string $sql, string $companyId): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function tabular(array $payload): array
    {
        $headers = ['Sección', 'Registro'];
        $rows = [];
        foreach ($payload as $section => $value) {
            if ($section === 'revisar_contador') {
                continue;
            }
            if ($section === 'company') {
                $rows[] = [$section, json_encode($value, JSON_UNESCAPED_UNICODE)];
                continue;
            }
            foreach ($value as $row) {
                $rows[] = [$section, json_encode($row, JSON_UNESCAPED_UNICODE)];
            }
        }
        return [$headers, $rows];
    }
}
