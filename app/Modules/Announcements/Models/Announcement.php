<?php

namespace App\Modules\Announcements\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One announcement for everyone in the studio. `expires_on` is the last studio date it counts as current. Read marks
 * are only asked for while it is important and current, and only for the latest `revision`.
 */
class Announcement extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['title', 'body', 'important', 'revision', 'published_at', 'edited_at', 'expires_on', 'created_by'];

    protected function casts(): array
    {
        return [
            'important' => 'boolean',
            'revision' => 'integer',
            'published_at' => 'immutable_datetime',
            'edited_at' => 'immutable_datetime',
            'expires_on' => 'date:Y-m-d',
        ];
    }

    /** The name stays on the announcement after the author's account is removed. */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    public function isCurrent(string $today): bool
    {
        return $this->expires_on === null || $this->expires_on->toDateString() >= $today;
    }

    /** @param  string  $today  studio date (Y-m-d) */
    public function scopeCurrent(Builder $query, string $today): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', $today));
    }

    /** @param  string  $today  studio date (Y-m-d) */
    public function scopeOver(Builder $query, string $today): void
    {
        $query->where('expires_on', '<', $today);
    }

    /** Important ones this person has not marked as read since people were last asked; never their own. */
    public function scopeWaitingFor(Builder $query, User $user, string $today): void
    {
        $query->current($today)
            ->where('important', true)
            ->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))
            ->whereDoesntHave('reads', fn (Builder $q) => $q
                ->where('user_id', $user->id)
                ->whereColumn('announcement_reads.revision', '>=', 'announcements.revision'));
    }
}
