<?php

namespace App\Notifications;

use App\Auth\ResearchRoleCode;
use App\Models\StaffUser;

final class AlertStaff
{
    public static function eligible(StaffUser $staff): bool
    {
        return $staff->status === 'AKTIF'
            && ! $staff->hasRole(ResearchRoleCode::Assessor) && ! $staff->hasRole(ResearchRoleCode::Administrator)
            && ! $staff->hasRole(ResearchRoleCode::Patient)
            && ($staff->hasRole(ResearchRoleCode::Researcher) || $staff->hasRole(ResearchRoleCode::Nurse) || $staff->hasRole(ResearchRoleCode::BackupNurse));
    }
}
