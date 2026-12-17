<?php

namespace App\Modules\Schedules\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Support\Time;
use App\Modules\Schedules\Http\Requests\MeetingRoomRequest;
use App\Modules\Schedules\Models\MeetingRoom;
use App\Modules\Schedules\Services\MeetingLinks;
use App\Modules\Shared\Audit\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Ruang rapat in Pengaturan: the rooms on Digital Studio, and the domains their addresses may be on. */
class MeetingRoomController extends Controller
{
    public function __construct(
        private readonly MeetingLinks $links,
        private readonly Auditor $auditor,
    ) {}

    public function index(): Response
    {
        Gate::authorize('manage', MeetingRoom::class);

        $today = Time::workDate(CarbonImmutable::now());

        return Inertia::render('admin/meeting-rooms/Index', [
            'rooms' => MeetingRoom::query()
                ->withCount(['schedules', 'schedules as upcoming_count' => fn ($q) => $q->where('ends_on', '>=', $today)])
                ->orderBy('name')
                ->get()
                ->map(fn (MeetingRoom $room) => [
                    ...$this->snapshot($room),
                    'id' => $room->id,
                    'service' => $this->links->service($room->url),
                    'url_allowed' => $this->links->allows($room->url),
                    'schedules_count' => $room->schedules_count,
                    'upcoming_count' => $room->upcoming_count,
                ])
                ->values(),
            'domains' => $this->links->domains(),
        ]);
    }

    public function store(MeetingRoomRequest $request): RedirectResponse
    {
        Gate::authorize('manage', MeetingRoom::class);

        $room = DB::transaction(function () use ($request) {
            $room = MeetingRoom::query()->create([...$request->safe(['name', 'kind', 'url']), 'is_active' => true]);
            $this->auditor->record('meeting_room.created', $room, null, $this->snapshot($room));

            return $room;
        });

        return back()->with('status', __('schedules::messages.room_created', ['name' => $room->name]));
    }

    public function update(MeetingRoomRequest $request, MeetingRoom $room): RedirectResponse
    {
        Gate::authorize('manage', MeetingRoom::class);

        $before = $this->snapshot($room);
        $room->fill($request->validated());

        if (! $room->isDirty()) {
            return back();
        }

        DB::transaction(function () use ($room, $before) {
            $room->save();
            $this->auditor->record('meeting_room.updated', $room, $before, $this->snapshot($room));
        });

        $message = match (true) {
            $before['is_active'] && ! $room->is_active => 'room_deactivated',
            ! $before['is_active'] && $room->is_active => 'room_activated',
            default => 'room_updated',
        };

        return back()->with('status', __('schedules::messages.'.$message, ['name' => $room->name]));
    }

    /** Only a room no jadwal uses can go; a used one stays for those entries and can be switched off instead. */
    public function destroy(MeetingRoom $room): RedirectResponse
    {
        Gate::authorize('manage', MeetingRoom::class);

        $used = $room->schedules()->count();

        if ($used > 0) {
            throw ValidationException::withMessages([
                'room' => trans_choice('schedules::messages.room_in_use', $used, ['count' => $used, 'name' => $room->name]),
            ]);
        }

        DB::transaction(function () use ($room) {
            $this->auditor->record('meeting_room.deleted', $room, $this->snapshot($room), null);
            $room->delete();
        });

        return back()->with('status', __('schedules::messages.room_deleted', ['name' => $room->name]));
    }

    public function domains(Request $request): RedirectResponse
    {
        Gate::authorize('manage', MeetingRoom::class);

        $data = $request->validate(['domains' => ['nullable', 'string', 'max:2000']]);
        $typed = preg_split('/[\s,]+/', (string) ($data['domains'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $domains = [];

        foreach ($typed as $entry) {
            $domains[] = MeetingLinks::domain($entry) ?? $this->refuseDomains('domain_invalid', ['domain' => mb_strimwidth($entry, 0, 60, '...')]);
        }

        $domains = array_values(array_unique($domains));

        if ($domains === []) {
            $this->refuseDomains('domains_required');
        }

        if (count($domains) > MeetingLinks::MAX_DOMAINS) {
            $this->refuseDomains('domains_max', ['max' => MeetingLinks::MAX_DOMAINS]);
        }

        $before = $this->links->domains();

        if ($before === $domains) {
            return back();
        }

        DB::transaction(function () use ($request, $domains, $before) {
            $this->links->setDomains($domains, $request->user()->id);
            $this->auditor->record('meeting_room.domains_changed', null, ['domains' => $before], ['domains' => $domains]);
        });

        return back()->with('status', __('schedules::messages.domains_saved'));
    }

    /** @param  array<string, string|int>  $replace */
    private function refuseDomains(string $message, array $replace = []): never
    {
        throw ValidationException::withMessages(['domains' => __('schedules::messages.'.$message, $replace)]);
    }

    /** @return array{name: string, kind: string, url: string, is_active: bool} */
    private function snapshot(MeetingRoom $room): array
    {
        return ['name' => $room->name, 'kind' => $room->kind->value, 'url' => $room->url, 'is_active' => $room->is_active];
    }
}
