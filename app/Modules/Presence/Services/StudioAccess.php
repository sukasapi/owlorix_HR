<?php

namespace App\Modules\Presence\Services;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;

/**
 * Who opens Digital Studio and who is listed there. Both follow one rule, so nobody is shown on a page they cannot
 * open themselves: everyone with `studio.view` except freelancers, until projects have their own access rights.
 */
class StudioAccess
{
    public static function allows(User $user): bool
    {
        return $user->employment_type !== EmploymentType::Freelance && $user->hasPermission(Permission::ViewStudio);
    }
}
