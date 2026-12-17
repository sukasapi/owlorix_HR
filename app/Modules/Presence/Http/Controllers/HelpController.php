<?php

namespace App\Modules\Presence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Presence\Models\HelpRequest;
use App\Modules\Presence\Services\HelpDesk;
use App\Modules\Projects\Services\MyTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Butuh bantuan on Digital Studio: ask, take, and close a request. */
class HelpController extends Controller
{
    public function __construct(private readonly HelpDesk $desk) {}

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['body' => Str::squish((string) $request->input('body'))]);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:5', 'max:200'],
            'task_id' => ['nullable', 'integer'],
        ], [
            'body.required' => __('presence::messages.body_required'),
            'body.min' => __('presence::messages.body_required'),
        ]);
        $user = $request->user();
        $taskId = isset($data['task_id']) ? (int) $data['task_id'] : null;

        // Only the person's own open tasks, the same ones the form offers
        if ($taskId !== null && ! MyTasks::openQuery($user)->where('tasks.id', $taskId)->exists()) {
            throw ValidationException::withMessages(['task_id' => __('presence::messages.task_not_yours')]);
        }

        if ($this->desk->ask($user, $data['body'], $taskId) === null) {
            throw ValidationException::withMessages(['body' => __('presence::messages.already_asking')]);
        }

        return back()->with('status', __('presence::messages.asked'));
    }

    public function take(Request $request, HelpRequest $help): RedirectResponse
    {
        $user = $request->user();
        abort_if($help->user_id === $user->id || ! $this->desk->isFor($help, $user), 403);

        return back()->with('status', $this->desk->take($help, $user)
            ? __('presence::messages.taken', ['name' => $help->user->displayName()])
            : __('presence::messages.taken_by_other'));
    }

    /** The person who asked closes it, or whoever is helping. */
    public function resolve(Request $request, HelpRequest $help): RedirectResponse
    {
        $user = $request->user();
        abort_unless($help->user_id === $user->id || $help->taken_by === $user->id, 403);

        $this->desk->resolve($help);

        return back()->with('status', __('presence::messages.resolved'));
    }
}
