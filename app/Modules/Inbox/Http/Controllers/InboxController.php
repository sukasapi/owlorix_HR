<?php

namespace App\Modules\Inbox\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Auth\ImposterSession;
use App\Modules\Inbox\Services\MyWork;
use App\Modules\Inbox\Services\NotificationFeed;
use App\Modules\Inbox\Services\TeamFocus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The bell panel (docs/19): what it shows, opening one notification, and marking all as read. Each person only
 * reaches their own notifications. While an admin is signed in as someone else (imposter), opening a notification
 * does not mark it read, so checking how a page looks leaves that person's bell as it was.
 */
class InboxController extends Controller
{
    public function show(Request $request, NotificationFeed $feed, MyWork $mine, TeamFocus $team): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => $feed->unread($user),
            'notifications' => $feed->latest($user),
            'mine' => $user->hasPermission(Permission::ViewProjects) ? $mine->build($user) : null,
            'team' => $user->hasPermission(Permission::ViewWorkMonitor) ? $team->build($user) : null,
        ]);
    }

    public function count(Request $request, NotificationFeed $feed): JsonResponse
    {
        return response()->json(['unread' => $feed->unread($request->user())]);
    }

    public function open(Request $request, string $notification, NotificationFeed $feed, ImposterSession $imposter): RedirectResponse
    {
        $found = $request->user()->notifications()->whereKey($notification)->firstOrFail();

        if (! $imposter->active($request)) {
            $found->markAsRead();
        }

        return redirect()->to($feed->target($found));
    }

    public function readAll(Request $request, ImposterSession $imposter): RedirectResponse
    {
        if (! $imposter->active($request)) {
            $request->user()->unreadNotifications()->update(['read_at' => now()]);
        }

        return back();
    }
}
