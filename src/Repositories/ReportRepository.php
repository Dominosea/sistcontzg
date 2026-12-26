<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Money;
use PDO;

final class ReportRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function diario(string $companyId, ?string $periodId, ?string $dateFrom, ?string $dateTo): array
    {
        $sql = 'SELECT * FROM journal_entries
                WHERE company_id = :company_id
                  AND status IN (\'PUBLISHED\', \'REVERSED\')';
        $params = [':company_id' => $companyId];
        if ($periodId !== null && $periodId !== '') {
            $sql .= ' AND period_id = :period_id';
            $params[':period_id'] = $periodId;
        }
        if ($dateFrom !== null && $dateFrom !== '') {
            $sql .= ' AND entry_date >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== null && $dateTo !== '') {
            $sql .= ' AND entry_date <= :date_to';
            $params[':date_to'] = $dateTo;
        }
        $sql .= ' ORDER BY entry_date ASC, entry_number ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $lineStmt = $this->pdo->prepare(
            'SELECT jl.*, a.code AS account_code, a.name AS account_name
             FROM journal_lines jl
             INNER JOIN accounts a ON a.id = jl.account_id AND a.company_id = jl.company_id
             WHERE jl.company_id = :company_id AND jl.entry_id = :entry_id
             ORDER BY jl.line_no ASC'
        );

        $debit = Money::amount('0');
        $credit = Money::amount('0');
        foreach ($entries as &$entry) {
            $lineStmt->execute([
                ':company_id' => $companyId,
                ':entry_id' => $entry['id'],
            ]);
            $entry['lines'] = $lineStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($entry['lines'] as $line) {
                $debit = Money::add($debit, (string) $line['debit_ves']);
                $credit = Money::add($credit, (string) $line['credit_ves']);
            }
        }
        unset($entry);

        return [
            'entries' => $entries,
            'debit_total_ves' => $debit,
            'credit_total_ves' => $credit,
            'balanced' => Money::compare($debit, $credit) === 0,
        ];
    }

    public function mayor(string $companyId, string $accountId, ?string $periodId): array
    {
        $accountStmt = $this->pdo->prepare(
            'SELECT * FROM accounts WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $accountStmt->execute([
            ':id' => $accountId,
            ':company_id' => $companyId,
        ]);
        $account = $accountStmt->fetch(PDO::FETCH_ASSOC);
        if ($account === false) {
            return [];
        }

        $sql = 'SELECT jl.*, je.entry_date, je.entry_number, je.description AS entry_description, je.status
                FROM journal_lines jl
                INNER JOIN journal_entries je
                    ON je.id = jl.entry_id AND je.company_id = jl.company_id
                WHERE jl.company_id = :company_id
                  AND jl.account_id = :account_id
                  AND je.status IN (\'PUBLISHED\', \'REVERSED\')';
        $params = [
            ':company_id' => $companyId,
            ':account_id' => $accountId,
        ];
        if ($periodId !== null && $periodId !== '') {
            $sql .= ' AND je.period_id = :period_id';
            $params[':period_id'] = $periodId;
        }
        $sql .= ' ORDER BY je.entry_date ASC, je.entry_number ASC, jl.line_no ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $balance = Money::amount('0');
        $debit = Money::amount('0');
        $credit = Money::amount('0');
        foreach ($rows as &$row) {
            $debit = Money::add($debit, (string) $row['debit_ves']);
            $credit = Money::add($credit, (string) $row['credit_ves']);
            $balance = Money::add($balance, (string) $row['debit_ves']);
            $balance = Money::sub($balance, (string) $row['credit_ves']);
            $row['balance_ves'] = $balance;
        }
        unset($row);

        return [
            'account' => $account,
            'movements' => $rows,
            'debit_total_ves' => $debit,
            'credit_total_ves' => $credit,
            'balance_ves' => $balance,
        ];
    }

    public function comprobacion(string $companyId, string $periodId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.code, a.name, a.account_type,
                    COALESCE(b.debit_total_ves, 0.0000) AS debit_total_ves,
                    COALESCE(b.credit_total_ves, 0.0000) AS credit_total_ves
             FROM accounts a
             LEFT JOIN account_period_balances b
               ON b.account_id = a.id
              AND b.company_id = a.company_id
              AND b.period_id = :period_id
             WHERE a.company_id = :company_id
               AND a.is_postable = 1
             ORDER BY a.code ASC'
        );
        $stmt->execute([
            ':period_id' => $periodId,
            ':company_id' => $companyId,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $debit = Money::amount('0');
        $credit = Money::amount('0');
        foreach ($rows as &$row) {
            $row['debit_total_ves'] = Money::amount((string) $row['debit_total_ves']);
            $row['credit_total_ves'] = Money::amount((string) $row['credit_total_ves']);
            $row['balance_ves'] = Money::sub($row['debit_total_ves'], $row['credit_total_ves']);
            $debit = Money::add($debit, $row['debit_total_ves']);
            $credit = Money::add($credit, $row['credit_total_ves']);
        }
        unset($row);

        return [
            'rows' => $rows,
            'debit_total_ves' => $debit,
            'credit_total_ves' => $credit,
            'balanced' => Money::compare($debit, $credit) === 0,
        ];
    }

    public function libroFacturas(string $companyId, string $invoiceType, ?string $periodId): array
    {
        $sql = 'SELECT i.*, p.rif, p.legal_name
                FROM invoices i
                INNER JOIN parties p ON p.id = i.party_id AND p.company_id = i.company_id
                WHERE i.company_id = :company_id
                  AND i.invoice_type = :invoice_type
                  AND i.status <> \'DRAFT\'';
        $params = [
            ':company_id' => $companyId,
            ':invoice_type' => $invoiceType,
        ];
        if ($periodId !== null && $periodId !== '') {
            $sql .= ' AND i.period_id = :period_id';
            $params[':period_id'] = $periodId;
        }
        $sql .= ' ORDER BY i.invoice_date ASC, i.invoice_number ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $subtotal = Money::amount('0');
        $tax = Money::amount('0');
        $total = Money::amount('0');
        foreach ($rows as $row) {
            $subtotal = Money::add($subtotal, (string) $row['subtotal_ves']);
            $tax = Money::add($tax, (string) $row['tax_ves']);
            $total = Money::add($total, (string) $row['total_ves']);
        }

        return [
            'rows' => $rows,
            'subtotal_ves' => $subtotal,
            'tax_ves' => $tax,
            'total_ves' => $total,
            'revisar_contador' => [
                'REVISAR_CONTADOR: el formato SENIAT de libro de compras/ventas no está validado; este listado usa las facturas registradas.',
            ],
        ];
    }

    public function antiguedad(string $companyId, string $ledger, string $asOf): array
    {
        $invoiceType = $ledger === 'CXP' ? 'COMPRA' : 'VENTA';
        $stmt = $this->pdo->prepare(
            'SELECT i.*, p.rif, p.legal_name
             FROM invoices i
             INNER JOIN parties p ON p.id = i.party_id AND p.company_id = i.company_id
             WHERE i.company_id = :company_id
               AND i.invoice_type = :invoice_type
               AND i.status IN (\'OPEN\', \'PARTIAL\')
               AND i.invoice_date <= :as_of
             ORDER BY i.invoice_date ASC, i.invoice_number ASC'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':invoice_type' => $invoiceType,
            ':as_of' => $asOf,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $asOfDate = new \DateTimeImmutable($asOf);
        $balanceVes = Money::amount('0');
        foreach ($rows as &$row) {
            $invoiceDate = new \DateTimeImmutable((string) $row['invoice_date']);
            $days = (int) $invoiceDate->diff($asOfDate)->format('%a');
            $row['days'] = $days;
            if ($days <= 30) {
                $row['bucket'] = '0-30';
            } elseif ($days <= 60) {
                $row['bucket'] = '31-60';
            } elseif ($days <= 90) {
                $row['bucket'] = '61-90';
            } else {
                $row['bucket'] = 'Más de 90';
            }
            $row['balance_ves'] = Money::convertToVes((string) $row['balance_orig'], (string) $row['fx_rate_to_ves']);
            $balanceVes = Money::add($balanceVes, $row['balance_ves']);
        }
        unset($row);

        return [
            'ledger' => $ledger === 'CXP' ? 'CXP' : 'CXC',
            'as_of' => $asOf,
            'rows' => $rows,
            'balance_ves' => $balanceVes,
            'revisar_contador' => [
                'REVISAR_CONTADOR: los tramos de antigüedad 0-30, 31-60, 61-90 y más de 90 no están validados por el contador.',
            ],
        ];
    }

    public function cumulativeBalances(string $companyId, string $asOf): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.code, a.name, a.account_type, a.is_monetary,
                    COALESCE(SUM(v.debit_ves), 0.0000) AS debit_total_ves,
                    COALESCE(SUM(v.credit_ves), 0.0000) AS credit_total_ves
             FROM accounts a
             LEFT JOIN v_closing_account_balances v
               ON v.account_id = a.id
              AND v.company_id = a.company_id
              AND v.entry_date <= :as_of
             WHERE a.company_id = :company_id
               AND a.is_postable = 1
             GROUP BY a.id, a.code, a.name, a.account_type, a.is_monetary
             ORDER BY a.code ASC'
        );
        $stmt->execute([
            ':as_of' => $asOf,
            ':company_id' => $companyId,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['debit_total_ves'] = Money::amount((string) $row['debit_total_ves']);
            $row['credit_total_ves'] = Money::amount((string) $row['credit_total_ves']);
            $row['balance_ves'] = Money::sub($row['debit_total_ves'], $row['credit_total_ves']);
        }
        unset($row);
        return $rows;
    }

    public function periodBalances(string $companyId, string $periodId): array
    {
        return $this->comprobacion($companyId, $periodId)['rows'];
    }
}
