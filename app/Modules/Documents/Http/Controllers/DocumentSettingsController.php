<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Enums\AssessmentMode;
use App\Modules\Documents\Services\DocumentAssets;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\LetterNumber;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan > Dokumen > Pengaturan dokumen (Superadmin, docs/20): letterhead, numbers, downloads, scores. */
class DocumentSettingsController extends Controller
{
    private const TEXT = ['legal_name', 'address', 'city', 'phone', 'email', 'website', 'org_code'];

    /** A letterhead image this narrow prints blurry across the page (170 mm wide is about 2000 px at 300 dpi). */
    private const LETTERHEAD_MIN_WIDTH = 600;

    public function edit(DocumentSettings $settings): Response
    {
        return Inertia::render('admin/documents/Settings', [
            'values' => [
                ...collect(self::TEXT)->mapWithKeys(fn ($key) => [$key => $settings->text($key)])->all(),
                'recipient_download' => $settings->recipientDownload(),
                'assessment_mode' => $settings->assessmentMode()->value,
                'assessment_aspects' => $settings->aspects(),
                'letterhead_mode' => $settings->letterheadMode(),
            ],
            'letterhead_image' => $settings->letterheadAsset()?->toClient(),
            'letterhead_min_width' => self::LETTERHEAD_MIN_WIDTH,
            'fallback' => ['legal_name' => $settings->studioName(), 'email' => $settings->email()],
            'default_aspects' => config('owlorix.documents.assessment_aspects'),
            'number_example' => app(LetterNumber::class)->format(LetterNumber::DEFAULT_FORMAT, 7, 'SKM', now(config('owlorix.display_timezone'))),
        ]);
    }

    public function update(Request $request, DocumentSettings $settings, Auditor $auditor): RedirectResponse
    {
        foreach (self::TEXT as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => trim($request->input($key))]);
            }
        }

        $data = $request->validate([
            'legal_name' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:300'],
            'city' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'website' => ['nullable', 'string', 'max:120'],
            'org_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9.-]+$/'],
            'recipient_download' => ['required', 'boolean'],
            'assessment_mode' => ['required', Rule::enum(AssessmentMode::class)],
            'assessment_aspects' => ['array', 'max:12', Rule::requiredIf($request->input('assessment_mode') !== AssessmentMode::Off->value)],
            'assessment_aspects.*' => ['required', 'string', 'max:60', 'distinct'],
            'letterhead_mode' => ['sometimes', 'required', Rule::in(['text', 'image'])],
        ], [
            'org_code.regex' => __('documents::messages.org_code_format'),
            'assessment_aspects.required' => __('documents::messages.aspects_required'),
            'assessment_aspects.*.distinct' => __('documents::messages.aspects_distinct'),
        ]);

        $data['assessment_aspects'] = array_values(array_map('trim', $data['assessment_aspects'] ?? []));
        $data['recipient_download'] = (bool) $data['recipient_download'];
        $data['letterhead_mode'] ??= $settings->letterheadMode();

        if ($data['letterhead_mode'] === 'image' && $settings->letterheadAsset() === null) {
            throw ValidationException::withMessages(['letterhead_mode' => __('documents::messages.letterhead_needs_image')]);
        }

        DB::transaction(function () use ($data, $settings, $auditor, $request) {
            foreach ([...self::TEXT, 'recipient_download', 'assessment_mode', 'assessment_aspects', 'letterhead_mode'] as $key) {
                $before = match ($key) {
                    'recipient_download' => $settings->recipientDownload(),
                    'assessment_mode' => $settings->assessmentMode()->value,
                    'assessment_aspects' => $settings->aspects(),
                    'letterhead_mode' => $settings->letterheadMode(),
                    default => $settings->text($key),
                };
                $next = $data[$key] ?? '';

                if ($before === $next) {
                    continue;
                }

                $settings->set($key, $next, $request->user()->id);
                $auditor->record('document_settings.updated', null, [$key => $before], [$key => $next]);
            }
        });

        return back()->with('status', __('documents::messages.settings_saved'));
    }

    /** A finished letterhead image from the design team; saving it also switches the letterhead to the image. */
    public function letterhead(Request $request, DocumentSettings $settings, DocumentAssets $assets, Auditor $auditor): RedirectResponse
    {
        $request->validate(
            ['letterhead' => DocumentAssets::rules(self::LETTERHEAD_MIN_WIDTH, 40)],
            [...DocumentAssets::messages('letterhead'), 'letterhead.dimensions' => __('documents::messages.letterhead_dimensions', ['px' => self::LETTERHEAD_MIN_WIDTH])],
        );

        DB::transaction(function () use ($request, $settings, $assets, $auditor) {
            $before = ['letterhead_mode' => $settings->letterheadMode(), 'letterhead_asset_id' => $settings->letterheadAsset()?->id];
            $asset = $assets->store($request->file('letterhead'), $request->user()->id);

            $settings->set('letterhead_asset_id', $asset->id, $request->user()->id);
            $settings->set('letterhead_mode', 'image', $request->user()->id);
            $auditor->record('document_asset.uploaded', $asset, null, ['name' => $asset->name]);
            $auditor->record('document_settings.updated', null, $before, ['letterhead_mode' => 'image', 'letterhead_asset_id' => $asset->id]);
        });

        return back()->with('status', __('documents::messages.letterhead_saved'));
    }
}
