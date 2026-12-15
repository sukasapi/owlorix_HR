<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Identity\Models\User;

/** What the Documents pages send to the browser. */
class Presenter
{
    /** @return array{id: int, name: string, initials: string, photo_url: ?string} */
    public static function person(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'initials' => $user->initials(), 'photo_url' => $user->photoUrl()];
    }

    /** @return array<string, mixed> */
    public static function document(IssuedDocument $document): array
    {
        return [
            'id' => $document->id,
            'number' => $document->number,
            'title' => $document->title,
            'kind' => $document->kind->value,
            'issued_on' => $document->issued_on->format('Y-m-d'),
            'status' => $document->status->value,
            'revoked_at' => $document->revoked_at?->toIso8601String(),
            'revoke_reason' => $document->revoke_reason,
            'recipient' => $document->recipient ? self::person($document->recipient) : null,
            // Everyone a letter for many people lists, in order; empty for a document for one person
            'people' => $document->relationLoaded('people') && $document->people->count() > 1
                ? $document->people->map(fn ($p) => self::person($p->user))->values()->all()
                : [],
            'sender_institution' => $document->sender_institution,
            'issuer_name' => $document->issuer?->name,
            'verify_url' => $document->verifyUrl(),
            'pdf_url' => route('documents.download', $document, absolute: false),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function internship(?Internship $internship, string $locale): ?array
    {
        if ($internship === null) {
            return null;
        }

        $scores = $internship->scores();
        $average = Grades::average($scores);

        return [
            'id' => $internship->id,
            'institution' => $internship->institution,
            'sender_institution' => $internship->sender_institution,
            'program' => $internship->program,
            'student_number' => $internship->student_number,
            'division' => $internship->division,
            'starts_on' => $internship->starts_on?->format('Y-m-d'),
            'ends_on' => $internship->ends_on?->format('Y-m-d'),
            'mentor_id' => $internship->mentor_id,
            'mentor_name' => $internship->mentor?->name,
            'school_supervisor' => $internship->school_supervisor,
            'request_letter_number' => $internship->request_letter_number,
            'scores' => $scores,
            'average' => $average,
            'grade' => Grades::grade($average, $locale),
            'assessed_at' => $internship->assessed_at?->toIso8601String(),
        ];
    }
}
