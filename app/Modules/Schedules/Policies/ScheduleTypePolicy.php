<?php

namespace App\Modules\Schedules\Policies;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;

/** Jenis jadwal is part of Pengaturan, set by Superadmin (owner, 2026-12-15). */
class ScheduleTypePolicy
{
    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::ManageSettings);
    }
}
