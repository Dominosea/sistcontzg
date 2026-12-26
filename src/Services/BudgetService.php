<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\AccountRepository;
use Repositories\BudgetRepository;
use Repositories\PeriodRepository;

final class BudgetService
{
    public function __construct(
        private BudgetRepository $budgets,
        private AccountRepository $accounts,
        private PeriodRepository $periods,
        private CurrencyService $currencies
    ) {
    }

    public function upsert(string $companyId, string $userId, array $payload): array
    {
        $periodId = (string) ($payload['period_id'] ?? '');
        $accountId = (string) ($payload['account_id'] ?? '');
        $currency = strtoupper((string) ($payload['currency_code'] ?? 'VES'));
        $amount = Money::amount((string) ($payload['budget_amount_orig'] ?? ''));
        if ($periodId === '' || $accountId === '') {
            throw new DomainException('period_id y account_id son obligatorios.');
        }
        if ($this->periods->findById($companyId, $periodId) === null) {
            throw new DomainException('Período no encontrado para la empresa.');
        }
        if ($this->accounts->find($companyId, $accountId) === null) {
            throw new DomainException('Cuenta no encontrada para la empresa.');
        }
        $this->currencies->assertEnabled($companyId, $currency);
        $manualRate = isset($payload['fx_rate_to_ves']) && $payload['fx_rate_to_ves'] !== null && $payload['fx_rate_to_ves'] !== ''
            ? (string) $payload['fx_rate_to_ves']
            : null;
        $period = $this->periods->findById($companyId, $periodId);
        $rateDate = sprintf('%04d-%02d-01', (int) $period['fiscal_year'], (int) $period['fiscal_month']);
        $rate = $this->currencies->resolveRate($companyId, $currency, $rateDate, $manualRate);

        return $this->budgets->upsert([
            'company_id' => $companyId,
            'period_id' => $periodId,
            'account_id' => $accountId,
            'currency_code' => $currency,
            'budget_amount_orig' => $amount,
            'budget_amount_ves' => Money::convertToVes($amount, $rate['rate_to_ves']),
            'fx_rate_to_ves' => $rate['rate_to_ves'],
            'notes' => isset($payload['notes']) ? (string) $payload['notes'] : null,
            'updated_by' => $userId,
        ]);
    }

    public function compare(string $companyId, string $periodId): array
    {
        if ($this->periods->findById($companyId, $periodId) === null) {
            throw new DomainException('Período no encontrado para la empresa.');
        }
        $rows = [];
        foreach ($this->budgets->compare($companyId, $periodId) as $row) {
            // REVISAR_CONTADOR: el real se expresa como débitos menos créditos del período; confirmar signo por tipo de cuenta.
            $actual = Money::sub((string) $row['debit_total_ves'], (string) $row['credit_total_ves']);
            $variance = Money::sub($actual, (string) $row['budget_amount_ves']);
            $row['actual_ves'] = $actual;
            $row['variance_ves'] = $variance;
            $rows[] = $row;
        }
        return $rows;
    }
}
