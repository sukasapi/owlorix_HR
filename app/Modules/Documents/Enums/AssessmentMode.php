<?php

namespace App\Modules\Documents\Enums;

/** Intern scores (owner 2026-12-15): chosen on Pengaturan dokumen, optional by default. */
enum AssessmentMode: string
{
    case Off = 'off';
    case Optional = 'optional';
    // An intern certificate is not issued before the intern has scores
    case Required = 'required';
}
