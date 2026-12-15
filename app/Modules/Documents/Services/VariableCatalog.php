<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Internship;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The variables a template can use, written `{{group.key}}` (docs/20 section 4.3), and their values for one
 * document. Values are plain text; the renderer escapes them. An empty value means the data is missing.
 */
class VariableCatalog
{
    /** Groups and keys in the order the editor lists them. Labels come from documents::variables. */
    public const KEYS = [
        'person' => ['name', 'nickname', 'honorific', 'employee_code', 'job_title', 'team', 'birth_place_date', 'address', 'email', 'phone'],
        'internship' => ['institution', 'sender_institution', 'program', 'student_number', 'division', 'starts_on', 'ends_on', 'period', 'duration', 'mentor_name', 'mentor_title', 'school_supervisor', 'request_letter_number'],
        'assessment' => ['average', 'grade'],
        'studio' => ['legal_name', 'name', 'address', 'city', 'phone', 'email', 'website'],
        'document' => ['number', 'title', 'issued_on', 'city_date'],
        'signer' => ['name', 'title'],
    ];

    /** Where a missing value is filled in, so the issue page can say where to go. */
    public const WHERE = [
        'person' => 'people',
        'internship' => 'interns',
        'assessment' => 'assessment',
        'studio' => 'settings',
        'document' => 'settings',
        'signer' => 'template',
        'manual' => 'form',
    ];

    /** Internal value with the scores for the score table; part of the hash, never offered in the editor. */
    public const SCORES = '_scores';

    /**
     * Internal value naming the letterhead image, so a new image makes stored PDFs again. Only present in image mode:
     * documents issued with the text letterhead keep the hash they were stored with.
     */
    public const LETTERHEAD = '_letterhead';

    /**
     * Internal value with the rows of a letter for many people (one per person: name, student number, and so on).
     * Only present for such a letter; a recipient list on a document for one person shows that person.
     */
    public const PEOPLE = '_people';

    /** The columns a recipient list can show, and the variable each is read from (the number column is always there). */
    public const PEOPLE_COLUMNS = [
        'name' => 'person.name',
        'student_number' => 'internship.student_number',
        'program' => 'internship.program',
        'institution' => 'internship.institution',
        'division' => 'internship.division',
        'period' => 'internship.period',
    ];

    public function __construct(private readonly DocumentSettings $settings) {}

    /**
     * @param  list<array{key: string, label: string, required: bool}>  $manualFields
     * @return list<array{group: string, label: string, items: list<array{key: string, label: string}>}>
     */
    public function definitions(array $manualFields = []): array
    {
        $groups = collect(self::KEYS)->map(fn (array $keys, string $group) => [
            'group' => $group,
            'label' => __("documents::variables.groups.{$group}"),
            'items' => collect($keys)->map(fn (string $key) => ['key' => "{$group}.{$key}", 'label' => __("documents::variables.{$group}.{$key}")])->all(),
        ])->values()->all();

        if ($manualFields !== []) {
            $groups[] = [
                'group' => 'manual',
                'label' => __('documents::variables.groups.manual'),
                'items' => collect($manualFields)->map(fn (array $field) => ['key' => 'manual.'.$field['key'], 'label' => $field['label']])->all(),
            ];
        }

        return $groups;
    }

    public function label(string $key, array $manualFields = []): string
    {
        [$group, $name] = array_pad(explode('.', $key, 2), 2, '');

        if ($group === 'manual') {
            return collect($manualFields)->firstWhere('key', $name)['label'] ?? $name;
        }

        $label = __("documents::variables.{$group}.{$name}");

        return is_string($label) && ! str_starts_with($label, 'documents::') ? $label : $key;
    }

