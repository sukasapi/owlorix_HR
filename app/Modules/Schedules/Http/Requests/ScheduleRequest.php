<?php

namespace App\Modules\Schedules\Http\Requests;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Schedules\Rules\MeetingUrl;
use App\Modules\Schedules\Services\MeetingLinks;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add or edit a jadwal (docs/21). The kind decides the shape: a kind without a time ignores the time fields, a
 * one-day kind ignores the end date. A room or meeting link is kept only for a kind with a time, because the Masuk button
 * follows the start time. Times are studio wall-clock times (Asia/Jakarta) and are stored in UTC.
 */
class ScheduleRequest extends FormRequest
{
    public const MAX_PEOPLE = 30;

    /** A period longer than a year is almost always a typo in the year. */
    public const MAX_DAYS = 366;

    private ?ScheduleType $type = null;

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageSchedules);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('title'))) {
            $merge['title'] = preg_replace('/\s+/u', ' ', trim($this->input('title')));
        }

        foreach (['project_id', 'ends_on', 'start_time', 'end_time', 'note', 'meeting_room_id', 'meeting_url'] as $key) {
            if (is_string($this->input($key)) && trim($this->input($key)) === '') {
                $merge[$key] = null;
            }
        }

        if (is_string($this->input('meeting_url')) && ! array_key_exists('meeting_url', $merge)) {
            $merge['meeting_url'] = trim($this->input('meeting_url'));
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $current = $this->current();
        $currentType = $current?->schedule_type_id;
        $currentPeople = $current ? $current->people()->pluck('users.id')->all() : [];
        $currentRoom = $current?->meeting_room_id;

        return [
            // A kind that was switched off stays valid for the entries that already have it
            'schedule_type_id' => ['required', 'integer', Rule::exists('schedule_types', 'id')->where(fn ($q) => $q->where(fn ($w) => $w
                ->where('is_active', true)
                ->when($currentType !== null, fn ($w) => $w->orWhere('id', $currentType))))],
            'title' => ['required', 'string', 'max:120'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'people' => ['nullable', 'array', 'max:'.self::MAX_PEOPLE],
            // Someone who left stays on the entries they were already on
            'people.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where(fn ($q) => $q->where(fn ($w) => $w
                ->where('status', UserStatus::Active->value)
                ->when($currentPeople !== [], fn ($w) => $w->orWhereIn('id', $currentPeople))))],
            'note' => ['nullable', 'string', 'max:2000'],
            'meeting_room_id' => ['nullable', 'integer', Rule::exists('meeting_rooms', 'id')->where(fn ($q) => $q->where(fn ($w) => $w
                ->where('is_active', true)
                ->when($currentRoom !== null, fn ($w) => $w->orWhere('id', $currentRoom))))],
            // A link the entry already has stays, so an old entry can still be changed after its domain was taken off the list
            'meeting_url' => ['bail', 'nullable', 'string', 'max:'.MeetingLinks::MAX_LENGTH, ...($current !== null && $current->meeting_url === $this->input('meeting_url') ? [] : [app(MeetingUrl::class)])],
        ];
    }

    public function messages(): array
    {
        return [
            'schedule_type_id.required' => __('schedules::messages.type_required'),
            'schedule_type_id.exists' => __('schedules::messages.type_required'),
            'title.required' => __('schedules::messages.title_required'),
            'starts_on.required' => __('schedules::messages.date_required'),
            'starts_on.date_format' => __('schedules::messages.date_required'),
            'ends_on.after_or_equal' => __('schedules::messages.ends_before_start'),
            'start_time.date_format' => __('schedules::messages.time_format'),
            'end_time.date_format' => __('schedules::messages.time_format'),
            'people.max' => __('schedules::messages.people_max', ['max' => self::MAX_PEOPLE]),
            'meeting_room_id.exists' => __('schedules::messages.room_gone'),
        ];
    }

    /** Checks that depend on the kind: a time where the kind needs one, an end after the start, a sane length. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['schedule_type_id', 'starts_on', 'ends_on', 'start_time', 'end_time'])) {
                return;
            }

            $type = $this->type();
            $startsOn = (string) $this->input('starts_on');
            $endsOn = $this->endsOn();

            if ($type->multi_day && CarbonImmutable::parse($startsOn)->diffInDays(CarbonImmutable::parse($endsOn)) >= self::MAX_DAYS) {
                $validator->errors()->add('ends_on', __('schedules::messages.too_long', ['days' => self::MAX_DAYS]));
            }

            if (! $type->uses_time) {
                return;
            }

            if ($this->input('start_time') === null) {
                $validator->errors()->add('start_time', __('schedules::messages.time_required'));

                return;
            }

            [$startsAt, $endsAt] = $this->moments();

            if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
                $validator->errors()->add('end_time', __('schedules::messages.ends_before_start'));
            }
        }];
    }

    /**
     * The row to save, after validation.
     *
     * @return array{schedule_type_id: int, project_id: ?int, title: string, starts_on: string, ends_on: string, starts_at: ?string, ends_at: ?string, note: ?string, meeting_room_id: ?int, meeting_url: ?string}
     */
    public function row(): array
    {
        $type = $this->type();
        [$startsAt, $endsAt] = $type->uses_time ? $this->moments() : [null, null];
        $note = $this->input('note');
        $room = $type->uses_time ? $this->input('meeting_room_id') : null;

        return [
            'schedule_type_id' => $type->id,
            'project_id' => $this->input('project_id') === null ? null : (int) $this->input('project_id'),
            'title' => (string) $this->input('title'),
            'starts_on' => (string) $this->input('starts_on'),
            'ends_on' => $this->endsOn(),
            'starts_at' => $startsAt ? Time::db($startsAt) : null,
            'ends_at' => $endsAt ? Time::db($endsAt) : null,
            'note' => is_string($note) && trim($note) !== '' ? trim($note) : null,
            'meeting_room_id' => $room === null ? null : (int) $room,
            'meeting_url' => $type->uses_time && $room === null ? $this->input('meeting_url') : null,
        ];
    }

    /** @return list<int> */
    public function peopleIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->input('people', []))));
    }

    private function type(): ScheduleType
    {
        return $this->type ??= ScheduleType::query()->findOrFail((int) $this->input('schedule_type_id'));
    }

    /** A one-day kind always ends on the day it starts; a period without an end date is one day long. */
    private function endsOn(): string
    {
        $startsOn = (string) $this->input('starts_on');

        return $this->type()->multi_day ? (string) ($this->input('ends_on') ?? $startsOn) : $startsOn;
    }

    /** @return array{0: CarbonImmutable, 1: ?CarbonImmutable} start and end in UTC; the end time sits on the end date */
    private function moments(): array
    {
        $at = fn (string $date, string $time) => CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, Time::zone())->utc();
        $end = $this->input('end_time');

        return [
            $at((string) $this->input('starts_on'), (string) $this->input('start_time')),
            $end === null ? null : $at($this->endsOn(), (string) $end),
        ];
    }

    private function current(): ?Schedule
    {
        $schedule = $this->route('schedule');

        return $schedule instanceof Schedule ? $schedule : null;
    }
}
