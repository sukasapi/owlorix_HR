<?php

namespace App\Modules\Documents\Enums;

enum Paper: string
{
    case A4 = 'a4';
    // Folio as sold in Indonesia (F4), 215 x 330 mm
    case F4 = 'f4';
    case Letter = 'letter';

    /** Width and height in millimetres, portrait. @return array{0: float, 1: float} */
    public function size(): array
    {
        return match ($this) {
            self::A4 => [210.0, 297.0],
            self::F4 => [215.0, 330.0],
            self::Letter => [215.9, 279.4],
        };
    }

    /** @return array{0: float, 1: float} */
    public function sizeFor(Orientation $orientation): array
    {
        [$w, $h] = $this->size();

        return $orientation === Orientation::Landscape ? [$h, $w] : [$w, $h];
    }
}
