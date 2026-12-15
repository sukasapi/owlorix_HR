<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\DocumentAsset;
use Illuminate\Support\Str;

/**
 * The shape of a template layout (docs/20 section 4.2). Every layout from the editor passes through clean(): unknown
 * element types and properties are dropped, numbers are held to their range, colors must be #RRGGBB, and images must
 * point to an uploaded asset. Sizes are millimetres, font sizes points.
 */
class LayoutRules
{
    public const TYPES = ['text', 'rows', 'image', 'line', 'rect', 'qr', 'letterhead', 'signature', 'assessment', 'people'];

    public const MAX_PAGES = 5;

    public const MAX_ELEMENTS = 150;

    /** @return array{pages: list<array{background: array{color: string, asset_id: ?int}, elements: list<array<string, mixed>>}>} */
    public static function clean(mixed $layout): array
    {
        $pages = is_array($layout) && is_array($layout['pages'] ?? null) ? array_slice(array_values($layout['pages']), 0, self::MAX_PAGES) : [];
        $assetIds = self::assetIds(['pages' => $pages]) === [] ? [] : DocumentAsset::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $out = [];

        foreach ($pages as $page) {
            $page = is_array($page) ? $page : [];
            $background = is_array($page['background'] ?? null) ? $page['background'] : [];
            $elements = [];

            foreach (array_slice(is_array($page['elements'] ?? null) ? array_values($page['elements']) : [], 0, self::MAX_ELEMENTS) as $el) {
                if (is_array($el) && in_array($el['type'] ?? null, self::TYPES, true)) {
                    $elements[] = self::element($el, $assetIds);
                }
            }

            $out[] = [
                'background' => [
                    'color' => self::color($background['color'] ?? null, '#FFFFFF'),
                    'asset_id' => self::asset($background['asset_id'] ?? null, $assetIds),
                ],
                'elements' => self::uniqueIds($elements),
            ];
        }

        if ($out === []) {
            $out[] = ['background' => ['color' => '#FFFFFF', 'asset_id' => null], 'elements' => []];
        }

        return ['pages' => $out];
    }

