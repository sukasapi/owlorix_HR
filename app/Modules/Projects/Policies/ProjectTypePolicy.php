<?php

namespace App\Modules\Projects\Policies;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;

/** Team Leads and up shape project types (owner, 2026-11-27); everyone else sees them on projects only. */
class ProjectTypePolicy
{
    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::ManageProjects);
    }
}
