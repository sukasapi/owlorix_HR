<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Enums\Orientation;
use App\Modules\Documents\Enums\Paper;
use Closure;

/**
 * Turns a layout and its values into the HTML dompdf prints (docs/20 section 4.5). Every element is a box placed in
 * millimetres; the editor (resources/js/pages/admin/documents/editor/ElementView.tsx) draws the same boxes, so a
 * change to one belongs in the other.
 *
 * Text may hold `{{group.key}}` variables and `**bold**`. Template text and values are escaped before any markup is
 * added, so nothing a person types becomes HTML.
 */
class DocumentHtml
{
    public const PT_PER_MM = 72 / 25.4;

    public const MM_PER_PT = 25.4 / 72;

    /**
     * @param  array<string, string>  $values
     * @param  array<int, array{data: string, width: int, height: int}>  $assets  data URIs by asset id
     * @param  array{data: string, width: int, height: int}|null  $logo
     * @param  Closure(string, string, bool, bool, float, float): float  $measure  text width in points
     * @param  array<string, float>  $heights  font height per point of size, by font key (see DocumentPdf)
     * @param  array{data: string, width: int, height: int}|null  $letterheadImage  a finished letterhead from
     *                                                                              Pengaturan dokumen, printed in place of the text
     */
    public function __construct(
        private readonly array $values,
        private readonly array $assets,
        private readonly ?array $logo,
        private readonly ?string $qr,
        private readonly Closure $measure,
        private readonly array $heights = [],
        private readonly ?array $letterheadImage = null,
    ) {}

    public function render(array $layout, Paper $paper, Orientation $orientation, bool $revoked = false): string
    {
        [$w, $h] = $paper->sizeFor($orientation);
        $pages = [];
        $count = count($layout['pages'] ?? []);

        foreach ($layout['pages'] ?? [] as $i => $page) {
            $bg = $page['background'] ?? [];
            $inner = '';

            if (($bg['asset_id'] ?? null) !== null && isset($this->assets[$bg['asset_id']])) {
                $inner .= sprintf('<img src="%s" style="position:absolute;left:0;top:0;width:%smm;height:%smm">', $this->assets[$bg['asset_id']]['data'], $w, $h);
            }

            foreach (PeopleTable::pullUp($page['elements'] ?? [], (float) $h, $this->values, PeopleTable::labels(), $this->measure) as $el) {
                if (! ($el['hidden'] ?? false)) {
                    $inner .= $this->element($el);
                }
            }

            if ($revoked) {
                $inner .= sprintf(
                    '<div style="position:absolute;left:0;top:%smm;width:%smm;text-align:center;font-family:docjakarta;font-weight:bold;font-size:64pt;color:#B42318;opacity:0.35;transform:rotate(-24deg)">%s</div>',
                    $h / 2 - 15, $w, e(__('documents::messages.revoked_stamp')),
                );
            }

            $pages[] = sprintf(
                '<div class="page" style="width:%smm;height:%smm;background:%s;%s">%s</div>',
                $w, $h, $bg['color'] ?? '#FFFFFF', $i < $count - 1 ? 'page-break-after:always;' : '', $inner,
            );
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:0}html,body{margin:0;padding:0}'
            .'.page{position:relative;overflow:hidden}'
            .'.el{position:absolute}'
            .'p{margin:0}table{border-collapse:collapse}td,th{padding:0}'
            .'</style></head><body>'.implode('', $pages).'</body></html>';
    }

    private function element(array $el): string
    {
        $box = sprintf('left:%smm;top:%smm;width:%smm;height:%smm;', $el['x'], $el['y'], $el['w'], $el['h']);

        return match ($el['type']) {
            'text' => $this->text($el, $box),
            'rows' => $this->rows($el, $box),
            'image' => $this->image($el),
            'line' => $this->line($el),
            'rect' => $this->rect($el),
            'qr' => $this->qrCode($el),
            'letterhead' => $this->letterhead($el, $box),
            'signature' => $this->signature($el),
            'assessment' => $this->assessment($el, $box),
            'people' => $this->people($el),
            default => '',
        };
    }

