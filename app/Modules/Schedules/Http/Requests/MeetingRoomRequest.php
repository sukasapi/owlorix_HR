<?php

namespace App\Modules\Schedules\Http\Requests;

use App\Modules\Identity\Access\Permission;
use App\Modules\Schedules\Enums\RoomKind;
use App\Modules\Schedules\Models\MeetingRoom;
use App\Modules\Schedules\Rules\MeetingUrl;
use App\Modules\Schedules\Services\MeetingLinks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageSettings);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }

        if (is_string($this->input('url'))) {
            $this->merge(['url' => trim($this->input('url'))]);
        }
    }

    public function rules(): array
    {
        $room = $this->route('room');
        $current = $room instanceof MeetingRoom ? $room : null;

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('meeting_rooms', 'name')->ignore($current?->id)],
            'kind' => ['required', Rule::enum(RoomKind::class)],
            // An address whose domain was taken off the list stays, so the room can still be renamed or switched off
            'url' => ['bail', 'required', 'string', 'max:'.MeetingLinks::MAX_LENGTH, ...($current?->url === $this->input('url') ? [] : [app(MeetingUrl::class)])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('schedules::messages.room_name_required'),
            'name.unique' => __('schedules::messages.room_name_taken'),
            'url.required' => __('schedules::messages.room_url_required'),
        ];
    }
}
