<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Enums\Audience;
use App\Modules\Documents\Enums\Orientation;
use App\Modules\Documents\Enums\Paper;
use App\Modules\Documents\Enums\TemplateKind;
use App\Modules\Documents\Models\DocumentAsset;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Services\DocumentPdf;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\DocumentValues;
use App\Modules\Documents\Services\Fonts;
use App\Modules\Documents\Services\LayoutRules;
use App\Modules\Documents\Services\LetterNumber;
use App\Modules\Documents\Services\VariableCatalog;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;
use App\Modules\Shared\Branding\Branding;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan > Dokumen > Template dokumen: the list and the drag-and-drop editor (docs/20 section 4). */
class TemplatesController extends Controller
{
    private const META = ['name', 'kind', 'audience', 'paper', 'orientation', 'locale', 'number_series', 'number_format', 'signer_name', 'signer_title', 'manual_fields', 'one_for_all'];

    public function index(): Response
    {
        return Inertia::render('admin/documents/Templates', [
            'templates' => DocumentTemplate::query()->withCount(['issued' => fn ($q) => $q->where('status', 'issued')])->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (DocumentTemplate $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'kind' => $t->kind->value,
                    'audience' => $t->audience->value,
                    'paper' => $t->paper->value,
                    'orientation' => $t->orientation->value,
                    'is_active' => $t->is_active,
                    'one_for_all' => $t->one_for_all,
                    'issued_count' => $t->issued_count,
                    'signer_ready' => filled($t->signer_name) && filled($t->signer_title),
                    'updated_at' => $t->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request, Auditor $auditor): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::enum(TemplateKind::class)],
            'audience' => ['required', Rule::enum(Audience::class)],
            'paper' => ['required', Rule::enum(Paper::class)],
            'orientation' => ['required', Rule::enum(Orientation::class)],
        ]);

