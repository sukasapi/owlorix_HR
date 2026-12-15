<?php

namespace App\Modules\Documents\Services;

use Closure;

/**
 * Lays out a recipient list (the `people` element, docs/20 section 12.8): the columns, their widths, the font size,
 * and whether the list is split into two tables side by side, so twenty names still fit the box the template gives
 * them. The editor runs the same steps with the browser's text widths (editor/peopleTable.ts), so the canvas and the
 * PDF agree. Sizes in millimetres, font sizes in points.
 */
final class PeopleTable
{
    /** Columns a list can show besides the number and the name, in print order. */
    public const COLUMNS = ['student_number', 'program', 'institution', 'division', 'period'];

    public const PAD_X = 1.5;

    public const PAD_Y = 0.7;

    /** Space between the two tables of a split list. */
    public const GAP = 5.0;

    public const MIN_SIZE = 7.0;

    /** Elements ending within this distance of the page's bottom edge (a footer) stay put when a short list pulls the rest up. */
    public const FOOT = 15.0;

    /** One table may shrink to this share of its font size; past that the list is split in two, if allowed. */
    public const SHRINK = 0.85;

    /** Text is measured once at this size; widths at another size scale with it. */
    private const REFERENCE = 10.0;

    /** Room added to each column beyond its text (mm): a text exactly as wide as its cell wraps on rounding. */
    private const SLACK = 0.4;

