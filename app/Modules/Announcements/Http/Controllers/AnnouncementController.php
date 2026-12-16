<?php

namespace App\Modules\Announcements\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Announcements\Http\Requests\AnnouncementRequest;
use App\Modules\Announcements\Models\Announcement;
use App\Modules\Announcements\Services\NoticeBoard;
use App\Modules\Announcements\Services\Publisher;
use App\Modules\Identity\Auth\ImposterSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pengumuman: everyone in the studio reads them, Project Manager and up write them. */
class AnnouncementController extends Controller
{
    public function __construct(private readonly Publisher $publisher) {}

    public function index(Request $request, NoticeBoard $board): Response
    {
        $user = $request->user();
        $manages = Gate::allows('create', Announcement::class);

        return Inertia::render('announcements/Index', [
            'current' => fn () => $board->current($user, $manages),
            'past' => fn () => $board->past($user, $manages),
            'can_manage' => $manages,
            'today' => $board->today(),
            'body_max' => AnnouncementRequest::BODY_MAX,
        ]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        $announcement = $this->publisher->publish($request->user(), $request->row());

        return back()->with('status', __($announcement->important ? 'announcements::messages.published_important' : 'announcements::messages.published'));
    }

    public function update(AnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $this->publisher->change($announcement, $request->row(), $request->boolean('ask_again'));

        return back()->with('status', __('announcements::messages.updated'));
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        Gate::authorize('delete', $announcement);
        $this->publisher->delete($announcement);

        return back()->with('status', __('announcements::messages.deleted', ['title' => $announcement->title]));
    }

    public function read(Request $request, Announcement $announcement, ImposterSession $imposter): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer']]);

        // A read mark says the person read it themselves, so nobody gives it on their behalf
        if ($imposter->active($request)) {
            throw ValidationException::withMessages(['revision' => __('announcements::messages.not_as_someone_else')]);
        }

        if (! $this->publisher->markRead($announcement, $request->user(), (int) $data['revision'])) {
            throw ValidationException::withMessages(['revision' => __('announcements::messages.changed_meanwhile')]);
        }

        return back();
    }
}
