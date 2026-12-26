<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\ClosingSnapshotRepository;
use Repositories\CompanyRepository;
use Repositories\PeriodRepository;
use Repositories\ReportRepository;
use Support\SpreadsheetExport;

final class ClosingReportService
{
    public function __construct(
        private ReportRepository $reports,
        private PeriodRepository $periods,
        private CompanyRepository $companies,
        private ClosingSnapshotRepository $snapshots
    ) {
    }

    public function balanceGeneral(string $companyId, string $periodId): array
    {
        $period = $this->requirePeriod($companyId, $periodId);
        $asOf = $this->periodEndDate($period);
        $rows = $this->reports->cumulativeBalances($companyId, $asOf);

        $activo = Money::amount('0');
        $pasivo = Money::amount('0');
        $patrimonio = Money::amount('0');
        $ingresos = Money::amount('0');
        $costos = Money::amount('0');
        $egresos = Money::amount('0');
        $presented = [];

        foreach ($rows as $row) {
            $type = (string) $row['account_type'];
            // REVISAR_CONTADOR: signo de presentación por tipo de cuenta en el Balance General.
            if ($type === 'ACTIVO') {
                $amount = $row['balance_ves'];
                $activo = Money::add($activo, $amount);
            } elseif ($type === 'PASIVO') {
                $amount = Money::sub($row['credit_total_ves'], $row['debit_total_ves']);
                $pasivo = Money::add($pasivo, $amount);
            } elseif ($type === 'PATRIMONIO') {
                $amount = Money::sub($row['credit_total_ves'], $row['debit_total_ves']);
                $patrimonio = Money::add($patrimonio, $amount);
            } elseif ($type === 'INGRESO') {
                $amount = Money::sub($row['credit_total_ves'], $row['debit_total_ves']);
                $ingresos = Money::add($ingresos, $amount);
                continue;
            } elseif ($type === 'COSTO') {
                $amount = $row['balance_ves'];
                $costos = Money::add($costos, $amount);
                continue;
            } elseif ($type === 'EGRESO') {
                $amount = $row['balance_ves'];
                $egresos = Money::add($egresos, $amount);
                continue;
            } else {
                continue;
            }
            $presented[] = [
                'code' => $row['code'],
                'name' => $row['name'],
                'account_type' => $type,
                'amount_ves' => $amount,
            ];
        }

        $resultado = Money::sub(Money::sub($ingresos, $costos), $egresos);
        $patrimonioConResultado = Money::add($patrimonio, $resultado);
        $pasivoPatrimonio = Money::add($pasivo, $patrimonioConResultado);

        return [
            'period' => $period,
            'as_of' => $asOf,
            'as_of_es_ve' => SpreadsheetExport::formatDateEsVe($asOf),
            'rows' => $presented,
            'activo_ves' => $activo,
            'pasivo_ves' => $pasivo,
            'patrimonio_ves' => $patrimonio,
            'resultado_ves' => $resultado,
            'patrimonio_con_resultado_ves' => $patrimonioConResultado,
            'pasivo_patrimonio_ves' => $pasivoPatrimonio,
            'balanced' => Money::compare($activo, $pasivoPatrimonio) === 0,
            'revisar_contador' => [
                'REVISAR_CONTADOR: el Balance General usa saldos acumulados hasta el cierre del período y presenta el resultado del ejercicio dentro del patrimonio. Confirmar clasificación y signo por tipo de cuenta.',
            ],
        ];
    }

    public function estadoResultados(string $companyId, string $periodId): array
    {
        $period = $this->requirePeriod($companyId, $periodId);
        $rows = $this->reports->periodBalances($companyId, $periodId);
        $ingresos = Money::amount('0');
        $costos = Money::amount('0');
        $egresos = Money::amount('0');
        $presented = [];

        foreach ($rows as $row) {
            $type = (string) $row['account_type'];
            if (!in_array($type, ['INGRESO', 'COSTO', 'EGRESO'], true)) {
                continue;
            }
            // REVISAR_CONTADOR: el Estado de Resultados usa movimientos del período; confirmar si debe ser acumulado del ejercicio.
            if ($type === 'INGRESO') {
                $amount = Money::sub($row['credit_total_ves'], $row['debit_total_ves']);
                $ingresos = Money::add($ingresos, $amount);
            } else {
                $amount = Money::sub($row['debit_total_ves'], $row['credit_total_ves']);
                if ($type === 'COSTO') {
                    $costos = Money::add($costos, $amount);
                } else {
                    $egresos = Money::add($egresos, $amount);
                }
            }
            $presented[] = [
                'code' => $row['code'],
                'name' => $row['name'],
                'account_type' => $type,
                'amount_ves' => $amount,
            ];
        }

        $resultado = Money::sub(Money::sub($ingresos, $costos), $egresos);
        return [
            'period' => $period,
            'rows' => $presented,
            'ingresos_ves' => $ingresos,
            'costos_ves' => $costos,
            'egresos_ves' => $egresos,
            'resultado_ves' => $resultado,
            'revisar_contador' => [
                'REVISAR_CONTADOR: el Estado de Resultados se arma con débitos y créditos del período. Confirmar agrupación de ingresos, costos y gastos.',
            ],
        ];
    }

