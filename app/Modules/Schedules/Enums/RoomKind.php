<?php

namespace App\Modules\Schedules\Enums;

/** What people come to a room for. It decides the status someone gets when they enter. */
enum RoomKind: string
{
    case Meeting = 'meeting';
    case Social = 'social';
}
