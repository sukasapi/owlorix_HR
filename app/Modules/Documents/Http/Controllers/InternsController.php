<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Actions\SaveInternship;
use App\Modules\Documents\Actions\SaveScores;
use App\Modules\Documents\Enums\AssessmentMode;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Models\IssuedDocumentPerson;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\Presenter;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dokumen > Pemagang (docs/20 section 3): interns, their internship data and scores, and how many documents each
 * received. Everyone typed Magang is listed, and anyone else who has an internship record.
 */
class InternsController extends Controller
{
    public function index(Request $request, DocumentSettings $settings): Response
    {
        $all = $request->boolean('semua');
        $withRecord = Internship::query()->distinct()->pluck('user_id');

        $people = User::query()
            ->where(fn ($q) => $q->where('employment_type', EmploymentType::Intern)->orWhereIn('id', $withRecord))
            ->when(! $all, fn ($q) => $q->where('status', UserStatus::Active))
            ->orderBy('name')
            ->get();

        $internships = Internship::query()->with('mentor')->whereIn('user_id', $people->pluck('id'))
            ->orderByDesc('starts_on')->orderByDesc('id')->get()->unique('user_id')->keyBy('user_id');
        // A letter for many people counts once for everyone it lists
        $direct = IssuedDocument::query()->whereIn('recipient_id', $people->pluck('id'))->where('status', 'issued')->whereDoesntHave('people')
            ->selectRaw('recipient_id, count(*) as total')->groupBy('recipient_id')->pluck('total', 'recipient_id');
        $listed = IssuedDocumentPerson::query()->whereIn('user_id', $people->pluck('id'))->whereHas('document', fn ($q) => $q->where('status', 'issued'))
            ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $locale = app()->getLocale();

        return Inertia::render('documents/Interns', [
            'interns' => $people->map(fn (User $user) => [
                ...Presenter::person($user),
                'status' => $user->status->value,
                'is_intern' => $user->employment_type === EmploymentType::Intern,
                'internship' => Presenter::internship($internships->get($user->id), $locale),
                'documents' => (int) ($direct[$user->id] ?? 0) + (int) ($listed[$user->id] ?? 0),
            ])->values(),
            'show_all' => $all,
            'mentors' => User::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
            'aspects' => $settings->aspects(),
            'assessment_mode' => $settings->assessmentMode()->value,
        ]);
    }

    public function update(Request $request, User $user, SaveInternship $save): RedirectResponse
    {
        $data = $request->validate([
            'institution' => ['required', 'string', 'max:150'],
            'sender_institution' => ['nullable', 'string', 'max:300'],
            'program' => ['nullable', 'string', 'max:120'],
            'student_number' => ['nullable', 'string', 'max:40'],
            'division' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'mentor_id' => ['nullable', 'integer', 'exists:users,id'],
            'school_supervisor' => ['nullable', 'string', 'max:120'],
            'request_letter_number' => ['nullable', 'string', 'max:80'],
        ], [
            'ends_on.after_or_equal' => __('documents::messages.ends_before_start'),
        ]);

        $save($user, $data);

        return back()->with('status', __('documents::messages.internship_saved', ['name' => $user->name]));
    }

    public function scores(Request $request, User $user, SaveScores $save, DocumentSettings $settings): RedirectResponse
    {
        abort_if($settings->assessmentMode() === AssessmentMode::Off, 404);

        $internship = Internship::latestFor($user->id);
        abort_if($internship === null, 422, __('documents::messages.missing.internship'));

        $data = $request->validate([
            'scores' => ['present', 'array', 'max:12'],
            'scores.*.aspect' => ['required', 'string', 'max:60', 'distinct'],
            'scores.*.score' => ['required', 'integer', 'between:0,100'],
        ], [
            'scores.*.score.between' => __('documents::messages.score_range'),
            'scores.*.score.required' => __('documents::messages.score_range'),
        ]);

        $save($request->user(), $internship, $data['scores']);

        return back()->with('status', __('documents::messages.scores_saved', ['name' => $user->name]));
    }
}
