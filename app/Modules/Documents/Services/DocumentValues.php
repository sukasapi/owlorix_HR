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
    public function __construct(private readonly VariableCatalog $catalog, private readonly DocumentSettings $settings) {}

    /** @param  array<string, string>  $manual */
    public function forTemplate(DocumentTemplate $template, User $recipient, ?Internship $internship, array $manual, string $number, CarbonImmutable $issuedOn): array
    {
        return $this->catalog->values(new DocumentContext(
            $recipient, $internship, $template->locale, $template->name, $number, $issuedOn,
            $template->signer_name, $template->signer_title, $this->manual($template->manualFields(), $manual),
        ));
    }

    /** Values read again from People, the internship, and settings; number, date, and signer stay as issued. */
    public function forIssued(IssuedDocument $document): array
    {
        $document->loadMissing('recipient', 'internship.mentor');

        return $this->catalog->values(new DocumentContext(
            $document->recipient, $document->internship, $document->locale, $document->title, $document->number,
            CarbonImmutable::parse($document->issued_on->format('Y-m-d')), $document->signer_name, $document->signer_title,
            array_map('strval', $document->manual_values ?? []),
        ));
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
