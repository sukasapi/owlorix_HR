<?php

namespace App\Modules\Attendance\Enums;

/** Why a lead should look at where a shift was worked (D31, W9 and W10). Information to check, not a violation. */
enum ShiftReviewFlag: string
{
    case WebWithoutWfh = 'web_without_wfh';
    case WfhNoTimer = 'wfh_no_timer';
}
