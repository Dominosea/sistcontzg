<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\CompanyRepository;
use Repositories\InflationRepository;
use Repositories\PeriodRepository;
use Repositories\ReportRepository;

final class InflationService
{
    public function __construct(
        private InflationRepository $inflation,
        private CompanyRepository $companies,
        private PeriodRepository $periods,
        private ReportRepository $reports
    ) {
    }

    public function upsertIndex(string $userId, array $payload): array
    {
        $indexDate = (string) ($payload['index_date'] ?? '');
        $inpc = Money::rate((string) ($payload['inpc_value'] ?? ''));
        $source = trim((string) ($payload['source_ref'] ?? ''));
        if ($indexDate === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $indexDate) !== 1) {
            throw new DomainException('index_date debe usar AAAA-MM-DD.');
        }
        if ($source === '') {
            throw new DomainException('source_ref es obligatorio para el INPC.');
        }
        if (Money::compare($inpc, '0', Money::RATE_SCALE) <= 0) {
            throw new DomainException('El INPC debe ser mayor que cero.');
        }
        return $this->inflation->upsertIndex([
            'index_date' => $indexDate,
            'inpc_value' => $inpc,
            'source_ref' => $source,
            'notes' => isset($payload['notes']) ? (string) $payload['notes'] : 'REVISAR_CONTADOR: valor INPC de carga manual.',
            'created_by' => $userId,
        ]);
    }

    public function listIndices(): array
    {
        return $this->inflation->listIndices();
    }

    public function run(string $companyId, string $userId, array $payload, string $idempotencyKey): array
    {
        $replay = $this->inflation->findRunByIdempotency($companyId, $idempotencyKey);
        if ($replay !== null) {
            return [
                'run' => $replay,
                'lines' => $this->inflation->listLines($companyId, (string) $replay['id']),
                'idempotent_replay' => true,
            ];
        }

        $company = $this->companies->findById($companyId);
        if ($company === null) {
            throw new DomainException('Empresa no encontrada.');
        }
        if ((string) $company['functional_currency'] === 'USD') {
            throw new DomainException('El ajuste por inflación está deshabilitado cuando la moneda funcional es USD.');
        }
        if ((int) $company['inflation_adjustment_enabled'] !== 1) {
            throw new DomainException('La empresa no tiene habilitado el ajuste por inflación.');
        }

        $periodId = (string) ($payload['period_id'] ?? '');
        $period = $this->periods->findById($companyId, $periodId);
        if ($period === null) {
            throw new DomainException('Período no encontrado para la empresa.');
        }
        $existing = $this->inflation->findRunByPeriod($companyId, $periodId);
        if ($existing !== null) {
            return [
                'run' => $existing,
                'lines' => $this->inflation->listLines($companyId, (string) $existing['id']),
                'idempotent_replay' => true,
            ];
        }

        $originDate = (string) ($payload['origin_index_date'] ?? '');
        $closingDate = (string) ($payload['closing_index_date'] ?? '');
        if ($originDate === '' || $closingDate === '') {
            throw new DomainException('origin_index_date y closing_index_date son obligatorios.');
        }
        $origin = $this->inflation->findIndexByDate($originDate);
        $closing = $this->inflation->findIndexByDate($closingDate);
        if ($origin === null || $closing === null) {
            throw new DomainException('No hay INPC cargado para las fechas de origen y cierre.');
        }

        $factor = Money::div((string) $closing['inpc_value'], (string) $origin['inpc_value'], Money::RATE_SCALE);
        $asOf = $closingDate;
        $balances = $this->reports->cumulativeBalances($companyId, $asOf);
        $lines = [];
        foreach ($balances as $row) {
            $historical = (string) $row['balance_ves'];
            $isMonetary = (int) $row['is_monetary'] === 1;
            // REVISAR_CONTADOR: las partidas monetarias no se reexpresan; las no monetarias se multiplican por INPC cierre / INPC origen.
            $restated = $isMonetary ? $historical : Money::mul($historical, $factor);
            $lines[] = [
                'account_id' => $row['id'],
                'is_monetary' => $isMonetary ? 1 : 0,
                'historical_ves' => $historical,
                'restated_ves' => $restated,
                'difference_ves' => Money::sub($restated, $historical),
            ];
        }

        $run = $this->inflation->insertRun([
            'company_id' => $companyId,
            'period_id' => $periodId,
            'origin_index_date' => $originDate,
            'closing_index_date' => $closingDate,
            'origin_inpc' => $origin['inpc_value'],
            'closing_inpc' => $closing['inpc_value'],
            'factor' => $factor,
            'status' => 'CALCULATED',
            'block_reason' => null,
            'journal_entry_id' => null,
            'idempotency_key' => $idempotencyKey,
            'created_by' => $userId,
        ], $lines);

        return [
            'run' => $run,
            'lines' => $this->inflation->listLines($companyId, (string) $run['id']),
            'idempotent_replay' => false,
            'revisar_contador' => [
                'REVISAR_CONTADOR: la corrida calcula la reexpresión y no publica asiento. Confirmar cuentas de resultado por exposición a la inflación y fecha base del INPC.',
            ],
        ];
    }
}
