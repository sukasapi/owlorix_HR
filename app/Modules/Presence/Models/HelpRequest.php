<?php

namespace App\Modules\Presence\Models;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Presence\Enums\HelpStatus;
use App\Modules\Projects\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Butuh bantuan": one sentence, with or without a task. At most one per person waits at a time. */
class HelpRequest extends Model
{
    /** A request nobody closed leaves the page after this long */
    public const VISIBLE_HOURS = 24;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['user_id', 'task_id', 'body', 'status', 'taken_by', 'taken_at', 'resolved_at', 'escalated_at', 'created_at'];

    protected function casts(): array
    {
        return [
            'status' => HelpStatus::class,
            'taken_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'escalated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** Open or being helped, and recent enough to still matter. */
    public function scopeWaiting(Builder $query, CarbonImmutable $now): void
    {
        $query->whereIn('status', [HelpStatus::Open, HelpStatus::Taken])
            ->where('created_at', '>=', Time::db($now->subHours(self::VISIBLE_HOURS)));
    }
}
