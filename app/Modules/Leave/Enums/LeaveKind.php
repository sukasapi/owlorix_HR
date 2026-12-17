<?php

namespace App\Modules\Leave\Enums;

/** What a leave type says about the person. Set when the type is made; nobody changes it afterwards. */
enum LeaveKind: string
{
    /** Not at work: lowers the weekly target and shows as away */
    case Absence = 'absence';

    /** At work from another place: the hours and the target stay as they are (D31, W1) */
    case WorkLocation = 'work_location';
}
