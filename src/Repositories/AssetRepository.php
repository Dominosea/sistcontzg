<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class AssetRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(array $data): array
    {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO fixed_assets (
                id, company_id, asset_code, name, acquisition_date, currency_code, cost_orig,
                residual_value, useful_life_months, fx_rate_to_ves, fx_rate_date, accumulated_orig,
                last_depreciated_period, is_monetary, asset_account_id, accum_account_id,
                expense_account_id, status, created_by
             ) VALUES (
                :id, :company_id, :asset_code, :name, :acquisition_date, :currency_code, :cost_orig,
                :residual_value, :useful_life_months, :fx_rate_to_ves, :fx_rate_date, 0.0000,
                NULL, 0, :asset_account_id, :accum_account_id,
                :expense_account_id, \'ACTIVE\', :created_by
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $data['company_id'],
            ':asset_code' => $data['asset_code'],
            ':name' => $data['name'],
            ':acquisition_date' => $data['acquisition_date'],
            ':currency_code' => $data['currency_code'],
            ':cost_orig' => $data['cost_orig'],
            ':residual_value' => $data['residual_value'],
            ':useful_life_months' => $data['useful_life_months'],
            ':fx_rate_to_ves' => $data['fx_rate_to_ves'],
            ':fx_rate_date' => $data['fx_rate_date'],
            ':asset_account_id' => $data['asset_account_id'],
            ':accum_account_id' => $data['accum_account_id'],
            ':expense_account_id' => $data['expense_account_id'],
            ':created_by' => $data['created_by'],
        ]);
        return $this->require($data['company_id'], $id);
    }

    public function listByCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM fixed_assets WHERE company_id = :company_id ORDER BY asset_code ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $companyId, string $assetId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM fixed_assets WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([':id' => $assetId, ':company_id' => $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function require(string $companyId, string $assetId): array
    {
        $row = $this->find($companyId, $assetId);
        if ($row === null) {
            throw new DomainException('Activo fijo no encontrado para la empresa.');
        }
        return $row;
    }

    public function listActive(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM fixed_assets
             WHERE company_id = :company_id AND status = \'ACTIVE\'
             ORDER BY asset_code ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findSchedule(string $companyId, string $assetId, string $periodId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM depreciation_schedules
             WHERE company_id = :company_id AND fixed_asset_id = :fixed_asset_id AND period_id = :period_id
             LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':fixed_asset_id' => $assetId,
            ':period_id' => $periodId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function listSchedulesByPeriod(string $companyId, string $periodId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM depreciation_schedules
             WHERE company_id = :company_id AND period_id = :period_id
             ORDER BY created_at ASC'
        );
        $stmt->execute([':company_id' => $companyId, ':period_id' => $periodId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertSchedule(array $data): string
    {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO depreciation_schedules (
                id, company_id, fixed_asset_id, period_id, amount_orig, amount_ves, currency_code,
                fx_rate_to_ves, journal_entry_id, status, idempotency_key, created_by
             ) VALUES (
                :id, :company_id, :fixed_asset_id, :period_id, :amount_orig, :amount_ves, :currency_code,
                :fx_rate_to_ves, :journal_entry_id, :status, :idempotency_key, :created_by
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $data['company_id'],
            ':fixed_asset_id' => $data['fixed_asset_id'],
            ':period_id' => $data['period_id'],
            ':amount_orig' => $data['amount_orig'],
            ':amount_ves' => $data['amount_ves'],
            ':currency_code' => $data['currency_code'],
            ':fx_rate_to_ves' => $data['fx_rate_to_ves'],
            ':journal_entry_id' => $data['journal_entry_id'],
            ':status' => $data['status'],
            ':idempotency_key' => $data['idempotency_key'],
            ':created_by' => $data['created_by'],
        ]);
        return $id;
    }

    public function markAssetDepreciated(
        string $companyId,
        string $assetId,
        string $accumulatedOrig,
        string $periodId,
        string $status
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE fixed_assets
             SET accumulated_orig = :accumulated_orig,
                 last_depreciated_period = :period_id,
                 status = :status
             WHERE id = :id AND company_id = :company_id'
        );
        $stmt->execute([
            ':accumulated_orig' => $accumulatedOrig,
            ':period_id' => $periodId,
            ':status' => $status,
            ':id' => $assetId,
            ':company_id' => $companyId,
        ]);
    }
}
