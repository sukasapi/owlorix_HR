<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Internship;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;

/** Everything the variables of one document are read from. */
final class DocumentContext
{
    /**
     * @param  array<string, string>  $manual  values of the template's typed fields, by key
     */
    public function __construct(
        public readonly User $recipient,
        public readonly ?Internship $internship,
        public readonly string $locale,
        public readonly string $title,
        public readonly string $number,
        public readonly CarbonImmutable $issuedOn,
        public readonly ?string $signerName,
        public readonly ?string $signerTitle,
        public readonly array $manual = [],
    ) {}
}