    private function text(array $el, string $box): string
    {
        $size = (float) $el['size'];

        if ($el['fit'] ?? false) {
            $size = $this->fitSize($el, $size);
        }

        $style = $box.$this->font($el['font'], $size, (float) $el['line_height'], $el['color'])
            .'text-align:'.$el['align'].';'
            .($el['bold'] ? 'font-weight:bold;' : '')
            .($el['italic'] ? 'font-style:italic;' : '')
            .($el['underline'] ? 'text-decoration:underline;' : '')
            .($el['uppercase'] ? 'text-transform:uppercase;' : '')
            .((float) $el['letter_spacing'] !== 0.0 ? 'letter-spacing:'.$el['letter_spacing'].'pt;' : '');

        return '<div class="el" style="'.$style.'">'.$this->rich((string) $el['content']).'</div>';
    }

    /** Shrinks a one-line text until its longest line fits the box (long names on certificates). */
    private function fitSize(array $el, float $size): float
    {
        $boxPt = (float) $el['w'] * self::PT_PER_MM;
        $lines = preg_split('/\R/', $this->plain((string) $el['content'])) ?: [''];
        $widest = 0.0;

        foreach ($lines as $line) {
            $line = $el['uppercase'] ? mb_strtoupper($line) : $line;
            $widest = max($widest, ($this->measure)($line, $el['font'], (bool) $el['bold'], (bool) $el['italic'], $size, (float) $el['letter_spacing']));
        }

        if ($widest <= $boxPt || $widest <= 0) {
            return $size;
        }

        return max(5.0, floor($size * $boxPt / $widest * 10) / 10);
    }

    private function rows(array $el, string $box): string
    {
        $gap = (float) $el['gap'];
        $body = '';

        foreach ($el['rows'] as $row) {
            $cell = 'vertical-align:top;padding-bottom:'.$gap.'mm;';
            $body .= '<tr>'
                .'<td style="'.$cell.'width:'.$el['label_width'].'mm">'.$this->rich($row['label']).'</td>'
                .'<td style="'.$cell.'width:4mm">:</td>'
                .'<td style="'.$cell.'">'.$this->rich($row['value']).'</td>'
                .'</tr>';
        }

        return '<div class="el" style="'.$box.$this->font($el['font'], (float) $el['size'], (float) $el['line_height'], $el['color']).'">'
            .'<table style="width:100%">'.$body.'</table></div>';
    }

    private function image(array $el): string
    {
        $image = $el['source'] === 'logo' ? $this->logo : ($el['asset_id'] !== null ? ($this->assets[$el['asset_id']] ?? null) : null);

        if ($image === null) {
            return '';
        }

        [$x, $y, $w, $h] = $el['fit'] === 'fill'
            ? [$el['x'], $el['y'], $el['w'], $el['h']]
            : self::contain($el['x'], $el['y'], $el['w'], $el['h'], $image['width'], $image['height']);

        return sprintf('<img class="el" src="%s" style="left:%smm;top:%smm;width:%smm;height:%smm">', $image['data'], $x, $y, $w, $h);
    }

    private function line(array $el): string
    {
        $vertical = $el['h'] > $el['w'];
        $t = (float) $el['thickness'];
        $side = $vertical ? 'border-left' : 'border-top';
        $one = fn (float $x, float $y, float $thickness) => sprintf(
            '<div class="el" style="left:%smm;top:%smm;width:%smm;height:%smm;%s:%spt solid %s"></div>',
            $x, $y, $vertical ? 0 : $el['w'], $vertical ? $el['h'] : 0, $side, $thickness, $el['color'],
        );

        if ($el['style'] !== 'double') {
            return $one($el['x'], $el['y'], $t);
        }

        // Kop surat rule: a thick line with a thin one under it
        $gap = $t * self::MM_PER_PT + 0.6;

        return $one($el['x'], $el['y'], $t).($vertical ? $one($el['x'] + $gap, $el['y'], max(0.25, $t / 3)) : $one($el['x'], $el['y'] + $gap, max(0.25, $t / 3)));
    }

