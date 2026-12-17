<?php

namespace App\Modules\Schedules\Rules;

use App\Modules\Schedules\Services\MeetingLinks;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MeetingUrl implements ValidationRule
{
    public function __construct(private readonly MeetingLinks $links) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->links->allows($value)) {
            $fail(__('schedules::messages.url_not_allowed', ['domains' => implode(', ', $this->links->domains())]));
        }
    }
}
