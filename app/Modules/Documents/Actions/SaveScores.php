<?php

namespace App\Modules\Documents\Actions;

use App\Modules\Documents\Models\Internship;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;

/** Scores 0 to 100 per aspect on the latest internship (docs/20 section 3); an empty list clears them. */
class SaveScores
{
    public function __construct(private readonly Auditor $auditor) {}

    /** @param  list<array{aspect: string, score: int}>  $scores */
    public function __invoke(User $actor, Internship $internship, array $scores): Internship
    {
        $before = $internship->scores();
        $scores = array_values(array_map(fn (array $s) => ['aspect' => trim($s['aspect']), 'score' => (int) $s['score']], $scores));

        $internship->forceFill([
            'assessment' => $scores === [] ? null : $scores,
            'assessed_by' => $scores === [] ? null : $actor->id,
            'assessed_at' => $scores === [] ? null : now(),
        ])->save();

        if ($before !== $scores) {
            $this->auditor->record('internship.assessed', $internship->user, ['scores' => $before], ['scores' => $scores]);
        }

        return $internship;
    }
}
