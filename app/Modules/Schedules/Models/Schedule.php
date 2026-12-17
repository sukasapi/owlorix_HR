<?php

namespace App\Modules\Schedules\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One jadwal (docs/21): an event or a period on the studio calendar, with or without a project. `starts_on` and
 * `ends_on` are studio dates and always set; `starts_at` and `ends_at` are UTC and only set for kinds with a time.
 * The people are its PIC; an entry without people is for everyone. It takes place in a room, at its own link, or neither.
 */
class Schedule extends Model
{
    protected $fillable = [
        'schedule_type_id',
        'project_id',
        'title',
        'starts_on',
        'ends_on',
        'starts_at',
        'ends_at',
        'note',
        'meeting_room_id',
        'meeting_url',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ScheduleType::class, 'schedule_type_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(MeetingRoom::class, 'meeting_room_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'schedule_people');
    }

    /** Entries that touch at least one day of [from, until], both studio dates (Y-m-d). */
    public function scopeOverlapping(Builder $query, string $from, string $until): void
    {
        $query->where('starts_on', '<=', $until)->where('ends_on', '>=', $from);
    }
}
