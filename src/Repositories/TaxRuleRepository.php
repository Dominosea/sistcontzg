<?php
declare(strict_types=1);

namespace Repositories;

use PDO;

final class TaxRuleRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findTaxRule(string $companyId, string $taxCode, string $onDate): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM tax_rules
             WHERE company_id = :company_id
               AND tax_code = :tax_code
               AND valid_from <= :on_date
               AND (valid_to IS NULL OR valid_to >= :on_date_to)
             ORDER BY valid_from DESC
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':tax_code' => $taxCode,
            ':on_date' => $onDate,
            ':on_date_to' => $onDate,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findWithholdingRule(string $companyId, string $withholdingCode, string $onDate): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM withholding_rules
             WHERE company_id = :company_id
               AND withholding_code = :withholding_code
               AND valid_from <= :on_date
               AND (valid_to IS NULL OR valid_to >= :on_date_to)
             ORDER BY valid_from DESC
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':withholding_code' => $withholdingCode,
            ':on_date' => $onDate,
            ':on_date_to' => $onDate,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