    /** @return array<string, string> */
    public function values(DocumentContext $c): array
    {
        $locale = $c->locale;
        $person = $c->recipient;
        $internship = $c->internship;
        $scores = $internship?->scores() ?? [];
        $average = Grades::average($scores);
        $city = $this->settings->text('city');
        $issued = $this->date($c->issuedOn, $locale);

        $values = [
            'person.name' => (string) $person->name,
            'person.nickname' => (string) ($person->nickname ?? ''),
            'person.honorific' => $this->honorific($person->gender ?? null, $locale),
            'person.employee_code' => (string) ($person->employee_code ?? ''),
            'person.job_title' => (string) ($person->job_title ?? ''),
            'person.team' => (string) ($person->teams()->orderBy('name')->value('name') ?? ''),
            'person.birth_place_date' => $this->birth($person->birth_place, $person->birth_date, $locale),
            'person.address' => (string) ($person->address ?? ''),
            'person.email' => (string) ($person->email ?? ''),
            'person.phone' => (string) ($person->phone ?? ''),

            'internship.institution' => (string) ($internship?->institution ?? ''),
            'internship.sender_institution' => $c->senderInstitution ?? self::senderOf($internship),
            'internship.program' => (string) ($internship?->program ?? ''),
            'internship.student_number' => (string) ($internship?->student_number ?? ''),
            'internship.division' => $internship ? ((string) ($internship->division ?? '') ?: (string) ($person->teams()->orderBy('name')->value('name') ?? '')) : '',
            'internship.starts_on' => $internship?->starts_on ? $this->date($internship->starts_on, $locale) : '',
            'internship.ends_on' => $internship?->ends_on ? $this->date($internship->ends_on, $locale) : '',
            'internship.period' => $this->period($internship?->starts_on, $internship?->ends_on, $locale),
            'internship.duration' => $this->duration($internship?->starts_on, $internship?->ends_on, $locale),
            'internship.mentor_name' => (string) ($internship?->mentor?->name ?? ''),
            'internship.mentor_title' => (string) ($internship?->mentor?->job_title ?? ''),
            'internship.school_supervisor' => (string) ($internship?->school_supervisor ?? ''),
            'internship.request_letter_number' => (string) ($internship?->request_letter_number ?? ''),

            'assessment.average' => $average === null ? '' : $this->number($average, $locale),
            'assessment.grade' => Grades::grade($average, $locale),

            'studio.legal_name' => $this->settings->legalName(),
            'studio.name' => $this->settings->studioName(),
            'studio.address' => $this->settings->text('address'),
            'studio.city' => $city,
            'studio.phone' => $this->settings->text('phone'),
            'studio.email' => $this->settings->email(),
            'studio.website' => $this->settings->text('website'),

            'document.number' => $c->number,
            'document.title' => $c->title,
            'document.issued_on' => $issued,
            'document.city_date' => $city === '' ? '' : "{$city}, {$issued}",

            'signer.name' => trim((string) $c->signerName),
            'signer.title' => trim((string) $c->signerTitle),

            self::SCORES => json_encode($scores, JSON_UNESCAPED_UNICODE) ?: '[]',
        ];

        $letterhead = $this->settings->letterheadImage();
        if ($letterhead !== null) {
            $values[self::LETTERHEAD] = 'asset:'.$letterhead->id.':'.substr(md5($letterhead->path), 0, 12);
        }

        if ($c->people !== []) {
            $values[self::PEOPLE] = json_encode(array_map(fn (array $m) => $this->peopleRow($m['person'], $m['internship'], $locale), $c->people), JSON_UNESCAPED_UNICODE) ?: '[]';
        }

        foreach ($c->manual as $key => $value) {
            $values['manual.'.$key] = trim((string) $value);
        }

        return array_map(fn ($v) => trim((string) $v), $values);
    }

    /** One person's row in a recipient list, keyed like PEOPLE_COLUMNS. @return array<string, string> */
    public function peopleRow(User $person, ?Internship $internship, string $locale): array
    {
        return [
            'name' => trim((string) $person->name),
            'student_number' => trim((string) ($internship?->student_number ?? '')),
            'program' => trim((string) ($internship?->program ?? '')),
            'institution' => trim((string) ($internship?->institution ?? '')),
            'division' => $internship ? trim((string) ($internship->division ?? '') ?: (string) ($person->teams()->orderBy('name')->value('name') ?? '')) : '',
            'period' => $this->period($internship?->starts_on, $internship?->ends_on, $locale),
        ];
    }

    /** Who sent the intern, for the letter's address: the sending institution, or the campus when that is empty. */
    public static function senderOf(?Internship $internship): string
    {
        return trim((string) ($internship?->sender_institution ?? '')) ?: trim((string) ($internship?->institution ?? ''));
    }

