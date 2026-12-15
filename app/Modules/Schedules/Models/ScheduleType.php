<?php

namespace App\Modules\Schedules\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of jadwal, set by Superadmin (docs/21): whether entries of this kind have a time of day, and whether they
 * may run over several days. A kind in use cannot be deleted, only switched off.
 */
class ScheduleType extends Model
{
    protected $fillable = [
        'name',
        'uses_time',
        'multi_day',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'uses_time' => 'boolean',
            'multi_day' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /** @return array{id: int, name: string, uses_time: bool, multi_day: bool, is_active: bool} */
    public function toOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'uses_time' => $this->uses_time,
            'multi_day' => $this->multi_day,
            'is_active' => $this->is_active,
        ];
    }
}
