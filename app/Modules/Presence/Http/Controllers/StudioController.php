<?php

namespace App\Modules\Presence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Announcements\Services\NoticeBoard;
use App\Modules\Presence\Enums\PresenceStatus;
use App\Modules\Presence\Services\OwnStatus;
use App\Modules\Presence\Services\StudioBoard;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Services\MyTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Digital Studio: who is at work, what is on today, and who needs help. The name is a setting (Pengaturan aplikasi),
 * so the address stays /studio whatever the page is called. The page polls `studio` and `announcements` every 30
 * seconds.
 */
class StudioController extends Controller
{
    private const TASK_CHOICES = 30;

    public function index(Request $request, StudioBoard $board, NoticeBoard $notices): Response
    {
        $user = $request->user();

        return Inertia::render('studio/Index', [
            'studio' => fn () => $board->for($user),
            'announcements' => fn () => $notices->forStudio($user),
            // For the Butuh bantuan form; left out of the polls
            'task_choices' => fn () => MyTasks::openQuery($user)
                ->with('project:id,name')
                ->limit(self::TASK_CHOICES)
                ->get()
                ->map(fn (Task $task) => ['id' => $task->id, 'title' => $task->title, 'project' => $task->project?->name])
                ->all(),
            'focus_minutes' => PresenceStatus::FOCUS_MINUTES,
        ]);
    }

    public function status(Request $request, OwnStatus $own): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(PresenceStatus::class)],
            'minutes' => ['nullable', 'integer', Rule::in(PresenceStatus::FOCUS_MINUTES)],
        ]);
        $status = PresenceStatus::from($data['status']);
        $minutes = $status === PresenceStatus::Focus && isset($data['minutes']) ? (int) $data['minutes'] : null;

        if (! $own->choose($request->user(), $status, $minutes)) {
            $this->refuse('status');
        }

        return back();
    }

    public function note(Request $request, OwnStatus $own): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:80']]);
        $note = Str::squish((string) ($data['note'] ?? ''));

        if (! $own->note($request->user(), $note === '' ? null : $note)) {
            $this->refuse('note');
        }

        return back();
    }

    private function refuse(string $field): never
    {
        throw ValidationException::withMessages([$field => __('presence::messages.not_clocked_in')]);
    }
}
