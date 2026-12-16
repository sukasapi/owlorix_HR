<?php

namespace App\Modules\Announcements\Policies;

use App\Modules\Announcements\Models\Announcement;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;

/** Everyone who opens Digital Studio reads every announcement; whoever holds the permission writes and changes them. */
class AnnouncementPolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageAnnouncements);
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->create($user);
    }
}
