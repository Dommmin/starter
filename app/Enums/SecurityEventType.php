<?php

namespace App\Enums;

/**
 * Closed set of security events sent to the operator. Severity is a property of
 * the type, so a caller cannot lower it.
 */
enum SecurityEventType: string
{
    case AdminCreated = 'admin.created';
    case AdminRoleChanged = 'admin.role_changed';
    case AdminMfaDisabled = 'admin.mfa_disabled';
    case RolePrivilegesChanged = 'role.privileges_changed';
    case BackupFailed = 'backup.failed';
    case BackupStale = 'backup.stale';

    public function severity(): string
    {
        return match ($this) {
            self::AdminCreated, self::AdminRoleChanged, self::AdminMfaDisabled, self::RolePrivilegesChanged => 'high',
            self::BackupFailed, self::BackupStale => 'critical',
        };
    }
}