    /** @param  list<int>  $assetIds */
    private static function element(array $el, array $assetIds): array
    {
        $type = $el['type'];
        $base = [
            'id' => is_string($el['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $el['id']) ? $el['id'] : Str::lower(Str::random(10)),
            'type' => $type,
            'name' => Str::limit(trim((string) ($el['name'] ?? '')), 60, ''),
            'x' => self::num($el['x'] ?? 0, -50, 450),
            'y' => self::num($el['y'] ?? 0, -50, 450),
            'w' => self::num($el['w'] ?? 50, 1, 450),
            'h' => self::num($el['h'] ?? 10, 0.5, 450),
            'locked' => (bool) ($el['locked'] ?? false),
            'hidden' => (bool) ($el['hidden'] ?? false),
        ];

        $text = fn () => [
            'font' => self::font($el['font'] ?? null),
            'size' => self::num($el['size'] ?? 11, 5, 120),
            'color' => self::color($el['color'] ?? null, '#1D2939'),
            'line_height' => self::num($el['line_height'] ?? 1.4, 0.8, 3),
        ];

        return $base + match ($type) {
            'text' => $text() + [
                'content' => Str::limit((string) ($el['content'] ?? ''), 4000, ''),
                'bold' => (bool) ($el['bold'] ?? false),
                'italic' => (bool) ($el['italic'] ?? false),
                'underline' => (bool) ($el['underline'] ?? false),
                'uppercase' => (bool) ($el['uppercase'] ?? false),
                'align' => self::pick($el['align'] ?? null, ['left', 'center', 'right', 'justify'], 'left'),
                'letter_spacing' => self::num($el['letter_spacing'] ?? 0, -2, 20),
                'fit' => (bool) ($el['fit'] ?? false),
            ],
            'rows' => $text() + [
                'rows' => collect(is_array($el['rows'] ?? null) ? $el['rows'] : [])->take(20)->map(fn ($row) => [
                    'label' => Str::limit((string) (is_array($row) ? ($row['label'] ?? '') : ''), 200, ''),
                    'value' => Str::limit((string) (is_array($row) ? ($row['value'] ?? '') : ''), 400, ''),
                ])->values()->all(),
                'label_width' => self::num($el['label_width'] ?? 40, 5, 200),
                'gap' => self::num($el['gap'] ?? 1, 0, 10),
            ],
            'image' => [
                'source' => self::pick($el['source'] ?? null, ['asset', 'logo'], 'asset'),
                'asset_id' => self::asset($el['asset_id'] ?? null, $assetIds),
                'fit' => self::pick($el['fit'] ?? null, ['contain', 'fill'], 'contain'),
            ],
            'line' => [
                'color' => self::color($el['color'] ?? null, '#1D2939'),
                'thickness' => self::num($el['thickness'] ?? 1, 0.25, 10),
                'style' => self::pick($el['style'] ?? null, ['single', 'double'], 'single'),
            ],
            'rect' => [
                'stroke_color' => self::color($el['stroke_color'] ?? null, '#1D2939'),
                'stroke_width' => self::num($el['stroke_width'] ?? 1, 0, 10),
                'fill' => isset($el['fill']) && $el['fill'] !== '' && $el['fill'] !== null ? self::color($el['fill'], '#FFFFFF') : null,
                'radius' => self::num($el['radius'] ?? 0, 0, 50),
            ],
            // Black on white only: scanners read that best
            'qr' => [],
            'letterhead' => [
                'font' => self::font($el['font'] ?? null),
                'color' => self::color($el['color'] ?? null, '#13212F'),
                'align' => self::pick($el['align'] ?? null, ['left', 'center'], 'center'),
                'show_logo' => (bool) ($el['show_logo'] ?? true),
                'name_size' => self::num($el['name_size'] ?? 16, 8, 40),
                'info_size' => self::num($el['info_size'] ?? 9, 6, 20),
                'rule' => self::pick($el['rule'] ?? null, ['none', 'single', 'double'], 'double'),
                'rule_color' => self::color($el['rule_color'] ?? null, '#13212F'),
            ],
            'signature' => $text() + [
                'align' => self::pick($el['align'] ?? null, ['left', 'center', 'right'], 'center'),
                'show_date' => (bool) ($el['show_date'] ?? true),
                'mode' => self::pick($el['mode'] ?? null, ['image', 'wet'], 'wet'),
                'signature_asset_id' => self::asset($el['signature_asset_id'] ?? null, $assetIds),
                'stamp_asset_id' => self::asset($el['stamp_asset_id'] ?? null, $assetIds),
                'space' => self::num($el['space'] ?? 22, 8, 60),
            ],
            'assessment' => $text() + [
                'border_color' => self::color($el['border_color'] ?? null, '#5B6676'),
            ],
            // Recipient list: number and name always, other columns as chosen (docs/20 section 12.8)
            'people' => $text() + [
                'columns' => array_values(array_intersect(PeopleTable::COLUMNS, is_array($el['columns'] ?? null) ? $el['columns'] : ['student_number'])),
                'header' => (bool) ($el['header'] ?? true),
                'borders' => self::pick($el['borders'] ?? null, ['grid', 'none'], 'grid'),
                'border_color' => self::color($el['border_color'] ?? null, '#5B6676'),
                'split' => (bool) ($el['split'] ?? true),
                'pull_up' => (bool) ($el['pull_up'] ?? true),
            ],
        };
    }

    /** Asset ids an element or page uses, so an asset in use is never deleted. @return list<int> */
    public static function assetIds(array $layout): array
    {
        $ids = [];

        foreach ($layout['pages'] ?? [] as $page) {
            if (! is_array($page)) {
                continue;
            }
            $ids[] = is_array($page['background'] ?? null) ? ($page['background']['asset_id'] ?? null) : null;
            foreach (is_array($page['elements'] ?? null) ? $page['elements'] : [] as $el) {
                if (is_array($el)) {
                    array_push($ids, $el['asset_id'] ?? null, $el['signature_asset_id'] ?? null, $el['stamp_asset_id'] ?? null);
                }
            }
        }

        return array_values(array_unique(array_filter(array_map(fn ($id) => is_numeric($id) ? (int) $id : null, $ids))));
    }

    /** @param  list<array<string, mixed>>  $elements */
    private static function uniqueIds(array $elements): array
    {
        $seen = [];

        foreach ($elements as $i => $el) {
            if (isset($seen[$el['id']])) {
                $elements[$i]['id'] = Str::lower(Str::random(10));
            }
            $seen[$elements[$i]['id']] = true;
        }

        return $elements;
    }

    private static function num(mixed $value, float $min, float $max): float
    {
        $n = is_numeric($value) ? (float) $value : $min;

        return round(max($min, min($max, $n)), 2);
    }

    private static function color(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? strtoupper($value) : $fallback;
    }

    /** @param  list<string>  $allowed */
    private static function pick(mixed $value, array $allowed, string $fallback): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
    }

    private static function font(mixed $value): string
    {
        return is_string($value) && isset(Fonts::LIST[$value]) ? $value : 'jakarta';
    }

    /** @param  list<int>  $assetIds */
    private static function asset(mixed $value, array $assetIds): ?int
    {
        return is_numeric($value) && in_array((int) $value, $assetIds, true) ? (int) $value : null;
    }
}