    private function rect(array $el): string
    {
        $stroke = (float) $el['stroke_width'];
        $strokeMm = $stroke * self::MM_PER_PT;

        // dompdf draws the border outside the width, the editor inside (border-box): take the border off here
        return sprintf(
            '<div class="el" style="left:%smm;top:%smm;width:%smm;height:%smm;%s%s%s"></div>',
            $el['x'], $el['y'], max(0, $el['w'] - 2 * $strokeMm), max(0, $el['h'] - 2 * $strokeMm),
            $stroke > 0 ? 'border:'.$stroke.'pt solid '.$el['stroke_color'].';' : '',
            $el['fill'] !== null ? 'background:'.$el['fill'].';' : '',
            $el['radius'] > 0 ? 'border-radius:'.$el['radius'].'mm;' : '',
        );
    }

    private function qrCode(array $el): string
    {
        if ($this->qr === null) {
            return '';
        }

        $size = min($el['w'], $el['h']);

        return sprintf('<img class="el" src="%s" style="left:%smm;top:%smm;width:%smm;height:%smm">', $this->qr, $el['x'], $el['y'], $size, $size);
    }

    private function letterhead(array $el, string $box): string
    {
        $v = $this->values;
        $ruleSpace = $el['rule'] === 'none' ? 0 : 3;

        if ($this->letterheadImage !== null) {
            return $this->letterheadFromImage($el, $ruleSpace);
        }

        $logoCell = '';
        $balance = '';

        if ($el['show_logo'] && $this->logo !== null) {
            $logoH = max(5, $el['h'] - $ruleSpace - 2);
            [, , $lw, $lh] = self::contain(0, 0, 40, $logoH, $this->logo['width'], $this->logo['height']);
            $logoCell = sprintf('<td style="width:%smm;vertical-align:middle"><img src="%s" style="width:%smm;height:%smm"></td>', $lw + 4, $this->logo['data'], $lw, $lh);
            $balance = $el['align'] === 'center' ? sprintf('<td style="width:%smm"></td>', $lw + 4) : '';
        }

        $contact = array_filter([
            $v['studio.phone'] !== '' ? __('documents::messages.letterhead.phone', ['phone' => $v['studio.phone']]) : '',
            $v['studio.email'],
            $v['studio.website'],
        ]);

        $lines = '<div style="font-size:'.$el['name_size'].'pt;font-weight:bold;line-height:'.$this->lineHeight($el['font'], 1.2).'">'.e($v['studio.legal_name']).'</div>';
        foreach (array_filter([$v['studio.address'], implode(' · ', $contact)]) as $line) {
            $lines .= '<div style="font-size:'.$el['info_size'].'pt;line-height:'.$this->lineHeight($el['font'], 1.35).'">'.e($line).'</div>';
        }

        $html = '<div class="el" style="'.$box.'font-family:'.Fonts::family($el['font']).';color:'.$el['color'].'">'
            .sprintf('<table style="width:100%%;height:%smm"><tr>%s<td style="vertical-align:middle;text-align:%s">%s</td>%s</tr></table>', max(1, $el['h'] - $ruleSpace), $logoCell, $el['align'], $lines, $balance)
            .'</div>';

        return $html.$this->letterheadRule($el);
    }

    /** The finished letterhead image, as large as fits above the rule, placed by the element's alignment. */
    private function letterheadFromImage(array $el, float $ruleSpace): string
    {
        $image = $this->letterheadImage;
        [$ix, $iy, $iw, $ih] = self::contain($el['x'], $el['y'], $el['w'], max(1, $el['h'] - $ruleSpace), $image['width'], $image['height']);

        if ($el['align'] === 'left') {
            $ix = $el['x'];
        }

        $html = sprintf('<img class="el" src="%s" style="left:%smm;top:%smm;width:%smm;height:%smm">', $image['data'], $ix, $iy, $iw, $ih);

        return $html.$this->letterheadRule($el);
    }

