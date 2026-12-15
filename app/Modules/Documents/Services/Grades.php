<?php

namespace App\Modules\Documents\Services;

/**
 * Intern scores 0 to 100 turned into an average and a grade (docs/20 section 3). The bands follow the common campus
 * scale; the owner can ask to change them.
 */
class Grades
{
    /** @var list<array{min: int, id: string, en: string}> */
    public const BANDS = [
        ['min' => 85, 'id' => 'Sangat baik', 'en' => 'Excellent'],
        ['min' => 75, 'id' => 'Baik', 'en' => 'Good'],
        ['min' => 60, 'id' => 'Cukup', 'en' => 'Fair'],
        ['min' => 0, 'id' => 'Kurang', 'en' => 'Needs improvement'],
    ];

    /** @param  list<array{aspect: string, score: int}>  $scores */
    public static function average(array $scores): ?float
    {
        if ($scores === []) {
            return null;
        }

        return round(array_sum(array_column($scores, 'score')) / count($scores), 1);
    }

    public static function grade(?float $average, string $locale): string
    {
        if ($average === null) {
            return '';
        }

        foreach (self::BANDS as $band) {
            if ($average >= $band['min']) {
                return $band[$locale === 'en' ? 'en' : 'id'];
            }
        }

        return '';
    }
}
