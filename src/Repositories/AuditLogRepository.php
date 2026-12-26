<?php
declare(strict_types=1);

namespace Repositories;

use PDO;

final class AuditLogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function insert(
        ?string $companyId,
        ?string $userId,
        string $action,
        string $entityType,
        string $entityId,
        ?array $before,
        ?array $after,
        ?string $ipAddress = null
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs (
                company_id, user_id, action, entity_type, entity_id, before_json, after_json, ip_address
             ) VALUES (
                :company_id, :user_id, :action, :entity_type, :entity_id, :before_json, :after_json, :ip_address
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':user_id' => $userId,
            ':action' => $action,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':before_json' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            ':after_json' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
            ':ip_address' => $ipAddress,
        ]);
    }
}
