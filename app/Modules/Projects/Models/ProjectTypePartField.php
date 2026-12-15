<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One extra value a kind of sub project carries (docs/18 section 9.3): a number with a unit (duration in frames), a
 * short text, a choice from a list, or a yes/no. Values live in `sub_projects.field_values`, keyed by this id.
 */
class ProjectTypePartField extends Model
{
    public const TYPES = ['number', 'text', 'select', 'checkbox'];

    protected $fillable = [
        'part_id',
        'label',
        'type',
        'unit',
        'options',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'sort' => 'integer',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(ProjectTypePart::class, 'part_id');
    }
}
