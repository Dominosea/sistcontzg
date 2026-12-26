<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\AccountRepository;
use Repositories\AssetRepository;
use Repositories\PeriodRepository;

final class DepreciationService
{
    public function __construct(
        private AssetRepository $assets,
        private AccountRepository $accounts,
        private PeriodRepository $periods,
        private CurrencyService $currencies,
        private LedgerService $ledger
    ) {
    }

    public function createAsset(string $companyId, string $userId, array $payload): array
    {
        $code = trim((string) ($payload['asset_code'] ?? ''));
        $name = trim((string) ($payload['name'] ?? ''));
        $acquisitionDate = (string) ($payload['acquisition_date'] ?? '');
        $currency = strtoupper((string) ($payload['currency_code'] ?? ''));
        $cost = Money::amount((string) ($payload['cost_orig'] ?? ''));
        $residual = Money::amount((string) ($payload['residual_value'] ?? '0'));
        $life = (int) ($payload['useful_life_months'] ?? 0);
        $assetAccountId = (string) ($payload['asset_account_id'] ?? '');
        $accumAccountId = (string) ($payload['accum_account_id'] ?? '');
        $expenseAccountId = (string) ($payload['expense_account_id'] ?? '');
        if ($code === '' || $name === '' || $acquisitionDate === '' || $currency === '') {
            throw new DomainException('asset_code, name, acquisition_date y currency_code son obligatorios.');
        }
        if (Money::compare($cost, '0') <= 0 || Money::compare($residual, '0') < 0 || Money::compare($residual, $cost) >= 0) {
            throw new DomainException('cost_orig debe ser mayor que residual_value y residual_value no puede ser negativo.');
        }
        if ($life <= 0) {
            throw new DomainException('useful_life_months debe ser mayor que cero.');
        }
        $this->currencies->assertEnabled($companyId, $currency);
        $manualRate = isset($payload['fx_rate_to_ves']) && $payload['fx_rate_to_ves'] !== null && $payload['fx_rate_to_ves'] !== ''
            ? (string) $payload['fx_rate_to_ves']
            : null;
        $rate = $this->currencies->resolveRate($companyId, $currency, $acquisitionDate, $manualRate);
        foreach ([$assetAccountId, $accumAccountId, $expenseAccountId] as $accountId) {
            $account = $this->accounts->find($companyId, $accountId);
            if ($account === null || (int) $account['is_postable'] !== 1) {
                throw new DomainException('Las cuentas del activo, depreciación acumulada y gasto deben existir y admitir imputación.');
            }
        }
        $assetAccount = $this->accounts->find($companyId, $assetAccountId);
        if ($assetAccount !== null && (int) $assetAccount['is_monetary'] !== 0) {
            // REVISAR_CONTADOR: PPE se trata como partida no monetaria; confirmar clasificación de la cuenta.
            throw new DomainException('La cuenta del activo fijo debe estar marcada como no monetaria.');
        }

        return $this->assets->create([
            'company_id' => $companyId,
            'asset_code' => $code,
            'name' => $name,
            'acquisition_date' => $acquisitionDate,
            'currency_code' => $currency,
            'cost_orig' => $cost,
            'residual_value' => $residual,
            'useful_life_months' => $life,
            'fx_rate_to_ves' => $rate['rate_to_ves'],
            'fx_rate_date' => $rate['rate_date'],
            'asset_account_id' => $assetAccountId,
            'accum_account_id' => $accumAccountId,
            'expense_account_id' => $expenseAccountId,
            'created_by' => $userId,
        ]);
    }

