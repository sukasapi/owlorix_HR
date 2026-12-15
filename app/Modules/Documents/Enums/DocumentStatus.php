<?php

namespace App\Modules\Documents\Enums;

enum DocumentStatus: string
{
    case Issued = 'issued';
    case Revoked = 'revoked';
}
