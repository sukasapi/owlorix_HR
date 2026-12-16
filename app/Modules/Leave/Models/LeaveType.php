<?php

namespace App\Modules\Leave\Models;

use App\Modules\Leave\Enums\LeaveKind;
use App\Modules\Shared\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of leave. Switched off instead of deleted, so old requests keep their type. */
class LeaveType extends Model
{
    protected $fillable = ['code', 'name', 'counts_against_quota', 'requires_note', 'is_active', 'sort'];

    protected $attributes = ['kind' => 'absence'];

    protected function casts(): array
    {
        return [
            'kind' => LeaveKind::class,
            'counts_against_quota' => 'boolean',
            'requires_note' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    public function isWorkLocation(): bool
    {
        return $this->kind === LeaveKind::WorkLocation;
    }

    /** Whether new requests may use this type. Working from home is switched on and off on Aturan. */
    public function isOffered(): bool
    {
        return $this->isWorkLocation()
            ? (bool) app(Settings::class)->get('attendance.wfh_enabled')
            : $this->is_active;
    }

    /** @return array{id: int, code: string, name: string, kind: string, counts_against_quota: bool, requires_note: bool, is_active: bool} */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'kind' => $this->kind->value,
            'counts_against_quota' => $this->counts_against_quota,
            'requires_note' => $this->requires_note,
            'is_active' => $this->isOffered(),
        ];
    }
}
