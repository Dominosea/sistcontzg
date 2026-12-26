<?php
declare(strict_types=1);

namespace Repositories;

use PDO;

final class CurrencyRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listCatalog(): array
    {
        return $this->pdo->query(
            'SELECT * FROM currencies WHERE is_active = 1 ORDER BY code ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listForCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT cc.*, c.name, c.symbol, c.decimals, c.is_active
             FROM company_currencies cc
             INNER JOIN currencies c ON c.code = cc.currency_code
             WHERE cc.company_id = :company_id
             ORDER BY cc.currency_code ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function enableDefaults(string $companyId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO company_currencies (
                company_id, currency_code, is_enabled, is_default_input, rate_source, allow_fx_revaluation
             ) VALUES (
                :company_id, :currency_code, 1, :is_default, \'BCV_OFFICIAL\', :allow_fx
             )'
        );
        foreach (['VES' => 1, 'USD' => 0, 'EUR' => 0] as $code => $isDefault) {
            $stmt->execute([
                ':company_id' => $companyId,
                ':currency_code' => $code,
                ':is_default' => $isDefault,
                ':allow_fx' => $code === 'VES' ? 0 : 1,
            ]);
        }
    }

    public function upsertCompanyCurrency(string $companyId, array $row): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO company_currencies (
                company_id, currency_code, is_enabled, is_default_input, rate_source, allow_fx_revaluation
             ) VALUES (
                :company_id, :currency_code, :is_enabled, :is_default_input, :rate_source, :allow_fx_revaluation
             )
             ON DUPLICATE KEY UPDATE
                is_enabled = VALUES(is_enabled),
                is_default_input = VALUES(is_default_input),
                rate_source = VALUES(rate_source),
                allow_fx_revaluation = VALUES(allow_fx_revaluation)'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':currency_code' => $row['currency_code'],
            ':is_enabled' => (int) $row['is_enabled'],
            ':is_default_input' => (int) ($row['is_default_input'] ?? 0),
            ':rate_source' => $row['rate_source'] ?? 'BCV_OFFICIAL',
            ':allow_fx_revaluation' => (int) ($row['allow_fx_revaluation'] ?? 1),
        ]);
    }
}
