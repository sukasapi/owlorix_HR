<?php

namespace App\Modules\Schedules\Models;

use App\Modules\Schedules\Enums\RoomKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A room on Digital Studio: a name and the address it opens. One used by a jadwal cannot be deleted, only switched off. */
class MeetingRoom extends Model
{
    protected $fillable = ['name', 'kind', 'url', 'is_active'];

    protected function casts(): array
    {
        return [
            'kind' => RoomKind::class,
            'is_active' => 'boolean',
        ];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
