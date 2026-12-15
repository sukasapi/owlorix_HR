<?php

namespace App\Modules\Documents\Actions;

use App\Modules\Documents\Models\Internship;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Support\Facades\DB;

/** Creates the person's internship record or updates their latest one (Dokumen > Pemagang, docs/20 section 3). */
class SaveInternship
{
    private const FIELDS = ['institution', 'sender_institution', 'program', 'student_number', 'division', 'starts_on', 'ends_on', 'mentor_id', 'school_supervisor', 'request_letter_number'];

    public function __construct(private readonly Auditor $auditor) {}

    /** @param  array<string, mixed>  $data */
    public function __invoke(User $person, array $data): Internship
    {
        return DB::transaction(function () use ($person, $data) {
            $internship = Internship::query()->where('user_id', $person->id)->orderByDesc('starts_on')->orderByDesc('id')->lockForUpdate()->first();
            $clean = collect(self::FIELDS)->mapWithKeys(fn (string $key) => [$key => filled($data[$key] ?? null) ? (is_string($data[$key]) ? trim($data[$key]) : $data[$key]) : null])->all();

            if ($internship === null) {
                $internship = Internship::query()->create(['user_id' => $person->id, ...$clean]);
                $this->auditor->record('internship.created', $person, null, $this->snapshot($internship));

                return $internship;
            }

            $before = $this->snapshot($internship);
            $internship->fill($clean)->save();
            $after = $this->snapshot($internship);
            $changed = collect($after)->filter(fn ($value, $key) => $before[$key] !== $value)->keys();

            if ($changed->isNotEmpty()) {
                $this->auditor->record('internship.updated', $person, $changed->mapWithKeys(fn ($k) => [$k => $before[$k]])->all(), $changed->mapWithKeys(fn ($k) => [$k => $after[$k]])->all());
            }

            return $internship;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(Internship $internship): array
    {
        return [
            'institution' => $internship->institution,
            'sender_institution' => $internship->sender_institution,
            'program' => $internship->program,
            'student_number' => $internship->student_number,
            'division' => $internship->division,
            'starts_on' => $internship->starts_on?->format('Y-m-d'),
            'ends_on' => $internship->ends_on?->format('Y-m-d'),
            'mentor_id' => $internship->mentor_id,
            'school_supervisor' => $internship->school_supervisor,
            'request_letter_number' => $internship->request_letter_number,
        ];
    }
}