    /** The line under a letterhead, text or image. */
    private function letterheadRule(array $el): string
    {
        if ($el['rule'] === 'none') {
            return '';
        }

        return $this->line([
            'x' => $el['x'], 'y' => $el['y'] + $el['h'] - 2, 'w' => $el['w'], 'h' => 0,
            'thickness' => $el['rule'] === 'double' ? 2.25 : 1, 'color' => $el['rule_color'], 'style' => $el['rule'],
        ]);
    }

    /** City and date, the signer's title, room to sign (or the signature and stamp), then the name. */
    private function signature(array $el): string
    {
        $v = $this->values;
        $lineMm = (float) $el['size'] * (float) $el['line_height'] * self::MM_PER_PT;
        $font = $this->font($el['font'], (float) $el['size'], (float) $el['line_height'], $el['color']);
        $row = fn (float $y, string $html, string $extra = '') => sprintf(
            '<div class="el" style="left:%smm;top:%smm;width:%smm;%stext-align:%s;%s">%s</div>',
            $el['x'], $y, $el['w'], $font, $el['align'], $extra, $html,
        );

        $y = $el['y'];
        $html = '';

        if ($el['show_date']) {
            $html .= $row($y, e($v['document.city_date']));
            $y += $lineMm;
        }

        $html .= $row($y, e($v['signer.title']));
        $y += $lineMm;
        $space = (float) $el['space'];

        if ($el['mode'] === 'image') {
            $areaX = $el['x'] + match ($el['align']) {
                'left' => 0,
                'right' => max(0, $el['w'] - $space * 2.2),
                default => max(0, ($el['w'] - $space * 2.2) / 2),
            };

            foreach ([['stamp_asset_id', $areaX, $space * 1.1], ['signature_asset_id', $areaX + $space * 0.5, $space * 1.7]] as [$key, $ax, $aw]) {
                $image = $el[$key] !== null ? ($this->assets[$el[$key]] ?? null) : null;
                if ($image !== null) {
                    [$ix, $iy, $iw, $ih] = self::contain($ax, $y, $aw, $space, $image['width'], $image['height']);
                    $html .= sprintf('<img class="el" src="%s" style="left:%smm;top:%smm;width:%smm;height:%smm">', $image['data'], $ix, $iy, $iw, $ih);
                }
            }
        }

        $y += $space;

        return $html.$row($y, e($v['signer.name']), 'font-weight:bold;text-decoration:underline;');
    }

    private function assessment(array $el, string $box): string
    {
        $scores = json_decode($this->values[VariableCatalog::SCORES] ?? '[]', true) ?: [];
        $border = 'border:0.5pt solid '.$el['border_color'].';padding:1.2mm 2mm;';
        $head = fn (string $key) => e(__('documents::messages.assessment.'.$key));
        $rows = '';

        foreach ($scores as $i => $row) {
            $rows .= '<tr><td style="'.$border.'text-align:center">'.($i + 1).'</td><td style="'.$border.'">'.e((string) $row['aspect']).'</td><td style="'.$border.'text-align:center">'.(($row['score'] ?? null) === null ? '' : (int) $row['score']).'</td></tr>';
        }

        $total = fn (string $label, string $value) => '<tr><td colspan="2" style="'.$border.'font-weight:bold">'.$label.'</td><td style="'.$border.'text-align:center;font-weight:bold">'.e($value).'</td></tr>';

        return '<div class="el" style="'.$box.$this->font($el['font'], (float) $el['size'], (float) $el['line_height'], $el['color']).'">'
            .'<table style="width:100%">'
            .'<tr><th style="'.$border.'width:10mm">'.$head('no').'</th><th style="'.$border.'text-align:left">'.$head('aspect').'</th><th style="'.$border.'width:24mm">'.$head('score').'</th></tr>'
            .$rows
            .$total($head('average'), $this->values['assessment.average'] ?? '')
            .$total($head('grade'), $this->values['assessment.grade'] ?? '')
            .'</table></div>';
    }

