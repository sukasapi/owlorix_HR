<?php

namespace App\Modules\Leave\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An approved permission to work from home was cancelled, possibly after shifts on those dates (D31, W3). */
final class WfhCancelled
{
    use Dispatchable;

    public function __construct(
        public readonly int $userId,
        public readonly string $from,
        public readonly string $until,
    ) {}
}
