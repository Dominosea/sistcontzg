<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\TaxRuleRepository;

final class TaxRuleService
{
    public function __construct(private TaxRuleRepository $rules)
    {
    }

    public function requireTaxRule(string $companyId, string $taxCode, string $onDate): array
    {
        $rule = $this->rules->findTaxRule($companyId, strtoupper($taxCode), $onDate);
        if ($rule === null) {
            throw new DomainException(
                'No hay regla tributaria vigente para ' . $taxCode . ' en ' . $onDate . '. REVISAR_CONTADOR.'
            );
        }
        $rule['rate_value'] = Money::rate((string) $rule['rate_value']);
        return $rule;
    }

    public function requireWithholdingRule(string $companyId, string $withholdingCode, string $onDate): array
    {
        $rule = $this->rules->findWithholdingRule($companyId, strtoupper($withholdingCode), $onDate);
        if ($rule === null) {
            throw new DomainException(
                'No hay regla de retención vigente para ' . $withholdingCode . ' en ' . $onDate . '. REVISAR_CONTADOR.'
            );
        }
        $rule['rate_value'] = Money::rate((string) $rule['rate_value']);
        return $rule;
    }

    public function computeTax(string $baseOrig, string $rateValue): string
    {
        return Money::mul(Money::amount($baseOrig), Money::rate($rateValue), Money::AMOUNT_SCALE);
    }
}
