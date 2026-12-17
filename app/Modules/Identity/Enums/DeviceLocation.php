<?php

namespace App\Modules\Identity\Enums;

/** Where a PC stands (D31). Browsers have no location; home PCs are added with rule W4. */
enum DeviceLocation: string
{
    case Unmarked = 'unmarked';
    case Studio = 'studio';
}
