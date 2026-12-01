<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;

class AuditService
{
    public static function log(User $actor, string $action, ?string $targetType = null, ?int $targetId = null, array $meta = []): AdminAuditLog
    {
        $log = new AdminAuditLog;
        $log->user_id = $actor->id;
        $log->action = $action;
        $log->target_type = $targetType;
        $log->target_id = $targetId;
        $log->meta = count($meta) ? $meta : null;
        $log->save();

        return $log;
    }
}
