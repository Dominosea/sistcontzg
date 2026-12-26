<?php
declare(strict_types=1);

namespace Repositories;

use PDO;
use Support\Uuid;

final class ExchangeRateRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listForCompany(string $companyId, ?string $currencyCode = null): array
    {
        $sql = 'SELECT * FROM exchange_rates
                WHERE (company_id = :company_id OR company_id IS NULL)';
        $params = [':company_id' => $companyId];
        if ($currencyCode !== null && $currencyCode !== '') {
            $sql .= ' AND currency_code = :currency_code';
            $params[':currency_code'] = $currencyCode;
        }
        $sql .= ' ORDER BY rate_date DESC, currency_code ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findOfficial(string $currencyCode, string $rateDate): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM exchange_rates
             WHERE company_id IS NULL
               AND currency_code = :currency_code
               AND rate_date = :rate_date
               AND source = \'BCV_OFFICIAL\'
             LIMIT 1'
        );
        $stmt->execute([
            ':currency_code' => $currencyCode,
            ':rate_date' => $rateDate,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function insertOfficial(string $currencyCode, string $rateDate, string $rateToVes): string
    {
        $existing = $this->findOfficial($currencyCode, $rateDate);
        if ($existing !== null) {
            return (string) $existing['id'];
        }
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO exchange_rates (
                id, company_id, currency_code, rate_date, rate_to_ves, source, created_by
             ) VALUES (
                :id, NULL, :currency_code, :rate_date, :rate_to_ves, \'BCV_OFFICIAL\', NULL
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':currency_code' => $currencyCode,
            ':rate_date' => $rateDate,
            ':rate_to_ves' => $rateToVes,
        ]);
        return $id;
    }

    public function insertManual(
        string $companyId,
        string $currencyCode,
        string $rateDate,
        string $rateToVes,
        string $userId
    ): string {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO exchange_rates (
                id, company_id, currency_code, rate_date, rate_to_ves, source, created_by
             ) VALUES (
                :id, :company_id, :currency_code, :rate_date, :rate_to_ves, \'MANUAL_BACKUP\', :created_by
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $companyId,
            ':currency_code' => $currencyCode,
            ':rate_date' => $rateDate,
            ':rate_to_ves' => $rateToVes,
            ':created_by' => $userId,
        ]);
        return $id;
    }
}
