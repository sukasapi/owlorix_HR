<?php

namespace App\Modules\Schedules\Policies;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;

/** Ruang rapat is part of Pengaturan, set by Superadmin. */
class MeetingRoomPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::ManageSettings);
    }
}
