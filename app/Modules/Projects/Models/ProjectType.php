<?php

namespace App\Modules\Projects\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of project (Serial animasi, Iklan, Desain/web, Internal). It lists the kinds of sub project a project of this
 * type is made of and the stages each one goes through (docs/18).
 */
class ProjectType extends Model
{
    protected $fillable = [
        'name',
        'description',
        'is_active',
        'sort',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** Kinds of sub project, in the order the type lists them. */
    public function parts(): HasMany
    {
        return $this->hasMany(ProjectTypePart::class)->orderBy('sort')->orderBy('id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('name')->orderBy('id');
    }
}
