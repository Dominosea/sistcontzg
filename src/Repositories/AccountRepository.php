<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Uuid;

final class AccountRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listByCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM accounts WHERE company_id = :company_id ORDER BY code ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $companyId, string $accountId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM accounts WHERE company_id = :company_id AND id = :id LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':id' => $accountId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function create(string $companyId, array $data): string
    {
        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO accounts (
                id, company_id, parent_id, code, name, account_type,
                is_monetary, is_postable, default_currency, is_active
             ) VALUES (
                :id, :company_id, :parent_id, :code, :name, :account_type,
                :is_monetary, :is_postable, :default_currency, :is_active
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $companyId,
            ':parent_id' => $data['parent_id'] ?? null,
            ':code' => $data['code'],
            ':name' => $data['name'],
            ':account_type' => $data['account_type'],
            ':is_monetary' => (int) ($data['is_monetary'] ?? 1),
            ':is_postable' => (int) ($data['is_postable'] ?? 1),
            ':default_currency' => $data['default_currency'] ?? 'VES',
            ':is_active' => (int) ($data['is_active'] ?? 1),
        ]);
        return $id;
    }

    public function update(string $companyId, string $accountId, array $data): void
    {
        $current = $this->find($companyId, $accountId);
        if ($current === null) {
            throw new DomainException('Cuenta no encontrada para la empresa.');
        }
        $stmt = $this->pdo->prepare(
            'UPDATE accounts
             SET parent_id = :parent_id,
                 name = :name,
                 account_type = :account_type,
                 is_monetary = :is_monetary,
                 is_postable = :is_postable,
                 default_currency = :default_currency,
                 is_active = :is_active
             WHERE id = :id AND company_id = :company_id'
        );
        $stmt->execute([
            ':parent_id' => array_key_exists('parent_id', $data) ? $data['parent_id'] : $current['parent_id'],
            ':name' => $data['name'] ?? $current['name'],
            ':account_type' => $data['account_type'] ?? $current['account_type'],
            ':is_monetary' => array_key_exists('is_monetary', $data) ? (int) $data['is_monetary'] : (int) $current['is_monetary'],
            ':is_postable' => array_key_exists('is_postable', $data) ? (int) $data['is_postable'] : (int) $current['is_postable'],
            ':default_currency' => $data['default_currency'] ?? $current['default_currency'],
            ':is_active' => array_key_exists('is_active', $data) ? (int) $data['is_active'] : (int) $current['is_active'],
            ':id' => $accountId,
            ':company_id' => $companyId,
        ]);
    }

    public function copyFromTemplate(string $templateCompanyId, string $targetCompanyId): void
    {
        $this->copyMissingFromTemplate($templateCompanyId, $targetCompanyId);
    }

    public function copyMissingFromTemplate(string $templateCompanyId, string $targetCompanyId): array
    {
        $source = $this->listByCompany($templateCompanyId);
        usort($source, static function (array $a, array $b): int {
            return strlen((string) $a['code']) <=> strlen((string) $b['code']);
        });

        $sourceById = [];
        foreach ($source as $account) {
            $sourceById[$account['id']] = $account;
        }

        $targetByCode = [];
        foreach ($this->listByCompany($targetCompanyId) as $account) {
            $targetByCode[$account['code']] = $account;
        }

        $created = 0;
        $skipped = 0;
        foreach ($source as $account) {
            $code = (string) $account['code'];
            if (isset($targetByCode[$code])) {
                $skipped++;
                continue;
            }

            $parentId = null;
            if ($account['parent_id'] !== null) {
                $parentSource = $sourceById[$account['parent_id']] ?? null;
                if ($parentSource === null) {
                    throw new DomainException('La plantilla tiene una cuenta padre inexistente: ' . $code);
                }
                $parentTarget = $targetByCode[$parentSource['code']] ?? null;
                if ($parentTarget === null) {
                    throw new DomainException('No se pudo copiar la cuenta padre de ' . $code);
                }
                $parentId = $parentTarget['id'];
            }

            $newId = Uuid::v4();
            $this->createWithId($targetCompanyId, $newId, [
                'parent_id' => $parentId,
                'code' => $account['code'],
                'name' => $account['name'],
                'account_type' => $account['account_type'],
                'is_monetary' => $account['is_monetary'],
                'is_postable' => $account['is_postable'],
                'default_currency' => $account['default_currency'],
                'is_active' => $account['is_active'],
            ]);
            $targetByCode[$code] = [
                'id' => $newId,
                'code' => $code,
            ];
            $created++;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'accounts' => $this->listByCompany($targetCompanyId),
        ];
    }

    private function createWithId(string $companyId, string $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO accounts (
                id, company_id, parent_id, code, name, account_type,
                is_monetary, is_postable, default_currency, is_active
             ) VALUES (
                :id, :company_id, :parent_id, :code, :name, :account_type,
                :is_monetary, :is_postable, :default_currency, :is_active
             )'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $companyId,
            ':parent_id' => $data['parent_id'],
            ':code' => $data['code'],
            ':name' => $data['name'],
            ':account_type' => $data['account_type'],
            ':is_monetary' => (int) $data['is_monetary'],
            ':is_postable' => (int) $data['is_postable'],
            ':default_currency' => $data['default_currency'],
            ':is_active' => (int) $data['is_active'],
        ]);
    }
}
