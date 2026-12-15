<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Enums\AssessmentMode;
use App\Modules\Documents\Enums\Audience;
use App\Modules\Documents\Enums\TemplateKind;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;

/** Values of a document and the data it still lacks before it can be issued (docs/20 section 2). */
class DocumentValues
{
    public function __construct(
        private readonly VariableCatalog $catalog,
        private readonly DocumentSettings $settings,
        private readonly DocumentPdf $pdf,
    ) {}

    /** @param  array<string, string>  $manual */
    public function forTemplate(DocumentTemplate $template, User $recipient, ?Internship $internship, array $manual, string $number, CarbonImmutable $issuedOn): array
    {
        return $this->catalog->values(new DocumentContext(
            $recipient, $internship, $template->locale, $template->name, $number, $issuedOn,
            $template->signer_name, $template->signer_title, $this->manual($template->manualFields(), $manual),
        ));
    }

    /**
     * Values of one letter for many people (docs/20 section 12.8): the shared values from the first of them, a row
     * per person for the recipient list, and the sending institution as typed on the issue page.
     *
     * @param  list<array{person: User, internship: ?Internship}>  $members
     * @param  array<string, string>  $manual
     */
    public function forGroup(DocumentTemplate $template, array $members, array $manual, string $number, CarbonImmutable $issuedOn, string $sender): array
    {
        return $this->catalog->values(new DocumentContext(
            $members[0]['person'], $members[0]['internship'], $template->locale, $template->name, $number, $issuedOn,
            $template->signer_name, $template->signer_title, $this->manual($template->manualFields(), $manual), $sender, $members,
        ));
    }

    /** Values read again from People, the internship, and settings; number, date, signer, and sender stay as issued. */
    public function forIssued(IssuedDocument $document): array
    {
        $document->loadMissing('recipient', 'internship.mentor', 'people.user', 'people.internship.mentor');
        $members = $document->people->map(fn ($p) => ['person' => $p->user, 'internship' => $p->internship])->values()->all();

        return $this->catalog->values(new DocumentContext(
            $document->recipient, $document->internship, $document->locale, $document->title, $document->number,
            CarbonImmutable::parse($document->issued_on->format('Y-m-d')), $document->signer_name, $document->signer_title,
            array_map('strval', $document->manual_values ?? []),
            $members === [] ? null : (string) $document->sender_institution, $members,
        ));
    }

    /**
     * What blocks one letter for all of them: what each person lacks, the values the letter shares that differ
     * between them, typed fields and the sending institution left empty, and a list too long for its box.
     *
     * @param  list<array{person: User, internship: ?Internship}>  $members
     * @param  array<string, string>  $manual
     * @return array{people: array<int, list<array{key: string, label: string, where: string}>>, shared: list<array{key: string, label: string, where: string, field: string}>}
     */
    public function missingForGroup(DocumentTemplate $template, array $members, array $manual, string $sender, CarbonImmutable $issuedOn): array
    {
        $fields = $template->manualFields();
        $sharedKeys = collect(VariableCatalog::used($template->layout, false))
            ->filter(fn (string $key) => in_array(explode('.', $key)[0], ['person', 'internship', 'assessment'], true))
            ->reject(fn (string $key) => $key === 'internship.sender_institution');
        $people = [];
        $seen = [];

        foreach ($members as $m) {
            $values = $this->forTemplate($template, $m['person'], $m['internship'], $manual, '-', $issuedOn);
            $people[$m['person']->id] = array_values(array_filter(
                $this->missing($template, $values, $m['internship']),
                fn (array $item) => $item['where'] !== 'form' && $item['key'] !== 'internship.sender_institution',
            ));

            foreach ($sharedKeys as $key) {
                if (($values[$key] ?? '') !== '') {
                    $seen[$key][$values[$key]] = true;
                }
            }
        }

        $shared = [];
        foreach ($seen as $key => $distinct) {
            if (count($distinct) > 1) {
                $field = $this->catalog->label($key, $fields);
                $shared[] = ['key' => $key, 'label' => __('documents::messages.missing.differs', ['field' => $field]), 'where' => VariableCatalog::WHERE[explode('.', $key)[0]] ?? 'interns', 'field' => $field];
            }
        }

        foreach ($fields as $field) {
            if ($field['required'] && trim((string) ($manual[$field['key']] ?? '')) === '') {
                $shared[] = ['key' => 'manual.'.$field['key'], 'label' => $field['label'], 'where' => 'form', 'field' => $field['label']];
            }
        }

        if (trim($sender) === '' && in_array('internship.sender_institution', VariableCatalog::used($template->layout), true)) {
            $shared[] = ['key' => 'internship.sender_institution', 'label' => __('documents::messages.missing.sender'), 'where' => 'form', 'field' => $this->catalog->label('internship.sender_institution')];
        }

        if (! $this->peopleFit($template, $members)) {
            $shared[] = ['key' => 'people_fit', 'label' => __('documents::messages.missing.people_fit', ['count' => count($members)]), 'where' => 'template', 'field' => ''];
        }

        return ['people' => $people, 'shared' => $shared];
    }