        $template = DocumentTemplate::query()->create([
            ...$data,
            'name' => trim($data['name']),
            'locale' => 'id',
            'layout' => LayoutRules::clean([]),
            'number_series' => $this->series($data['name']),
            'number_format' => LetterNumber::DEFAULT_FORMAT,
            'manual_fields' => [],
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $auditor->record('document_template.created', $template, null, ['name' => $template->name]);

        return redirect()->route('documents.templates.edit', $template);
    }

    public function edit(Request $request, DocumentTemplate $template, VariableCatalog $catalog, DocumentSettings $settings, LetterNumber $numbers, Branding $branding): Response
    {
        $logo = $settings->logoFile();
        $logoSize = is_file($logo) ? @getimagesize($logo) : false;
        $year = (int) now(config('owlorix.display_timezone'))->format('Y');

        return Inertia::render('admin/documents/Editor', [
            'template' => [
                ...$this->present($template),
                'layout' => $template->layout,
                'issued_count' => $template->issued()->count(),
            ],
            'paper_sizes' => collect(Paper::cases())->mapWithKeys(fn (Paper $p) => [$p->value => $p->size()]),
            'fonts' => Fonts::forClient(),
            'variables' => $catalog->definitions(),
            'assets' => DocumentAsset::query()->orderByDesc('id')->get()->map(fn (DocumentAsset $a) => $a->toClient()),
            'logo' => ['url' => $branding->logoUrl(), 'width' => $logoSize ? (int) $logoSize[0] : 1, 'height' => $logoSize ? (int) $logoSize[1] : 1],
            'letterhead' => [
                'legal_name' => $settings->legalName(),
                'address' => $settings->text('address'),
                'phone' => $settings->text('phone'),
                'email' => $settings->email(),
                'website' => $settings->text('website'),
                // A finished letterhead image prints in place of the text (Pengaturan dokumen)
                'image' => $settings->letterheadImage()?->toClient(),
            ],
            'org_code' => $settings->text('org_code'),
            'next_number' => $numbers->peek($template->number_series, $year),
            'people' => User::query()->where('status', '!=', 'suspended')->orderByRaw('employment_type = ? desc', [EmploymentType::Intern->value])->orderBy('name')
                ->get(['id', 'name', 'employment_type'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'is_intern' => $u->employment_type === EmploymentType::Intern]),
            'limits' => ['pages' => LayoutRules::MAX_PAGES, 'elements' => LayoutRules::MAX_ELEMENTS],
        ]);
    }

    public function update(Request $request, DocumentTemplate $template, Auditor $auditor): RedirectResponse
    {
        foreach (['name', 'number_series', 'number_format', 'signer_name', 'signer_title'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => trim($request->input($key))]);
            }
        }
        $request->merge(['number_series' => Str::upper((string) $request->input('number_series'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::enum(TemplateKind::class)],
            'audience' => ['required', Rule::enum(Audience::class)],
            'paper' => ['required', Rule::enum(Paper::class)],
            'orientation' => ['required', Rule::enum(Orientation::class)],
            'locale' => ['required', 'in:id,en'],
            'number_series' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9-]*$/'],
            'number_format' => ['required', 'string', 'max:120', fn ($attr, $value, $fail) => LetterNumber::valid((string) $value) ? null : $fail(__('documents::messages.number_format'))],
            'signer_name' => ['nullable', 'string', 'max:120'],
            'signer_title' => ['nullable', 'string', 'max:120'],
            'manual_fields' => ['present', 'array', 'max:10'],
            'manual_fields.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z][a-z0-9_]{0,29}$/'],
            'manual_fields.*.label' => ['required', 'string', 'max:60'],
            'manual_fields.*.required' => ['boolean'],
            'one_for_all' => ['boolean'],
            'layout' => ['required', 'array'],
        ], [
            'number_series.regex' => __('documents::messages.series_format'),
            'manual_fields.*.key.regex' => __('documents::messages.field_key_format'),
            'manual_fields.*.key.distinct' => __('documents::messages.field_key_distinct'),
        ]);

        $data['manual_fields'] = array_map(fn ($f) => ['key' => $f['key'], 'label' => trim($f['label']), 'required' => (bool) ($f['required'] ?? true)], $data['manual_fields']);
        $data['layout'] = LayoutRules::clean($data['layout']);

        $before = $template->only([...self::META, 'layout']);
        $template->fill([...$data, 'updated_by' => $request->user()->id]);
        $dirty = array_keys($template->getDirty());
        $template->save();

        $changed = array_values(array_diff(array_intersect($dirty, [...self::META, 'layout']), ['updated_by']));
        if ($changed !== []) {
            $summary = fn (array $values) => collect($changed)->mapWithKeys(fn ($key) => [$key => $key === 'layout'
                ? ['pages' => count($values['layout']['pages'] ?? []), 'elements' => collect($values['layout']['pages'] ?? [])->sum(fn ($p) => count($p['elements'] ?? []))]
                : ($values[$key] instanceof \BackedEnum ? $values[$key]->value : $values[$key])])->all();
            $auditor->record('document_template.updated', $template, $summary($before), $summary($template->only([...self::META, 'layout'])));
        }

        return back()->with('status', __('documents::messages.template_saved'));
    }

    public function duplicate(Request $request, DocumentTemplate $template, Auditor $auditor): RedirectResponse
    {
        $copy = $template->replicate(['created_by', 'updated_by']);
        $copy->name = Str::limit($template->name.' '.__('documents::messages.copy_suffix'), 120, '');
        $copy->is_active = true;
        $copy->created_by = $request->user()->id;
        $copy->updated_by = $request->user()->id;
        $copy->save();

        $auditor->record('document_template.created', $copy, null, ['name' => $copy->name, 'copied_from' => $template->id]);

        return redirect()->route('documents.templates.edit', $copy)->with('status', __('documents::messages.template_copied'));
    }

    public function toggle(DocumentTemplate $template, Auditor $auditor): RedirectResponse
    {
        $template->forceFill(['is_active' => ! $template->is_active])->save();
        $auditor->record('document_template.updated', $template, ['is_active' => ! $template->is_active], ['is_active' => $template->is_active]);

        return back()->with('status', __($template->is_active ? 'documents::messages.template_on' : 'documents::messages.template_off'));
    }

    /** The saved template as PDF, filled with one person's data or with the names of the variables. */
    public function preview(Request $request, DocumentTemplate $template, DocumentPdf $pdf): HttpResponse
    {
        $values = $this->sampleValues($request, $template, true);

        return response($pdf->render($template->layout, $template->paper, $template->orientation, $values, route('documents.verify', ['code' => 'CONTOH']), false, $template->locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($template->name).'-pratinjau.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Values for the editor canvas: one person's data; missing ones stay empty. */
    public function sample(Request $request, DocumentTemplate $template): JsonResponse
    {
        return response()->json(['values' => $this->sampleValues($request, $template, false)]);
    }

    /** @return array<string, string> */
    private function sampleValues(Request $request, DocumentTemplate $template, bool $labelsForMissing): array
    {
        $catalog = app(VariableCatalog::class);
        $fields = $template->manualFields();
        $placeholders = collect($catalog->definitions($fields))->flatMap(fn ($g) => $g['items'])->mapWithKeys(fn ($item) => [$item['key'] => '['.$item['label'].']'])->all();
        $person = $request->integer('person') ? User::query()->find($request->integer('person')) : null;
        $today = CarbonImmutable::now(config('owlorix.display_timezone'))->startOfDay();
        $numbers = app(LetterNumber::class);
        $values = app(DocumentValues::class);

        if ($person === null) {
            $aspects = app(DocumentSettings::class)->aspects();

            // A letter for many people shows three rows of the names of the data, so the list reads as a list
            $people = $template->one_for_all
                ? [VariableCatalog::PEOPLE => json_encode(array_fill(0, 3, array_map(fn (string $key) => $placeholders[$key] ?? '', VariableCatalog::PEOPLE_COLUMNS)), JSON_UNESCAPED_UNICODE) ?: '[]']
                : [];

            return [...$placeholders, VariableCatalog::SCORES => json_encode(array_map(fn ($a) => ['aspect' => $a, 'score' => null], $aspects)) ?: '[]', ...$people];
        }

        $number = $numbers->format($template->number_format, $numbers->peek($template->number_series, (int) $today->format('Y')), $template->number_series, $today);
        $filled = $values->forTemplate($template, $person, $values->internshipFor($person), [], $number, $today);

        return collect($filled)->map(fn ($value, $key) => $value === '' && $labelsForMissing ? ($placeholders[$key] ?? '') : $value)->all();
    }

    /** @return array<string, mixed> */
    private function present(DocumentTemplate $t): array
    {
        return [
            'id' => $t->id,
            'name' => $t->name,
            'kind' => $t->kind->value,
            'audience' => $t->audience->value,
            'paper' => $t->paper->value,
            'orientation' => $t->orientation->value,
            'locale' => $t->locale,
            'number_series' => $t->number_series,
            'number_format' => $t->number_format,
            'signer_name' => $t->signer_name ?? '',
            'signer_title' => $t->signer_title ?? '',
            'manual_fields' => $t->manualFields(),
            'one_for_all' => $t->one_for_all,
            'is_active' => $t->is_active,
        ];
    }

    /** A starting series code from the name's initials: "Surat keterangan kerja" gives SKK. */
    private function series(string $name): string
    {
        $initials = collect(preg_split('/\s+/', trim($name)) ?: [])->filter()->map(fn ($w) => Str::upper(Str::substr(Str::ascii($w), 0, 1)))->implode('');
        $initials = preg_replace('/[^A-Z0-9]/', '', $initials) ?: 'DOK';

        return Str::limit($initials, 10, '');
    }
}
