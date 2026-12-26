<?php
declare(strict_types=1);

namespace Repositories;

use Domain\Exceptions\DomainException;
use PDO;
use Support\Rif;
use Support\Uuid;

final class PartyRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listByCompany(string $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM parties WHERE company_id = :company_id ORDER BY legal_name ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $companyId, string $partyId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM parties WHERE id = :id AND company_id = :company_id LIMIT 1'
        );
        $stmt->execute([
            ':id' => $partyId,
            ':company_id' => $companyId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findByRif(string $companyId, string $rif): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM parties WHERE company_id = :company_id AND rif = :rif LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':rif' => $rif,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function create(string $companyId, array $data): array
    {
        $rif = Rif::normalize((string) ($data['rif'] ?? ''));
        $name = trim((string) ($data['legal_name'] ?? ''));
        $type = strtoupper(trim((string) ($data['party_type'] ?? '')));
        $condition = strtoupper(trim((string) ($data['tax_condition'] ?? 'ORDINARIO')));
        if ($name === '') {
            throw new DomainException('legal_name es obligatorio.');
        }
        if (!in_array($type, ['CLIENTE', 'PROVEEDOR', 'AMBOS'], true)) {
            throw new DomainException('party_type debe ser CLIENTE, PROVEEDOR o AMBOS.');
        }
        if (!in_array($condition, ['ORDINARIO', 'CONTRIBUYENTE_ESPECIAL'], true)) {
            throw new DomainException('tax_condition no reconocida.');
        }
        if ($this->findByRif($companyId, $rif) !== null) {
            throw new DomainException('Ya existe un tercero con ese RIF en la empresa.');
        }

        $id = Uuid::v4();
        $stmt = $this->pdo->prepare(
            'INSERT INTO parties (id, company_id, rif, legal_name, party_type, tax_condition, is_active)
             VALUES (:id, :company_id, :rif, :legal_name, :party_type, :tax_condition, 1)'
        );
        $stmt->execute([
            ':id' => $id,
            ':company_id' => $companyId,
            ':rif' => $rif,
            ':legal_name' => $name,
            ':party_type' => $type,
            ':tax_condition' => $condition,
        ]);
        $created = $this->find($companyId, $id);
        if ($created === null) {
            throw new DomainException('No se pudo crear el tercero.');
        }
        return $created;
    }
}
