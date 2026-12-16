<?php

namespace App\Modules\Presence\Enums;

/** What a person at work chooses for colleagues to see. The rest (out, not in yet, away) follows from their shift. */
enum PresenceStatus: string
{
    case Available = 'available';
    case Focus = 'focus';
    case Meeting = 'meeting';
    case OnBreak = 'break';

    /** Choices for how long a focus runs; the longest is three hours */
    public const FOCUS_MINUTES = [30, 60, 90, 120, 180];

    /** Minutes after which the status ends by itself; null runs until the person clocks out. */
    public function defaultMinutes(): ?int
    {
        return $this === self::Available ? null : 60;
    }
}
