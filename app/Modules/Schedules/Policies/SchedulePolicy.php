<?php

namespace App\Modules\Schedules\Policies;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Services\SchedulePresenter;

/** Everyone who sees projects reads every jadwal (owner, 2026-12-15); Project Managers and Directors set them. */
class SchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewProjects) || $user->hasPermission(Permission::ManageProjects);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageSchedules);
    }

    public function update(User $user, Schedule $schedule): bool
    {
        return $user->hasPermission(Permission::ManageSchedules);
    }

    public function delete(User $user, Schedule $schedule): bool
    {
        return $this->update($user, $schedule);
    }

    public function join(User $user, Schedule $schedule): bool
    {
        return SchedulePresenter::mayJoin($user->id, $this->create($user), $schedule->created_by, $schedule->people()->pluck('users.id')->map(fn ($id) => (int) $id)->all());
    }
}
