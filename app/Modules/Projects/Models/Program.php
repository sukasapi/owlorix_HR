<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Related projects under one name, such as the episodes of one series or the jobs of one client (docs/18 section 9). */
class Program extends Model
{
    protected $fillable = [
        'name',
        'description',
        'created_by',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
