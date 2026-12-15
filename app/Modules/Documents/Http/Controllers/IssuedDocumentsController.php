<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Actions\IssueDocuments;
use App\Modules\Documents\Actions\RevokeDocument;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\DocumentValues;
use App\Modules\Documents\Services\LetterNumber;
use App\Modules\Documents\Services\Presenter;
use App\Modules\Documents\Services\VariableCatalog;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Dokumen > Terbitan: the list, issuing, revoking, and the PDF download (docs/20 section 2). */
class IssuedDocumentsController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'template' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:issued,revoked'],
        ]);

        $documents = IssuedDocument::query()
            ->with(['recipient', 'issuer', 'people.user'])
            ->when($filters['q'] ?? null, fn ($q, $text) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%'.$text.'%')
                ->orWhere('sender_institution', 'like', '%'.$text.'%')
                ->orWhereHas('recipient', fn ($r) => $r->where('name', 'like', '%'.$text.'%'))
                ->orWhereHas('people.user', fn ($r) => $r->where('name', 'like', '%'.$text.'%'))))
            ->when($filters['template'] ?? null, fn ($q, $id) => $q->where('template_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('issued_on')->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (IssuedDocument $d) => Presenter::document($d));

        return Inertia::render('documents/Index', [
            'documents' => $documents,
            'templates' => DocumentTemplate::query()->orderBy('name')->get(['id', 'name'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name]),
            'filters' => ['q' => $filters['q'] ?? '', 'template' => isset($filters['template']) ? (int) $filters['template'] : null, 'status' => $filters['status'] ?? ''],
            'highlight' => array_map('intval', (array) $request->session()->get('issued_ids', [])),
        ]);
    }

    public function create(Request $request): Response
    {
        $templates = DocumentTemplate::query()->where('is_active', true)->orderBy('name')->get();
        $withRecord = Internship::query()->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $people = User::query()->where('status', '!=', 'suspended')->orderBy('name')->get()->map(fn (User $u) => [
            ...Presenter::person($u),
            'status' => $u->status->value,
            'is_intern' => $u->employment_type === EmploymentType::Intern,
            'has_internship' => in_array($u->id, $withRecord, true),
        ]);

        return Inertia::render('documents/Issue', [
            'templates' => $templates->map(fn (DocumentTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'kind' => $t->kind->value,
                'audience' => $t->audience->value,
                'one_for_all' => $t->one_for_all,
                'manual_fields' => $t->manualFields(),
            ])->values(),
            'people' => $people->values(),
            'selected_template' => $request->integer('template') ?: null,
            'selected_people' => array_values(array_filter(array_map('intval', (array) $request->query('people', [])))),
            'today' => CarbonImmutable::now(config('owlorix.display_timezone'))->format('Y-m-d'),
            'can_edit_templates' => $request->user()->hasPermission(Permission::ManageDocumentTemplates),
        ]);
    }

    /**
     * What each chosen person still lacks for the template, and the next number, before anything is issued. For a
     * letter for many people also what they must share and the sending institution it starts with.
     */
    public function check(Request $request, DocumentValues $values, LetterNumber $numbers): JsonResponse
    {
        $data = $request->validate([
            'template' => ['required', 'integer', 'exists:document_templates,id'],
            'people' => ['required', 'array', 'max:50'],
            'people.*' => ['integer', 'exists:users,id'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $template = DocumentTemplate::query()->findOrFail($data['template']);
        $date = CarbonImmutable::parse($data['issued_on'] ?? now(config('owlorix.display_timezone'))->format('Y-m-d'));
        $required = collect($template->manualFields())->filter(fn ($f) => $f['required'])->map(fn ($f) => 'manual.'.$f['key']);
        $next = $numbers->peek($template->number_series, (int) $date->format('Y'));
        $firstNumber = $numbers->format($template->number_format, $next, $template->number_series, $date);

        if ($template->one_for_all) {
            $people = User::query()->whereIn('id', $data['people'])->get()->keyBy('id');
            $members = collect($data['people'])->unique()->filter(fn ($id) => $people->has($id))
                ->map(fn ($id) => ['person' => $people->get($id), 'internship' => $values->internshipFor($people->get($id))])->values()->all();
            $sender = $values->defaultSender($members);
            $check = $values->missingForGroup($template, $members, [], $sender, $date);

            return response()->json([
                'people' => collect($check['people'])->map(fn ($missing, $id) => ['user_id' => $id, 'missing' => $missing])->values(),
                'first_number' => $firstNumber,
                // Typed fields and the sender are filled on the issue page itself, so they are not reported here
                'group' => [
                    'sender' => $sender,
                    'uses_sender' => in_array('internship.sender_institution', VariableCatalog::used($template->layout), true),
                    'shared' => collect($check['shared'])->reject(fn ($m) => $m['where'] === 'form')->values(),
                ],
            ]);
        }

        $rows = User::query()->whereIn('id', $data['people'])->get()->map(function (User $person) use ($template, $values, $date, $required) {
            $internship = $values->internshipFor($person);
            $preview = $values->forTemplate($template, $person, $internship, [], '-', $date);
            // Typed fields are filled on the issue page itself, so they are not reported here
            $missing = collect($values->missing($template, $preview, $internship))
                ->reject(fn ($m) => $m['where'] === 'form' || $required->contains($m['key']))->values();

            return ['user_id' => $person->id, 'missing' => $missing];
        })->values();

        return response()->json([
            'people' => $rows,
            'first_number' => $firstNumber,
            'group' => null,
        ]);
    }

    public function store(Request $request, IssueDocuments $issue): RedirectResponse
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer', 'exists:document_templates,id'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'recipients' => ['required', 'array', 'min:1', 'max:50'],
            'recipients.*.user_id' => ['required', 'integer', 'distinct', 'exists:users,id'],
            'recipients.*.manual' => ['nullable', 'array'],
            'recipients.*.manual.*' => ['nullable', 'string', 'max:300'],
            'sender_institution' => ['nullable', 'string', 'max:300'],
        ]);

        $template = DocumentTemplate::query()->findOrFail($data['template_id']);
        $sender = $template->one_for_all ? ($data['sender_institution'] ?? null) : null;
        $documents = $issue($request->user(), $template, $data['recipients'], CarbonImmutable::parse($data['issued_on']), $sender);
        $status = $template->one_for_all
            ? __('documents::messages.issued_group', ['count' => count($data['recipients'])])
            : trans_choice('documents::messages.issued', count($documents), ['count' => count($documents)]);

        return redirect()->route('documents.index')
            ->with('status', $status)
            ->with('issued_ids', array_map(fn ($d) => $d->id, $documents));
    }

    public function revoke(Request $request, IssuedDocument $document, RevokeDocument $revoke): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        $revoke($request->user(), $document, trim($data['reason']));

        return back()->with('status', __('documents::messages.revoked', ['number' => $document->number]));
    }

    /**
     * The PDF: issuers any document (a revoked one with the revoked stamp), the recipient and anyone a letter lists
     * their own while Pengaturan dokumen allows it and it is not revoked.
     */
    public function download(Request $request, IssuedDocument $document, DocumentFiles $files, DocumentSettings $settings): HttpResponse
    {
        $user = $request->user();
        $issuer = $user->hasPermission(Permission::IssueDocuments);
        $recipient = $settings->recipientDownload() && ! $document->isRevoked() && $document->isReceivedBy($user->id);

        abort_unless($issuer || $recipient, 403);

        $disposition = $request->boolean('unduh') ? 'attachment' : 'inline';
        $headers = ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];

        if ($document->isRevoked()) {
            return response($files->revokedCopy($document), 200, [
                ...$headers,
                'Content-Disposition' => $disposition.'; filename="'.addslashes($document->fileName()).'"',
            ]);
        }

        $path = $files->fresh($document);

        return Storage::disk(DocumentFiles::DISK)->response($path, $document->fileName(), $headers, $disposition);
    }
}