    public function runMonthly(string $companyId, string $userId, array $payload, string $idempotencyKey): array
    {
        $periodId = (string) ($payload['period_id'] ?? '');
        $period = $this->periods->findById($companyId, $periodId);
        if ($period === null) {
            throw new DomainException('Período no encontrado para la empresa.');
        }
        $publish = array_key_exists('publish', $payload) ? (bool) $payload['publish'] : true;
        $entryDate = date(
            'Y-m-t',
            strtotime(sprintf('%04d-%02d-01', (int) $period['fiscal_year'], (int) $period['fiscal_month']))
        );

        $created = [];
        $replayed = [];
        foreach ($this->assets->listActive($companyId) as $asset) {
            $existing = $this->assets->findSchedule($companyId, (string) $asset['id'], $periodId);
            if ($existing !== null) {
                $replayed[] = $existing;
                continue;
            }
            if (!$this->periodApplies($asset, $period)) {
                continue;
            }
            $this->assertSequential($companyId, $asset, $period);

            $depreciable = Money::sub((string) $asset['cost_orig'], (string) $asset['residual_value']);
            $monthly = Money::div($depreciable, (string) $asset['useful_life_months']);
            $remaining = Money::sub($depreciable, (string) $asset['accumulated_orig']);
            if (Money::compare($remaining, '0') <= 0) {
                continue;
            }
            $amountOrig = Money::compare($monthly, $remaining) > 0 ? $remaining : $monthly;
            if (Money::isZero($amountOrig)) {
                continue;
            }
            $amountVes = Money::convertToVes($amountOrig, (string) $asset['fx_rate_to_ves']);

            // REVISAR_CONTADOR: método de línea recta, mes de inicio y cuentas de gasto/acumulada.
            $entryId = $this->ledger->createDraft($companyId, $userId, [
                'period_id' => $periodId,
                'entry_date' => $entryDate,
                'description' => 'Depreciación ' . $asset['asset_code'] . ' ' . $period['fiscal_year'] . '-' . $period['fiscal_month'],
                'idempotency_key' => null,
                'lines' => [
                    [
                        'account_id' => $asset['expense_account_id'],
                        'currency_code' => $asset['currency_code'],
                        'amount_orig' => $amountOrig,
                        'fx_rate_to_ves' => $asset['fx_rate_to_ves'],
                        'fx_rate_date' => $asset['fx_rate_date'],
                        'side' => 'DEBIT',
                    ],
                    [
                        'account_id' => $asset['accum_account_id'],
                        'currency_code' => $asset['currency_code'],
                        'amount_orig' => $amountOrig,
                        'fx_rate_to_ves' => $asset['fx_rate_to_ves'],
                        'fx_rate_date' => $asset['fx_rate_date'],
                        'side' => 'CREDIT',
                    ],
                ],
            ]);
            $status = 'DRAFT';
            if ($publish) {
                $this->ledger->publish($companyId, $userId, $entryId);
                $status = 'PUBLISHED';
            }
            $this->assets->insertSchedule([
                'company_id' => $companyId,
                'fixed_asset_id' => $asset['id'],
                'period_id' => $periodId,
                'amount_orig' => $amountOrig,
                'amount_ves' => $amountVes,
                'currency_code' => $asset['currency_code'],
                'fx_rate_to_ves' => $asset['fx_rate_to_ves'],
                'journal_entry_id' => $entryId,
                'status' => $status,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $userId,
            ]);
            $accumulated = Money::add((string) $asset['accumulated_orig'], $amountOrig);
            $assetStatus = Money::compare($accumulated, $depreciable) >= 0 ? 'FULLY_DEPRECIATED' : 'ACTIVE';
            $this->assets->markAssetDepreciated($companyId, (string) $asset['id'], $accumulated, $periodId, $assetStatus);
            $created[] = $this->assets->findSchedule($companyId, (string) $asset['id'], $periodId);
        }

        return [
            'created' => $created,
            'replayed' => $replayed,
            'idempotent_replay' => $created === [] && $replayed !== [],
        ];
    }

    private function periodApplies(array $asset, array $period): bool
    {
        $acqYear = (int) substr((string) $asset['acquisition_date'], 0, 4);
        $acqMonth = (int) substr((string) $asset['acquisition_date'], 5, 2);
        $year = (int) $period['fiscal_year'];
        $month = (int) $period['fiscal_month'];
        if ($year < $acqYear || ($year === $acqYear && $month < $acqMonth)) {
            return false;
        }
        return true;
    }

    private function assertSequential(string $companyId, array $asset, array $period): void
    {
        if ($asset['last_depreciated_period'] === null) {
            return;
        }
        $last = $this->periods->findById($companyId, (string) $asset['last_depreciated_period']);
        if ($last === null) {
            throw new DomainException('El último período depreciado del activo no existe.');
        }
        $nextYear = (int) $last['fiscal_year'];
        $nextMonth = (int) $last['fiscal_month'] + 1;
        if ($nextMonth === 13) {
            $nextMonth = 1;
            $nextYear++;
        }
        if ((int) $period['fiscal_year'] !== $nextYear || (int) $period['fiscal_month'] !== $nextMonth) {
            // REVISAR_CONTADOR: se exige depreciación mensual consecutiva; confirmar si se permiten saltos.
            throw new DomainException('La depreciación debe ejecutarse en el mes siguiente al último período depreciado.');
        }
    }
}
