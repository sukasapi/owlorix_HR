<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One kind of sub project in a project type (Aset, Shot) and the stages it goes through, in pipeline order. */
class ProjectTypePart extends Model
{
    protected $fillable = [
        'project_type_id',
        'name',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ProjectType::class, 'project_type_id');
    }

    /** Ordered like the pipeline: phase, then position inside the phase. */
    public function stages(): BelongsToMany
    {
        return $this->belongsToMany(PipelineStage::class, 'project_type_part_stages', 'part_id', 'stage_id')
            ->withPivot(['is_optional', 'client_review'])
            ->orderByRaw("FIELD(pipeline_stages.phase, 'pre_production', 'production', 'post_production')")
            ->orderBy('pipeline_stages.sort')
            ->orderBy('pipeline_stages.id');
    }

    /** Extra values each sub project of this kind carries, such as the duration of a shot. */
    public function fields(): HasMany
    {
        return $this->hasMany(ProjectTypePartField::class, 'part_id')->orderBy('sort')->orderBy('id');
    }

    /** Whether the client approves tasks of this stage after the lead (loaded stages only). */
    public function clientReviews(int $stageId): bool
    {
        return (bool) $this->stages->firstWhere('id', $stageId)?->pivot?->client_review;
    }

    public function subProjects(): HasMany
    {
        return $this->hasMany(SubProject::class, 'part_id');
    }

    /** @return list<int> */
    public function stageIds(): array
    {
        return $this->stages->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
