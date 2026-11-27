<?php

namespace App\Modules\Projects\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\ProjectStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A part of a project (episode, shot, asset group) with its own lead and tasks; its kind comes from the project type. */
class SubProject extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'project_id',
        'part_id',
        'group_name',
        'name',
        'description',
        'field_values',
        'status',
        'lead_user_id',
        'due_date',
        'budget_minutes',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'due_date' => 'date:Y-m-d',
            'budget_minutes' => 'integer',
            'part_id' => 'integer',
            'field_values' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** The kind of sub project (Aset, Shot) from the project type; null for untyped ones (docs/18). */
    public function part(): BelongsTo
    {
        return $this->belongsTo(ProjectTypePart::class, 'part_id');
    }

    /**
     * Stages a task here may use: the kind's stages, or null when the sub project has no kind or its kind has no
     * stages (any stage, or none, is allowed then).
     *
     * @return list<int>|null
     */
    public function allowedStageIds(): ?array
    {
        $ids = $this->part?->stageIds() ?? [];

        return $ids === [] ? null : $ids;
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_user_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