    /**
     * @param  list<array<string, string>>  $rows  keyed like VariableCatalog::PEOPLE_COLUMNS
     * @param  array<string, string>  $labels  heading per column, `no` included
     * @param  Closure(string, string, bool, bool, float, float): float  $measure  text width in points
     * @return array{split: int, size: float, fits: bool, height: float, columns: list<string>, widths: list<float>, table_width: float, chunks: list<int>}
     */
    public static function plan(array $el, array $rows, array $labels, Closure $measure): array
    {
        $columns = self::columns($el);
        $header = (bool) ($el['header'] ?? true);
        $n = count($rows);
        $width = fn (string $text, bool $bold) => $text === '' ? 0.0 : $measure($text, (string) $el['font'], $bold, false, self::REFERENCE, 0.0) * DocumentHtml::MM_PER_PT;
        $space = $width('a a', false) - 2 * $width('a', false);

        // Each cell as the widths of its words at the reference size, so wrapping can be counted at any size
        $words = fn (string $text, bool $bold) => array_map(fn (string $w) => $width($w, $bold), preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $head = array_map(fn (string $c) => $words((string) ($labels[$c] ?? ''), true), $columns);
        $body = [];
        foreach ($rows as $i => $row) {
            $body[] = array_map(fn (string $c) => $words($c === 'no' ? ($i + 1).'.' : (string) ($row[$c] ?? ''), false), $columns);
        }

        $natural = [];
        foreach ($columns as $k => $c) {
            $widest = array_sum($head[$k]) + max(0, count($head[$k]) - 1) * $space;
            foreach ($body as $cells) {
                $widest = max($widest, array_sum($cells[$k]) + max(0, count($cells[$k]) - 1) * $space);
            }
            $natural[$k] = $widest;
        }

        $try = function (int $split, float $size) use ($el, $columns, $header, $n, $head, $body, $natural, $space) {
            $tableWidth = $split === 1 ? (float) $el['w'] : ((float) $el['w'] - self::GAP) / 2;
            $widths = self::widths($natural, $size, $tableWidth);
            $lineHeight = $size * (float) $el['line_height'] * DocumentHtml::MM_PER_PT;
            $rowHeight = fn (array $cells) => max(array_map(fn (array $ws, int $k) => self::lines($ws, $space, $widths[$k] - 2 * self::PAD_X, $size / self::REFERENCE), $cells, array_keys($cells))) * $lineHeight + 2 * self::PAD_Y;
            $chunks = $split === 1 ? [$n] : [(int) ceil($n / 2), $n - (int) ceil($n / 2)];
            $start = 0;
            $tallest = 0.0;

            foreach ($chunks as $count) {
                $height = $header ? $rowHeight($head) : 0.0;
                foreach (array_slice($body, $start, $count) as $cells) {
                    $height += $rowHeight($cells);
                }
                $tallest = max($tallest, $height);
                $start += $count;
            }

            return ['split' => $split, 'size' => $size, 'fits' => $tallest <= (float) $el['h'] + 0.01, 'height' => round($tallest, 3), 'columns' => $columns, 'widths' => $widths, 'table_width' => $tableWidth, 'chunks' => $chunks];
        };

        $base = (float) $el['size'];
        $canSplit = (bool) ($el['split'] ?? true) && $n > 1;
        $floor = $canSplit ? max(self::MIN_SIZE, $base * self::SHRINK) : self::MIN_SIZE;

        foreach (self::sizes($base, $floor) as $size) {
            $plan = $try(1, $size);
            if ($plan['fits']) {
                return $plan;
            }
        }

        if ($canSplit) {
            foreach (self::sizes($base, self::MIN_SIZE) as $size) {
                $plan = $try(2, $size);
                if ($plan['fits']) {
                    return $plan;
                }
            }
        }

        return $try($canSplit ? 2 : 1, min($base, self::MIN_SIZE));
    }

    /**
     * A page's elements with everything below a short list moved up by the room the list leaves, so the closing and
     * the signature follow the last name. Footers in the bottom FOOT millimetres keep their place.
     *
     * @param  list<array<string, mixed>>  $elements
     * @param  array<string, string>  $values
     * @param  array<string, string>  $labels
     * @param  Closure(string, string, bool, bool, float, float): float  $measure
     * @return list<array<string, mixed>>
     */
    public static function pullUp(array $elements, float $pageHeight, array $values, array $labels, Closure $measure): array
    {
        $rows = null;
        $moves = [];

        foreach ($elements as $el) {
            if (($el['type'] ?? '') !== 'people' || ($el['hidden'] ?? false) || ! ($el['pull_up'] ?? true)) {
                continue;
            }
            $rows ??= self::rows($values);
            $room = (float) $el['h'] - self::plan($el, $rows, $labels, $measure)['height'];
            if ($room > 0.5) {
                $moves[] = [(float) $el['y'] + (float) $el['h'], $room];
            }
        }

        if ($moves === []) {
            return $elements;
        }

        return array_map(function (array $el) use ($moves, $pageHeight) {
            if (($el['type'] ?? '') === 'people' || (float) $el['y'] + (float) $el['h'] > $pageHeight - self::FOOT) {
                return $el;
            }
            foreach ($moves as [$bottom, $room]) {
                if ((float) $el['y'] >= $bottom - 0.01) {
                    $el['y'] = round((float) $el['y'] - $room, 2);
                }
            }

            return $el;
        }, $elements);
    }

    /** The number column, the name, then the chosen columns. @return list<string> */
    public static function columns(array $el): array
    {
        return ['no', 'name', ...array_values(array_intersect(self::COLUMNS, (array) ($el['columns'] ?? [])))];
    }

    /**
     * Rows of the list: the people of a letter for many, or else the one recipient from the document's values.
     *
     * @param  array<string, string>  $values
     * @return list<array<string, string>>
     */
    public static function rows(array $values): array
    {
        $rows = json_decode($values[VariableCatalog::PEOPLE] ?? '', true);

        if (is_array($rows) && $rows !== []) {
            return array_values(array_map(fn ($row) => array_map(fn ($v) => (string) $v, is_array($row) ? $row : []), $rows));
        }

        return [array_map(fn (string $key) => (string) ($values[$key] ?? ''), VariableCatalog::PEOPLE_COLUMNS)];
    }

    /** Column headings, in the given language or the current one. @return array<string, string> */
    public static function labels(?string $locale = null): array
    {
        return collect(['no', 'name', ...self::COLUMNS])->mapWithKeys(fn (string $c) => [$c => __('documents::messages.people.'.$c, [], $locale)])->all();
    }

    /**
     * Column widths in mm: each column as wide as its longest text, the rest of the table width to the name; when the
     * texts are wider than the table, every column but the number shrinks by the same share.
     *
     * @param  array<int, float>  $natural  text widths at the reference size
     * @return list<float>
     */
    private static function widths(array $natural, float $size, float $tableWidth): array
    {
        $widths = array_map(fn (float $w) => $w * $size / self::REFERENCE + 2 * self::PAD_X + self::SLACK, array_values($natural));
        $rest = $tableWidth - $widths[0];
        $others = array_sum(array_slice($widths, 1));

        if ($others <= $rest) {
            $widths[1] += $rest - $others;
        } else {
            foreach (array_keys($widths) as $k) {
                if ($k > 0) {
                    $widths[$k] *= $rest / $others;
                }
            }
        }

        return array_map(fn (float $w) => round($w, 3), $widths);
    }

    /** Lines a cell takes when its words wrap at the given inner width. @param  list<float>  $words */
    private static function lines(array $words, float $space, float $inner, float $scale): int
    {
        $lines = 1;
        $line = 0.0;

        foreach ($words as $word) {
            $w = $word * $scale;
            if ($line === 0.0) {
                $line = $w;
            } elseif ($line + $space * $scale + $w <= $inner + 0.001) {
                $line += $space * $scale + $w;
            } else {
                $lines++;
                $line = $w;
            }
        }

        return $lines;
    }

    /** Font sizes from the template's size down to the floor, in half points. @return list<float> */
    private static function sizes(float $from, float $floor): array
    {
        $sizes = [];
        for ($s = $from; $s >= $floor - 0.001; $s = round($s - 0.5, 2)) {
            $sizes[] = $s;
        }

        return $sizes === [] ? [$from] : $sizes;
    }
}
