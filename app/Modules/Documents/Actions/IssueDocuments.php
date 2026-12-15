<?php

namespace App\Modules\Documents\Actions;

use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Documents\Services\DocumentValues;
use App\Modules\Documents\Services\LetterNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Issues one template to one or more people (docs/20 section 2). Nothing is issued while anyone lacks data. Numbers
 * are taken inside one transaction; the PDFs are made after it, and a PDF that fails is made on the first download.
 */
class IssueDocuments
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly DocumentValues $values,
        private readonly LetterNumber $numbers,
        private readonly DocumentFiles $files,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  list<array{user_id: int, manual?: array<string, mixed>}>  $recipients
     * @return list<IssuedDocument>
     */
    public function __invoke(User $actor, DocumentTemplate $template, array $recipients, CarbonImmutable $issuedOn): array
    {
        if (! $template->is_active) {
            throw ValidationException::withMessages(['template_id' => __('documents::messages.template_inactive')]);
        }

        $people = User::query()->whereIn('id', array_column($recipients, 'user_id'))->get()->keyBy('id');
        $plans = [];
        $errors = [];

        foreach ($recipients as $i => $row) {
            $person = $people->get($row['user_id']);
            $internship = $this->values->internshipFor($person);
            $manual = $this->values->manual($template->manualFields(), $row['manual'] ?? []);
            $preview = $this->values->forTemplate($template, $person, $internship, $manual, '-', $issuedOn);
            $missing = $this->values->missing($template, $preview, $internship);

            if ($missing !== []) {
                $errors["recipients.{$i}"] = __('documents::messages.missing.summary', [
                    'name' => $person->name,
                    'fields' => collect($missing)->pluck('label')->implode(', '),
                ]);
            }

            $plans[] = compact('person', 'internship', 'manual');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $documents = DB::transaction(fn () => array_map(fn (array $plan) => $this->create($actor, $template, $plan, $issuedOn), $plans));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'issued_documents_number_unique')) {
                throw ValidationException::withMessages(['template_id' => __('documents::messages.number_taken')]);
            }
            throw $e;
        }

        foreach ($documents as $document) {
            try {
                $this->files->store($document, $document->values);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $documents;
    }

    /** @param  array{person: User, internship: ?Internship, manual: array<string, string>}  $plan */
    private function create(User $actor, DocumentTemplate $template, array $plan, CarbonImmutable $issuedOn): IssuedDocument
    {
        $year = (int) $issuedOn->format('Y');
        $sequence = $this->numbers->take($template->number_series, $year);
        $number = $this->numbers->format($template->number_format, $sequence, $template->number_series, $issuedOn);
        $values = $this->values->forTemplate($template, $plan['person'], $plan['internship'], $plan['manual'], $number, $issuedOn);

        $document = IssuedDocument::query()->create([
            'template_id' => $template->id,
            'recipient_id' => $plan['person']->id,
            'internship_id' => $plan['internship']?->id,
            'title' => $template->name,
            'number' => $number,
            'series' => $template->number_series,
            'year' => $year,
            'sequence' => $sequence,
            'issued_on' => $issuedOn->format('Y-m-d'),
            'kind' => $template->kind,
            'locale' => $template->locale,
            'paper' => $template->paper,
            'orientation' => $template->orientation,
            'layout' => $template->layout,
            'signer_name' => $template->signer_name,
            'signer_title' => $template->signer_title,
            'manual_values' => $plan['manual'],
            'values' => $values,
            'values_hash' => DocumentValues::hash($values),
            'verify_code' => $this->code(),
            'status' => 'issued',
            'issued_by' => $actor->id,
        ]);

        $this->auditor->record('document.issued', $document, null, [
            'number' => $number,
            'template_id' => $template->id,
            'title' => $template->name,
            'recipient_id' => $plan['person']->id,
            'issued_on' => $issuedOn->format('Y-m-d'),
        ]);

        return $document;
    }

    private function code(): string
    {
        do {
            $code = collect(range(1, 16))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->implode('');
        } while (IssuedDocument::query()->where('verify_code', $code)->exists());

        return $code;
    }
}