    /** A recipient list: one table, or two side by side when the names do not fit one (PeopleTable::plan). */
    private function people(array $el): string
    {
        $rows = PeopleTable::rows($this->values);
        $labels = PeopleTable::labels();
        $plan = PeopleTable::plan($el, $rows, $labels, $this->measure);
        $border = $el['borders'] === 'grid' ? 'border:0.5pt solid '.$el['border_color'].';' : '';
        $cell = fn (int $k, string $c) => 'width:'.max(0.1, $plan['widths'][$k] - 2 * PeopleTable::PAD_X).'mm;padding:'.PeopleTable::PAD_Y.'mm '.PeopleTable::PAD_X.'mm;'
            .'vertical-align:top;text-align:'.($c === 'no' ? 'center' : 'left').';'.$border;
        $html = '';
        $start = 0;

        foreach ($plan['chunks'] as $i => $count) {
            $table = '';

            if ($el['header']) {
                $table .= '<tr>'.implode('', array_map(fn (string $c, int $k) => '<th style="'.$cell($k, $c).'font-weight:bold">'.e($labels[$c] ?? '').'</th>', $plan['columns'], array_keys($plan['columns']))).'</tr>';
            }

            foreach (array_slice($rows, $start, $count) as $j => $row) {
                $number = $start + $j + 1;
                $table .= '<tr>'.implode('', array_map(fn (string $c, int $k) => '<td style="'.$cell($k, $c).'">'.e($c === 'no' ? $number.'.' : ($row[$c] ?? '')).'</td>', $plan['columns'], array_keys($plan['columns']))).'</tr>';
            }

            $box = sprintf('left:%smm;top:%smm;width:%smm;height:%smm;', $el['x'] + $i * ($plan['table_width'] + PeopleTable::GAP), $el['y'], $plan['table_width'], $el['h']);
            $html .= '<div class="el" style="'.$box.$this->font($el['font'], $plan['size'], (float) $el['line_height'], $el['color']).'">'
                .'<table style="width:100%">'.$table.'</table></div>';
            $start += $count;
        }

        return $html;
    }

    private function font(string $key, float $size, float $lineHeight, string $color): string
    {
        return 'font-family:'.Fonts::family($key).';font-size:'.$size.'pt;line-height:'.$this->lineHeight($key, $lineHeight).';color:'.$color.';';
    }

    /** The line-height to give dompdf so a line ends up `$lineHeight` times the font size, as in the browser. */
    private function lineHeight(string $key, float $lineHeight): float
    {
        return round($lineHeight / ($this->heights[$key] ?? 1.0), 4);
    }

    /** Template text with variables filled in, escaped, `**bold**` and line breaks kept. */
    public function rich(string $text): string
    {
        $html = e($text);
        $html = preg_replace_callback('/\{\{\s*([a-z_]+\.[a-z0-9_]+)\s*\}\}/', fn ($m) => str_replace('*', '&#42;', e($this->values[$m[1]] ?? '')), $html) ?? $html;
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html) ?? $html;

        return nl2br($html, false);
    }

    /** Template text with variables filled in and markup removed, for measuring. */
    public function plain(string $text): string
    {
        $filled = preg_replace_callback('/\{\{\s*([a-z_]+\.[a-z0-9_]+)\s*\}\}/', fn ($m) => $this->values[$m[1]] ?? '', $text) ?? $text;

        return str_replace('**', '', $filled);
    }

    /** An image of the given pixel size fitted inside a box, centred. @return array{0: float, 1: float, 2: float, 3: float} */
    public static function contain(float $x, float $y, float $w, float $h, int $pw, int $ph): array
    {
        if ($pw <= 0 || $ph <= 0) {
            return [$x, $y, $w, $h];
        }

        $scale = min($w / $pw, $h / $ph);
        $iw = round($pw * $scale, 2);
        $ih = round($ph * $scale, 2);

        return [round($x + ($w - $iw) / 2, 2), round($y + ($h - $ih) / 2, 2), $iw, $ih];
    }
}
