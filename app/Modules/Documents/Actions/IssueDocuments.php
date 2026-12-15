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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Issues one template to one or more people (docs/20 section 2). Nothing is issued while anyone lacks data. Numbers
 * are taken inside one transaction; the PDFs are made after it, and a PDF that fails is made on the first download.
 * A template set to one for all makes a single letter that lists everyone chosen (docs/20 section 12.8).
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
     * @param  ?string  $sender  for a letter for many people: the sending institution; empty takes it from Data magang
     * @return list<IssuedDocument>
     */
    public function __invoke(User $actor, DocumentTemplate $template, array $recipients, CarbonImmutable $issuedOn, ?string $sender = null): array
    {
        if (! $template->is_active) {
            throw ValidationException::withMessages(['template_id' => __('documents::messages.template_inactive')]);
        }

        $people = User::query()->whereIn('id', array_column($recipients, 'user_id'))->get()->keyBy('id');

        if ($template->one_for_all) {
            return $this->group($actor, $template, $recipients, $people, $issuedOn, $sender);
        }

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

        return $this->save($actor, $template, $plans, $issuedOn);
    }

    /**
     * One letter listing everyone, in the order chosen; the first of them is its recipient. The typed fields are
     * filled once, from the first row.
     *
     * @param  list<array{user_id: int, manual?: array<string, mixed>}>  $recipients
     * @param  Collection<int, User>  $people
     * @return list<IssuedDocument>
     */
    private function group(User $actor, DocumentTemplate $template, array $recipients, Collection $people, CarbonImmutable $issuedOn, ?string $sender): array
    {
        $members = array_map(fn (array $row) => ['person' => $people->get($row['user_id']), 'internship' => $this->values->internshipFor($people->get($row['user_id']))], $recipients);
        $manual = $this->values->manual($template->manualFields(), $recipients[0]['manual'] ?? []);
        $sender = trim((string) $sender) ?: $this->values->defaultSender($members);
        $check = $this->values->missingForGroup($template, $members, $manual, $sender, $issuedOn);
        $errors = [];

        foreach ($recipients as $i => $row) {
            $missing = $check['people'][$row['user_id']] ?? [];
            if ($missing !== []) {
                $errors["recipients.{$i}"] = __('documents::messages.missing.summary', [
                    'name' => $people->get($row['user_id'])->name,
                    'fields' => collect($missing)->pluck('label')->implode(', '),
                ]);
            }
        }

        $shared = collect($check['shared']);
        $differs = $shared->filter(fn ($m) => $m['where'] !== 'form' && $m['key'] !== 'people_fit');
        $general = [];

        if ($differs->isNotEmpty()) {
            $general[] = __('documents::messages.missing.differs_summary', ['fields' => $differs->pluck('field')->implode(', ')]);
        }
        if ($shared->contains('key', 'people_fit')) {
            $general[] = __('documents::messages.missing.people_fit_summary', ['count' => count($members)]);
        }
        if ($general !== []) {
            $errors['recipients'] = implode(' ', $general);
        }

        $typed = $shared->filter(fn ($m) => $m['where'] === 'form' && str_starts_with($m['key'], 'manual.'));
        if ($typed->isNotEmpty()) {
            $errors['manual'] = __('documents::messages.missing.fields', ['fields' => $typed->pluck('field')->implode(', ')]);
        }
        if ($shared->contains('key', 'internship.sender_institution')) {
            $errors['sender_institution'] = __('documents::messages.missing.sender');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->save($actor, $template, [[...$members[0], 'manual' => $manual, 'members' => $members, 'sender' => $sender]], $issuedOn);
    }

    /**
     * Numbers and rows in one transaction, then the PDFs.
     *
     * @param  list<array{person: User, internship: ?Internship, manual: array<string, string>, members?: list<array{person: User, internship: ?Internship}>, sender?: string}>  $plans
     * @return list<IssuedDocument>
     */
    private function save(User $actor, DocumentTemplate $template, array $plans, CarbonImmutable $issuedOn): array
    {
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

    /** @param  array{person: User, internship: ?Internship, manual: array<string, string>, members?: list<array{person: User, internship: ?Internship}>, sender?: string}  $plan */
    private function create(User $actor, DocumentTemplate $template, array $plan, CarbonImmutable $issuedOn): IssuedDocument
    {
        $year = (int) $issuedOn->format('Y');
        $sequence = $this->numbers->take($template->number_series, $year);
        $number = $this->numbers->format($template->number_format, $sequence, $template->number_series, $issuedOn);
        $members = $plan['members'] ?? [];
        $values = $members === []
            ? $this->values->forTemplate($template, $plan['person'], $plan['internship'], $plan['manual'], $number, $issuedOn)
            : $this->values->forGroup($template, $members, $plan['manual'], $number, $issuedOn, $plan['sender'] ?? '');

        $document = IssuedDocument::query()->create([
            'template_id' => $template->id,
            'recipient_id' => $plan['person']->id,
            'internship_id' => $plan['internship']?->id,
            'sender_institution' => $members === [] ? null : ($plan['sender'] ?? null),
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

        foreach ($members as $position => $member) {
            $document->people()->create(['user_id' => $member['person']->id, 'internship_id' => $member['internship']?->id, 'position' => $position]);
        }

        $this->auditor->record('document.issued', $document, null, [
            'number' => $number,
            'template_id' => $template->id,
            'title' => $template->name,
            'recipient_id' => $plan['person']->id,
            ...($members === [] ? [] : ['people' => array_map(fn (array $m) => $m['person']->id, $members), 'sender_institution' => $plan['sender'] ?? null]),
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
