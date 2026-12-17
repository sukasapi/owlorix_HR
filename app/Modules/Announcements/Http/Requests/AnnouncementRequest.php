<?php

namespace App\Modules\Announcements\Http\Requests;

use App\Modules\Announcements\Models\Announcement;
use App\Modules\Announcements\Services\NoticeBoard;
use App\Modules\Identity\Access\Permission;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class AnnouncementRequest extends FormRequest
{
    public const BODY_MAX = 2000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageAnnouncements);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('title'))) {
            $merge['title'] = Str::squish($this->input('title'));
        }

        // One newline per line break, so the length counted here is the length the form shows
        if (is_string($this->input('body'))) {
            $merge['body'] = trim(str_replace(["\r\n", "\r"], "\n", $this->input('body')));
        }

        if ($this->input('expires_on') === '') {
            $merge['expires_on'] = null;
        }

        $this->merge($merge);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'important' => ['required', 'boolean'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', $this->notOver(...)],
            'ask_again' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => __('announcements::messages.title_required'),
            'body.required' => __('announcements::messages.body_required'),
            'body.max' => __('announcements::messages.body_max', ['max' => self::BODY_MAX]),
            'expires_on.date_format' => __('announcements::messages.date_format'),
        ];
    }

    /** @return array{title: string, body: string, important: bool, expires_on: ?string} */
    public function row(): array
    {
        return [
            'title' => (string) $this->input('title'),
            'body' => (string) $this->input('body'),
            'important' => $this->boolean('important'),
            'expires_on' => $this->input('expires_on'),
        ];
    }

    /** The last day may be today or later. One that is already over keeps its date when only its text changes. */
    private function notOver(string $attribute, mixed $value, Closure $fail): void
    {
        $current = $this->route('announcement');
        $kept = $current instanceof Announcement ? $current->expires_on?->toDateString() : null;

        if (is_string($value) && $value !== $kept && $value < app(NoticeBoard::class)->today()) {
            $fail(__('announcements::messages.date_over'));
        }
    }
}