    public function inventariosBalances(string $companyId, string $periodId): array
    {
        $period = $this->requirePeriod($companyId, $periodId);
        $asOf = $this->periodEndDate($period);
        $rows = $this->reports->cumulativeBalances($companyId, $asOf);
        $debit = Money::amount('0');
        $credit = Money::amount('0');
        foreach ($rows as &$row) {
            $debit = Money::add($debit, $row['debit_total_ves']);
            $credit = Money::add($credit, $row['credit_total_ves']);
        }
        unset($row);

        return [
            'period' => $period,
            'as_of' => $asOf,
            'as_of_es_ve' => SpreadsheetExport::formatDateEsVe($asOf),
            'rows' => $rows,
            'debit_total_ves' => $debit,
            'credit_total_ves' => $credit,
            'balanced' => Money::compare($debit, $credit) === 0,
            'revisar_contador' => [
                'REVISAR_CONTADOR: el Libro de Inventarios y Balances lista saldos acumulados de cuentas imputables. El formato legal del Código de Comercio no está validado.',
            ],
        ];
    }

    public function saveSnapshot(string $companyId, string $userId, string $periodId, string $idempotencyKey): array
    {
        $existingKey = $this->snapshots->findByIdempotency($companyId, $idempotencyKey);
        if ($existingKey !== null) {
            return ['snapshot' => $existingKey, 'idempotent_replay' => true];
        }
        $existingPeriod = $this->snapshots->findByPeriod($companyId, $periodId);
        if ($existingPeriod !== null) {
            return ['snapshot' => $existingPeriod, 'idempotent_replay' => true];
        }

        $payload = [
            'balance_general' => $this->balanceGeneral($companyId, $periodId),
            'estado_resultados' => $this->estadoResultados($companyId, $periodId),
            'inventarios_balances' => $this->inventariosBalances($companyId, $periodId),
        ];
        $snapshot = $this->snapshots->insert([
            'company_id' => $companyId,
            'period_id' => $periodId,
            'snapshot_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'idempotency_key' => $idempotencyKey,
            'created_by' => $userId,
        ]);
        return ['snapshot' => $snapshot, 'idempotent_replay' => false];
    }

    public function tabularBalanceGeneral(array $report): array
    {
        $headers = ['Código', 'Cuenta', 'Tipo', 'Monto VES'];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [
                $row['code'],
                $row['name'],
                $row['account_type'],
                SpreadsheetExport::formatAmountEsVe((string) $row['amount_ves']),
            ];
        }
        $rows[] = ['', 'Resultado Del Ejercicio', 'PATRIMONIO', SpreadsheetExport::formatAmountEsVe((string) $report['resultado_ves'])];
        $rows[] = ['', 'Total Activo', 'ACTIVO', SpreadsheetExport::formatAmountEsVe((string) $report['activo_ves'])];
        $rows[] = ['', 'Total Pasivo Y Patrimonio', 'PASIVO', SpreadsheetExport::formatAmountEsVe((string) $report['pasivo_patrimonio_ves'])];
        return [$headers, $rows];
    }

    public function tabularEstadoResultados(array $report): array
    {
        $headers = ['Código', 'Cuenta', 'Tipo', 'Monto VES'];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [
                $row['code'],
                $row['name'],
                $row['account_type'],
                SpreadsheetExport::formatAmountEsVe((string) $row['amount_ves']),
            ];
        }
        $rows[] = ['', 'Resultado Del Período', 'RESULTADO', SpreadsheetExport::formatAmountEsVe((string) $report['resultado_ves'])];
        return [$headers, $rows];
    }

    public function tabularInventarios(array $report): array
    {
        $headers = ['Código', 'Cuenta', 'Tipo', 'Débitos VES', 'Créditos VES', 'Saldo VES'];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [
                $row['code'],
                $row['name'],
                $row['account_type'],
                SpreadsheetExport::formatAmountEsVe((string) $row['debit_total_ves']),
                SpreadsheetExport::formatAmountEsVe((string) $row['credit_total_ves']),
                SpreadsheetExport::formatAmountEsVe((string) $row['balance_ves']),
            ];
        }
        return [$headers, $rows];
    }

    private function requirePeriod(string $companyId, string $periodId): array
    {
        if ($periodId === '') {
            throw new DomainException('period_id es obligatorio.');
        }
        $period = $this->periods->findById($companyId, $periodId);
        if ($period === null) {
            throw new DomainException('Período no encontrado para la empresa.');
        }
        if ($this->companies->findById($companyId) === null) {
            throw new DomainException('Empresa no encontrada.');
        }
        return $period;
    }

    private function periodEndDate(array $period): string
    {
        $year = (int) $period['fiscal_year'];
        $month = (int) $period['fiscal_month'];
        $lastDay = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        return sprintf('%04d-%02d-%02d', $year, $month, $lastDay);
    }
}
