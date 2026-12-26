<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\CurrencyDisabledException;
use Domain\Exceptions\DomainException;
use Domain\Money;
use PDO;

final class CurrencyService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function assertEnabled(string $companyId, string $currencyCode): void
    {
        $sql = 'SELECT cc.is_enabled, c.is_active
                FROM company_currencies cc
                INNER JOIN currencies c ON c.code = cc.currency_code
                WHERE cc.company_id = :company_id
                  AND cc.currency_code = :currency_code
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':company_id' => $companyId,
            ':currency_code' => $currencyCode,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || (int) $row['is_enabled'] !== 1 || (int) $row['is_active'] !== 1) {
            throw new CurrencyDisabledException(
                'La moneda ' . $currencyCode . ' no está habilitada para la empresa.'
            );
        }
    }

    public function resolveRate(
        string $companyId,
        string $currencyCode,
        string $rateDate,
        ?string $manualRate = null
    ): array {
        $this->assertEnabled($companyId, $currencyCode);

        if ($currencyCode === 'VES') {
            return [
                'rate_to_ves' => Money::rate('1'),
                'rate_date' => $rateDate,
                'source' => 'BCV_OFFICIAL',
            ];
        }

        if ($manualRate !== null) {
            $rate = Money::rate($manualRate);
            if (Money::compare($rate, '0', Money::RATE_SCALE) <= 0) {
                throw new DomainException('La tasa manual debe ser mayor que cero.');
            }
            return [
                'rate_to_ves' => $rate,
                'rate_date' => $rateDate,
                'source' => 'MANUAL_BACKUP',
            ];
        }

        $sql = 'SELECT rate_to_ves, rate_date, source
                FROM exchange_rates
                WHERE currency_code = :currency_code
                  AND rate_date <= :rate_date
                  AND (company_id = :company_id OR company_id IS NULL)
                ORDER BY (company_id IS NULL) ASC, rate_date DESC, created_at DESC
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':currency_code' => $currencyCode,
            ':rate_date' => $rateDate,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException(
                'No hay tasa vigente para ' . $currencyCode . ' en la fecha ' . $rateDate . '.'
            );
        }

        return [
            'rate_to_ves' => Money::rate((string) $row['rate_to_ves']),
            'rate_date' => (string) $row['rate_date'],
            'source' => (string) $row['source'],
        ];
    }
}
