<?php

namespace App\Modules\Documents\Enums;

/** Who a template is for: interns need an internship record, the rest is for anyone in People. */
enum Audience: string
{
    case Intern = 'intern';
    case Anyone = 'any';
}
