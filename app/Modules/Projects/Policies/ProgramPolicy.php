<?php

namespace App\Modules\Projects\Policies;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;

/** Whoever makes projects groups them into programs. */
class ProgramPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::ManageProjects);
    }
}
