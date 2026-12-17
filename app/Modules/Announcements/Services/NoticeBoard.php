<?php

namespace App\Modules\Announcements\Services;

use App\Modules\Announcements\Models\Announcement;
use App\Modules\Announcements\Models\AnnouncementRead;
use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Presence\Services\StudioAccess;
use App\Modules\Projects\Services\TaskPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Announcements as one person reads them, and for who writes them also who has read the important ones. */
class NoticeBoard
{
    /** Titles on Digital Studio besides the one that waits for the person */
    public const STUDIO_LIMIT = 3;

    public const PAST_PER_PAGE = 10;

    /** Important ones this person still has to mark as read, for the count in the menu. */
    public function waitingCount(User $user): int
    {
        return Announcement::query()->waitingFor($user, $this->today())->count();
    }

    /**
     * Digital Studio: the oldest one waiting for this person in full, how many wait in total, and the newest titles.
     *
     * @return array{waiting: ?array<string, mixed>, waiting_count: int, latest: list<array<string, mixed>>}
     */
    public function forStudio(User $user): array
    {
        $today = $this->today();
        $waiting = Announcement::query()->waitingFor($user, $today)->with('author')->orderBy('published_at')->orderBy('id')->get();
        $latest = Announcement::query()
            ->current($today)
            ->whereKeyNot($waiting->modelKeys())
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(self::STUDIO_LIMIT)
            ->get(['id', 'title', 'important', 'published_at']);

        return [
            'waiting' => $waiting->isEmpty() ? null : [...$this->row($waiting->first()), 'waiting' => true, 'read_at' => null],
            'waiting_count' => $waiting->count(),
            'latest' => $latest->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'important' => $a->important,
                'published_at' => Time::iso($a->published_at),
            ])->all(),
        ];
    }

    /**
     * Everything that counts today: what waits for this person first (oldest first), then the newest.
     *
     * @return list<array<string, mixed>>
     */
    public function current(User $user, bool $manages): array
    {
        $today = $this->today();
        $waiting = Announcement::query()->waitingFor($user, $today)->orderBy('published_at')->orderBy('id')->pluck('id')->flip();
        $rows = Announcement::query()->current($today)->with('author')->orderByDesc('published_at')->orderByDesc('id')->get();

        return $this->rows(
            $rows->sortBy(fn (Announcement $a) => $waiting->get($a->id, PHP_INT_MAX))->values(),
            $user,
            $manages,
            $waiting,
        );
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function past(User $user, bool $manages): LengthAwarePaginator
    {
        $page = Announcement::query()
            ->over($this->today())
            ->with('author')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(self::PAST_PER_PAGE)
            ->withQueryString();

        return $page->setCollection(collect($this->rows($page->getCollection(), $user, $manages, collect())));
    }

    public function today(): string
    {
        return Time::workDate(CarbonImmutable::now());
    }

    /**
     * @param  Collection<int, Announcement>  $announcements
     * @param  Collection<int, int>  $waiting  keyed by announcement id
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $announcements, User $user, bool $manages, Collection $waiting): array
    {
        $own = AnnouncementRead::query()
            ->where('user_id', $user->id)
            ->whereIn('announcement_id', $announcements->pluck('id'))
            ->get()
            ->keyBy('announcement_id');
        $readers = $manages ? $this->readers($announcements->where('important', true)) : [];

        return $announcements->map(function (Announcement $a) use ($own, $waiting, $readers, $manages) {
            $read = $own->get($a->id);

            return [
                ...$this->row($a),
                'waiting' => $waiting->has($a->id),
                'read_at' => $a->important && $read !== null && $read->revision >= $a->revision ? Time::iso($read->read_at) : null,
                ...($manages ? ['readers' => $readers[$a->id] ?? null] : []),
            ];
        })->all();
    }

    /** @return array<string, mixed> */
    private function row(Announcement $a): array
    {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'body' => $a->body,
            'important' => $a->important,
            'revision' => $a->revision,
            'by' => $a->author?->displayName(),
            'published_at' => Time::iso($a->published_at),
            'edited_at' => Time::iso($a->edited_at),
            'expires_on' => $a->expires_on?->toDateString(),
        ];
    }

    /**
     * Who has read each important announcement and who has not. It counts the people who open Digital Studio now,
     * without the author, and without accounts made after the announcement was over.
     *
     * @param  Collection<int, Announcement>  $announcements
     * @return array<int, array{read: list<array<string, mixed>>, unread: list<array<string, mixed>>}>
     */
    private function readers(Collection $announcements): array
    {
        if ($announcements->isEmpty()) {
            return [];
        }

        $people = StudioAccess::people()->orderBy('name')->orderBy('id')->get(['id', 'name', 'nickname', 'username', 'avatar_path', 'created_at']);
        $reads = AnnouncementRead::query()->whereIn('announcement_id', $announcements->pluck('id'))->get()->groupBy('announcement_id');
        $result = [];

        foreach ($announcements as $a) {
            $readAt = ($reads->get($a->id) ?? collect())
                ->filter(fn (AnnouncementRead $read) => $read->revision >= $a->revision)
                ->pluck('read_at', 'user_id');
            $asked = $people->filter(fn (User $p) => $p->id !== $a->created_by
                && ($a->expires_on === null || $p->created_at === null || Time::workDate($p->created_at) <= $a->expires_on->toDateString()));

            $result[$a->id] = [
                'read' => $asked->filter(fn (User $p) => $readAt->has($p->id))
                    ->sortByDesc(fn (User $p) => $readAt[$p->id])
                    ->map(fn (User $p) => [...TaskPresenter::person($p), 'read_at' => Time::iso($readAt[$p->id])])
                    ->values()->all(),
                'unread' => $asked->reject(fn (User $p) => $readAt->has($p->id))
                    ->map(fn (User $p) => TaskPresenter::person($p))
                    ->values()->all(),
            ];
        }

        return $result;
    }
}