    /**
     * Variables written in the layout's text, plus the ones its special elements read. Without `$people`, the columns
     * of recipient lists are left out: in a letter for many people those differ per person, everything else is shared.
     *
     * @return list<string>
     */
    public static function used(array $layout, bool $people = true): array
    {
        $keys = [];

        foreach ($layout['pages'] ?? [] as $page) {
            foreach ($page['elements'] ?? [] as $el) {
                $texts = match ($el['type'] ?? '') {
                    'text' => [$el['content'] ?? ''],
                    'rows' => collect($el['rows'] ?? [])->flatMap(fn ($row) => [$row['label'] ?? '', $row['value'] ?? ''])->all(),
                    default => [],
                };

                foreach ($texts as $text) {
                    preg_match_all('/\{\{\s*([a-z_]+\.[a-z0-9_]+)\s*\}\}/', (string) $text, $m);
                    array_push($keys, ...$m[1]);
                }

                match ($el['type'] ?? '') {
                    'letterhead' => $keys[] = 'studio.legal_name',
                    'signature' => array_push($keys, 'signer.name', 'signer.title', ...(($el['show_date'] ?? true) ? ['document.city_date'] : [])),
                    'assessment' => $keys[] = 'assessment.average',
                    'people' => $people ? array_push($keys, ...self::peopleKeys($el)) : null,
                    default => null,
                };
            }
        }

        return array_values(array_unique($keys));
    }

    /** Variables a recipient list reads: the name and its chosen columns. @return list<string> */
    public static function peopleKeys(array $el): array
    {
        $columns = ['name', ...array_values(array_intersect(array_keys(self::PEOPLE_COLUMNS), (array) ($el['columns'] ?? [])))];

        return array_values(array_unique(array_map(fn (string $c) => self::PEOPLE_COLUMNS[$c], $columns)));
    }

    /** Whether the layout has a recipient list. */
    public static function hasPeople(array $layout): bool
    {
        return collect($layout['pages'] ?? [])->flatMap(fn ($p) => $p['elements'] ?? [])->contains(fn ($el) => ($el['type'] ?? '') === 'people');
    }

    public function date(CarbonInterface $date, string $locale): string
    {
        return CarbonImmutable::parse($date->format('Y-m-d'))->locale($locale)->translatedFormat('j F Y');
    }

    private function number(float $value, string $locale): string
    {
        $text = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');

        return $locale === 'en' ? $text : str_replace('.', ',', $text);
    }

    private function honorific(?string $gender, string $locale): string
    {
        return match ($gender) {
            'male' => $locale === 'en' ? 'Mr.' : 'Saudara',
            'female' => $locale === 'en' ? 'Ms.' : 'Saudari',
            default => '',
        };
    }

    private function birth(?string $place, mixed $date, string $locale): string
    {
        if (blank($place) || blank($date)) {
            return '';
        }

        return trim($place).', '.$this->date(CarbonImmutable::parse($date), $locale);
    }

    private function period(?CarbonInterface $from, ?CarbonInterface $to, string $locale): string
    {
        if ($from === null || $to === null) {
            return '';
        }

        return $this->date($from, $locale).($locale === 'en' ? ' to ' : ' sampai ').$this->date($to, $locale);
    }

    /** Whole months and the days left, counting both the first and the last day. */
    private function duration(?CarbonInterface $from, ?CarbonInterface $to, string $locale): string
    {
        if ($from === null || $to === null || $to->lt($from)) {
            return '';
        }

        $start = CarbonImmutable::parse($from->format('Y-m-d'));
        $end = CarbonImmutable::parse($to->format('Y-m-d'))->addDay();
        $months = (int) $start->diffInMonths($end);
        $days = (int) $start->addMonths($months)->diffInDays($end);

        $parts = [];
        if ($months > 0) {
            $parts[] = $locale === 'en' ? $months.' '.($months === 1 ? 'month' : 'months') : "{$months} bulan";
        }
        if ($days > 0 || $parts === []) {
            $parts[] = $locale === 'en' ? $days.' '.($days === 1 ? 'day' : 'days') : "{$days} hari";
        }

        return implode(' ', $parts);
    }
}
