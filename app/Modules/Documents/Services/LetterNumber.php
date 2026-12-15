<?php

namespace App\Modules\Documents\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Letter numbers (docs/20 section 6). A format such as `{n:3}/{seri}/{kode}/{romawi}/{tahun}` gives
 * 007/SKM/OCL/XII/2026. Each series counts from 1 every year; numbers of revoked documents are not used again.
 */
class LetterNumber
{
    public const DEFAULT_FORMAT = '{n:3}/{seri}/{kode}/{romawi}/{tahun}';

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function __construct(private readonly DocumentSettings $settings) {}

    public function format(string $format, int $sequence, string $series, CarbonInterface $date): string
    {
        $text = preg_replace_callback('/\{n(?::([1-6]))?\}/', fn ($m) => str_pad((string) $sequence, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), $format) ?? $format;

        return strtr($text, [
            '{seri}' => $series,
            '{kode}' => $this->settings->text('org_code'),
            '{romawi}' => self::ROMAN[(int) $date->format('n')],
            '{bulan}' => $date->format('m'),
            '{tahun}' => $date->format('Y'),
        ]);
    }

    /** A format is usable when it has the running number and the year, and nothing but the known parts in braces. */
    public static function valid(string $format): bool
    {
        if (! preg_match('/\{n(?::[1-6])?\}/', $format) || ! str_contains($format, '{tahun}')) {
            return false;
        }

        $rest = preg_replace('/\{n(?::[1-6])?\}|\{seri\}|\{kode\}|\{romawi\}|\{bulan\}|\{tahun\}/', '', $format) ?? '';

        return ! str_contains($rest, '{') && ! str_contains($rest, '}');
    }

    /** The number the next document of this series would get, without taking it (previews). */
    public function peek(string $series, int $year): int
    {
        return (int) DB::table('document_number_counters')->where('series', $series)->where('year', $year)->value('last_number') + 1;
    }

    /** Takes the next number of the series. Call inside a transaction: the counter row stays locked until commit. */
    public function take(string $series, int $year): int
    {
        DB::table('document_number_counters')->insertOrIgnore(['series' => $series, 'year' => $year, 'last_number' => 0]);

        $last = (int) DB::table('document_number_counters')->where('series', $series)->where('year', $year)->lockForUpdate()->value('last_number');

        DB::table('document_number_counters')->where('series', $series)->where('year', $year)->update(['last_number' => $last + 1]);

        return $last + 1;
    }
}
