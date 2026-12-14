<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{Auth, Database};

final class Audit
{
    public static function log(string $action, string $entity, ?int $entityId = null): void
    {
        Database::exec('INSERT INTO audit_logs (user_id,action,entity,entity_id,ip) VALUES (?,?,?,?,?)',
            [Auth::id(), $action, $entity, $entityId, $_SERVER['REMOTE_ADDR'] ?? null]);
    }
}
