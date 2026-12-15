<?php

namespace App\Modules\Documents\Templates;

use App\Modules\Documents\Services\LetterNumber;

/**
 * Starting templates seeded with the Documents tables (docs/20 section 4.4). Letters follow the usual Indonesian
 * layout: letterhead with a double rule, title and number, "Yang bertanda tangan", the data as label : value rows,
 * body, then city, date, title, room to sign, and the name. The signer is left empty on purpose: the studio fills it
 * in the editor, and nothing is issued until it is.
 *
 * The acceptance letter is one letter for everyone the campus sent (docs/20 section 12.8): addressed to the sending
 * institution, with the names and student numbers in a recipient list.
 */
class DefaultTemplates
{
    private const INK = '#1D2939';

    private const HEADING = '#13212F';

    private const MUTED = '#5B6676';

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return [self::certificate(), self::completionLetter(), self::acceptanceLetter(), self::assessmentSheet()];
    }

    private static function base(string $name, string $kind, string $series, string $orientation, array $elements, bool $oneForAll = false): array
    {
        return [
            'name' => $name,
            'one_for_all' => $oneForAll,
            'kind' => $kind,
            'audience' => 'intern',
            'paper' => 'a4',
            'orientation' => $orientation,
            'locale' => 'id',
            'number_series' => $series,
            'number_format' => LetterNumber::DEFAULT_FORMAT,
            'signer_name' => null,
            'signer_title' => null,
            'manual_fields' => [],
            'layout' => ['pages' => [['background' => ['color' => '#FFFFFF', 'asset_id' => null], 'elements' => self::ids($elements)]]],
        ];
    }

    private static function certificate(): array
    {
        return self::base('Sertifikat magang', 'certificate', 'SERT-MAG', 'landscape', [
            self::rect(8, 8, 281, 194, '#0F7383', 2, 'Bingkai luar'),
            self::rect(11.5, 11.5, 274, 187, '#C99A33', 0.75, 'Bingkai dalam'),
            ['type' => 'image', 'name' => 'Logo', 'source' => 'logo', 'asset_id' => null, 'fit' => 'contain', 'x' => 128.5, 'y' => 20, 'w' => 40, 'h' => 20],
            self::text(20, 44, 257, 17, 'SERTIFIKAT', ['font' => 'playfair', 'size' => 34, 'bold' => true, 'align' => 'center', 'letter_spacing' => 5, 'color' => self::HEADING, 'name' => 'Judul']),
            self::text(20, 64.5, 257, 6, 'Nomor: {{document.number}}', ['size' => 10, 'align' => 'center', 'color' => self::MUTED, 'name' => 'Nomor']),
            self::text(20, 76, 257, 7, 'Diberikan kepada', ['size' => 12, 'align' => 'center', 'name' => 'Pengantar']),
            self::text(38.5, 84, 220, 22, '{{person.name}}', ['font' => 'greatvibes', 'size' => 42, 'align' => 'center', 'fit' => true, 'line_height' => 1.2, 'color' => self::HEADING, 'name' => 'Nama penerima']),
            ['type' => 'line', 'name' => 'Garis nama', 'x' => 78.5, 'y' => 108, 'w' => 140, 'h' => 0.5, 'color' => '#C99A33', 'thickness' => 0.75, 'style' => 'single'],
            self::text(43.5, 114, 210, 26, 'yang telah menyelesaikan magang di **{{studio.name}}**, divisi {{internship.division}}, sejak {{internship.starts_on}} sampai {{internship.ends_on}}, sebagai peserta dari {{internship.institution}}.', ['size' => 12, 'align' => 'center', 'line_height' => 1.5, 'name' => 'Isi']),
            self::signature(187, 146, 80, 44, 'jakarta', 11, 18, true),
            ['type' => 'qr', 'name' => 'QR verifikasi', 'x' => 26, 'y' => 158, 'w' => 24, 'h' => 24],
            self::text(53, 166, 55, 10, 'Pindai kode ini untuk memeriksa keaslian sertifikat.', ['size' => 8, 'color' => self::MUTED, 'line_height' => 1.3, 'name' => 'Keterangan QR']),
        ]);
    }

    private static function completionLetter(): array
    {
        return self::base('Surat keterangan selesai magang', 'letter', 'SKM', 'portrait', [
            self::letterhead(),
            self::text(25, 54, 160, 8, 'SURAT KETERANGAN SELESAI MAGANG', ['font' => 'tinos', 'size' => 14, 'bold' => true, 'underline' => true, 'align' => 'center', 'color' => self::HEADING, 'name' => 'Judul']),
            self::text(25, 61, 160, 6, 'Nomor: {{document.number}}', ['font' => 'tinos', 'size' => 12, 'align' => 'center', 'name' => 'Nomor']),
            self::text(25, 76, 160, 6, 'Yang bertanda tangan di bawah ini:', ['font' => 'tinos', 'size' => 12, 'name' => 'Pembuka']),
            self::rows(32, 84, 153, 20, [['Nama', '{{signer.name}}'], ['Jabatan', '{{signer.title}}'], ['Instansi', '{{studio.legal_name}}']], 'Penanda tangan'),
            self::text(25, 107, 160, 6, 'menerangkan bahwa:', ['font' => 'tinos', 'size' => 12, 'name' => 'Penghubung']),
            self::rows(32, 115, 153, 26, [['Nama', '{{person.name}}'], ['NIM/NIS', '{{internship.student_number}}'], ['Program studi', '{{internship.program}}'], ['Asal', '{{internship.institution}}']], 'Data pemagang'),
            self::text(25, 145, 160, 34, "telah menyelesaikan magang di {{studio.legal_name}} pada divisi {{internship.division}} sejak {{internship.starts_on}} sampai {{internship.ends_on}} ({{internship.duration}}).\n\nSurat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.", ['font' => 'tinos', 'size' => 12, 'align' => 'justify', 'line_height' => 1.5, 'name' => 'Isi']),
            self::signature(110, 184, 80, 45, 'tinos', 12, 22, true),
            ['type' => 'qr', 'name' => 'QR verifikasi', 'x' => 25, 'y' => 252, 'w' => 22, 'h' => 22],
            self::text(50, 258, 60, 10, 'Pindai kode ini untuk memeriksa keaslian surat.', ['size' => 8, 'color' => self::MUTED, 'line_height' => 1.3, 'name' => 'Keterangan QR']),
        ]);
    }

    private static function acceptanceLetter(): array
    {
        return self::base('Surat penerimaan magang', 'letter', 'SPM', 'portrait', [
            self::letterhead(),
            self::rows(25, 52, 95, 20, [['Nomor', '{{document.number}}'], ['Lampiran', '-'], ['Perihal', '**Penerimaan magang**']], 'Nomor dan perihal', 22),
            self::text(120, 52, 65, 6, '{{document.city_date}}', ['font' => 'tinos', 'size' => 12, 'align' => 'right', 'name' => 'Tanggal']),
            self::text(25, 76, 120, 28, "Kepada Yth.\n**{{internship.sender_institution}}**\ndi tempat", ['font' => 'tinos', 'size' => 12, 'name' => 'Tujuan']),
            self::text(25, 107, 160, 32, "Dengan hormat,\nMenanggapi surat nomor {{internship.request_letter_number}} tentang permohonan magang, dengan ini kami menerima nama-nama berikut untuk melaksanakan magang di {{studio.legal_name}} sejak {{internship.starts_on}} sampai {{internship.ends_on}}:", ['font' => 'tinos', 'size' => 12, 'align' => 'justify', 'line_height' => 1.5, 'name' => 'Pembuka']),
            self::people(25, 141, 160, 76, ['student_number']),
            self::text(25, 220, 160, 14, 'Demikian surat ini kami sampaikan. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.', ['font' => 'tinos', 'size' => 12, 'align' => 'justify', 'line_height' => 1.5, 'name' => 'Penutup']),
            self::signature(110, 237, 80, 40, 'tinos', 12, 22, false),
            ['type' => 'qr', 'name' => 'QR verifikasi', 'x' => 25, 'y' => 252, 'w' => 22, 'h' => 22],
            self::text(50, 258, 55, 10, 'Pindai kode ini untuk memeriksa keaslian surat.', ['size' => 8, 'color' => self::MUTED, 'line_height' => 1.3, 'name' => 'Keterangan QR']),
        ], true);
    }

    private static function assessmentSheet(): array
    {
        return self::base('Lembar penilaian magang', 'form', 'PNM', 'portrait', [
            self::letterhead(),
            self::text(25, 54, 160, 8, 'LEMBAR PENILAIAN MAGANG', ['font' => 'tinos', 'size' => 14, 'bold' => true, 'align' => 'center', 'color' => self::HEADING, 'name' => 'Judul']),
            self::text(25, 61, 160, 6, 'Nomor: {{document.number}}', ['font' => 'tinos', 'size' => 12, 'align' => 'center', 'name' => 'Nomor']),
            self::rows(25, 74, 160, 33, [['Nama', '{{person.name}}'], ['NIM/NIS', '{{internship.student_number}}'], ['Asal', '{{internship.institution}}'], ['Divisi', '{{internship.division}}'], ['Periode', '{{internship.period}}']], 'Data pemagang', 30),
            ['type' => 'assessment', 'name' => 'Tabel nilai', 'x' => 25, 'y' => 112, 'w' => 160, 'h' => 75, 'font' => 'tinos', 'size' => 11, 'color' => self::INK, 'line_height' => 1.3, 'border_color' => self::MUTED],
            self::signature(110, 200, 80, 45, 'tinos', 12, 22, true),
            ['type' => 'qr', 'name' => 'QR verifikasi', 'x' => 25, 'y' => 252, 'w' => 22, 'h' => 22],
            self::text(50, 258, 60, 10, 'Pindai kode ini untuk memeriksa keaslian lembar ini.', ['size' => 8, 'color' => self::MUTED, 'line_height' => 1.3, 'name' => 'Keterangan QR']),
        ]);
    }

    private static function letterhead(): array
    {
        return ['type' => 'letterhead', 'name' => 'Kop surat', 'x' => 20, 'y' => 12, 'w' => 170, 'h' => 32, 'font' => 'tinos', 'color' => self::HEADING, 'align' => 'center', 'show_logo' => true, 'name_size' => 16, 'info_size' => 10, 'rule' => 'double', 'rule_color' => self::HEADING];
    }

    private static function text(float $x, float $y, float $w, float $h, string $content, array $style = []): array
    {
        return array_merge([
            'type' => 'text', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'content' => $content,
            'font' => 'jakarta', 'size' => 11, 'color' => self::INK, 'line_height' => 1.4, 'bold' => false, 'italic' => false,
            'underline' => false, 'uppercase' => false, 'align' => 'left', 'letter_spacing' => 0, 'fit' => false,
        ], $style);
    }

    /** @param  list<array{0: string, 1: string}>  $rows */
    private static function rows(float $x, float $y, float $w, float $h, array $rows, string $name, float $labelWidth = 35): array
    {
        return [
            'type' => 'rows', 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'rows' => array_map(fn (array $r) => ['label' => $r[0], 'value' => $r[1]], $rows),
            'label_width' => $labelWidth, 'gap' => 0.5, 'font' => 'tinos', 'size' => 12, 'color' => self::INK, 'line_height' => 1.4,
        ];
    }

    /** @param  list<string>  $columns */
    private static function people(float $x, float $y, float $w, float $h, array $columns): array
    {
        return [
            'type' => 'people', 'name' => 'Daftar penerima', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'font' => 'tinos', 'size' => 12, 'color' => self::INK, 'line_height' => 1.3,
            'columns' => $columns, 'header' => true, 'borders' => 'grid', 'border_color' => self::MUTED, 'split' => true, 'pull_up' => true,
        ];
    }

    private static function rect(float $x, float $y, float $w, float $h, string $color, float $width, string $name): array
    {
        return ['type' => 'rect', 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'stroke_color' => $color, 'stroke_width' => $width, 'fill' => null, 'radius' => 0];
    }

    private static function signature(float $x, float $y, float $w, float $h, string $font, float $size, float $space, bool $showDate): array
    {
        return [
            'type' => 'signature', 'name' => 'Tanda tangan', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'font' => $font, 'size' => $size, 'color' => self::INK, 'line_height' => 1.4, 'align' => 'center',
            'show_date' => $showDate, 'mode' => 'wet', 'signature_asset_id' => null, 'stamp_asset_id' => null, 'space' => $space,
        ];
    }

    /** @param  list<array<string, mixed>>  $elements */
    private static function ids(array $elements): array
    {
        return array_map(fn (array $el, int $i) => ['id' => 'el'.($i + 1), 'locked' => false, 'hidden' => false, ...$el], $elements, array_keys($elements));
    }
}
