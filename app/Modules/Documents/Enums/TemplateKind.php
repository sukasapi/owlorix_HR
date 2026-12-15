<?php

namespace App\Modules\Documents\Enums;

enum TemplateKind: string
{
    case Certificate = 'certificate';
    case Letter = 'letter';
    case Form = 'form';
}
