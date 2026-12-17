<?php

namespace App\Modules\Presence\Enums;

enum HelpStatus: string
{
    case Open = 'open';
    case Taken = 'taken';
    case Resolved = 'resolved';
}