    /** Whether every recipient list in the template holds these people. @param  list<array{person: User, internship: ?Internship}>  $members */
    public function peopleFit(DocumentTemplate $template, array $members): bool
    {
        $lists = collect($template->layout['pages'] ?? [])->flatMap(fn ($p) => $p['elements'] ?? [])
            ->filter(fn ($el) => ($el['type'] ?? '') === 'people' && ! ($el['hidden'] ?? false));

        if ($lists->isEmpty() || $members === []) {
            return true;
        }

        $rows = array_map(fn (array $m) => $this->catalog->peopleRow($m['person'], $m['internship'], $template->locale), $members);
        $labels = PeopleTable::labels($template->locale);
        $measure = $this->pdf->measurer();

        return $lists->every(fn (array $el) => PeopleTable::plan($el, $rows, $labels, $measure)['fits']);
    }

    /** The sending institution a letter for these people starts with: the first one filled in. @param  list<array{person: User, internship: ?Internship}>  $members */
    public function defaultSender(array $members): string
    {
        foreach ($members as $m) {
            if (($sender = VariableCatalog::senderOf($m['internship'])) !== '') {
                return $sender;
            }
        }

        return '';
    }

    /** The internship a document for this person is made from: the latest one. */
    public function internshipFor(User $recipient): ?Internship
    {
        return Internship::latestFor($recipient->id)?->load('mentor');
    }

    /**
     * What is still missing for this template and person, each with where to fill it in.
     *
     * @param  array<string, string>  $values
     * @return list<array{key: string, label: string, where: string}>
     */
    public function missing(DocumentTemplate $template, array $values, ?Internship $internship): array
    {
        $fields = $template->manualFields();
        $missing = [];
        $internTemplate = $template->audience === Audience::Intern;

        if ($internTemplate && $internship === null) {
            $missing['internship'] = ['key' => 'internship', 'label' => __('documents::messages.missing.internship'), 'where' => 'interns'];
        }

        foreach (VariableCatalog::used($template->layout) as $key) {
            $group = explode('.', $key)[0];

            if (($values[$key] ?? '') !== '' || ($group === 'internship' && isset($missing['internship'])) || $key === 'document.number') {
                continue;
            }

            if ($group === 'manual' && ! collect($fields)->contains('key', substr($key, 7))) {
                continue;
            }

            $missing[$key] = ['key' => $key, 'label' => $this->catalog->label($key, $fields), 'where' => VariableCatalog::WHERE[$group] ?? 'template'];
        }

        foreach ($fields as $field) {
            if ($field['required'] && ($values['manual.'.$field['key']] ?? '') === '') {
                $missing['manual.'.$field['key']] = ['key' => 'manual.'.$field['key'], 'label' => $field['label'], 'where' => 'form'];
            }
        }

        $scoresRequired = $this->settings->assessmentMode() === AssessmentMode::Required
            && $internTemplate && $template->kind === TemplateKind::Certificate;

        if ($scoresRequired && $internship !== null && $internship->scores() === [] && ! isset($missing['assessment.average'])) {
            $missing['assessment.average'] = ['key' => 'assessment.average', 'label' => __('documents::messages.missing.assessment'), 'where' => 'assessment'];
        }

        return array_values($missing);
    }

    /**
     * Only the template's own fields, trimmed.
     *
     * @param  list<array{key: string, label: string, required: bool}>  $fields
     * @param  array<string, mixed>  $manual
     * @return array<string, string>
     */
    public function manual(array $fields, array $manual): array
    {
        return collect($fields)->mapWithKeys(fn (array $f) => [$f['key'] => trim((string) ($manual[$f['key']] ?? ''))])->all();
    }

    /** @param  array<string, string>  $values */
    public static function hash(array $values): string
    {
        ksort($values);

        return hash('sha256', (string) json_encode($values, JSON_UNESCAPED_UNICODE));
    }
}
