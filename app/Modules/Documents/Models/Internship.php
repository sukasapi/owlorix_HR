<?php

namespace App\Modules\Documents\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One internship period of a person (docs/20). A person can have more than one; the latest by start date is the one
 * the Pemagang page edits, and an issued document keeps the id of the one it was made from.
 */
class Internship extends Model
{
    protected $fillable = [
        'user_id', 'institution', 'sender_institution', 'program', 'student_number', 'division', 'starts_on', 'ends_on', 'mentor_id',
        'school_supervisor', 'request_letter_number', 'assessment', 'assessed_by', 'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'assessment' => 'array',
            'assessed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return list<array{aspect: string, score: int}> */
    public function scores(): array
    {
        return collect($this->assessment ?? [])
            ->filter(fn ($row) => is_array($row) && isset($row['aspect'], $row['score']))
            ->map(fn (array $row) => ['aspect' => (string) $row['aspect'], 'score' => (int) $row['score']])
            ->values()
            ->all();
    }

    /** The latest internship of each person, by start date then id. */
    public static function latestFor(int $userId): ?self
    {
        return self::query()->where('user_id', $userId)->orderByDesc('starts_on')->orderByDesc('id')->first();
    }
}
