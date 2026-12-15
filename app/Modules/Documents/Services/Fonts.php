<?php

namespace App\Modules\Documents\Services;

/**
 * Fonts of the document builder (docs/20 section 4.5). The same TTF files in public/fonts/documents are loaded by the
 * editor (@font-face) and by dompdf, so the PDF matches the editor. Licences sit next to the files.
 */
class Fonts
{
    /** key => [family name used in CSS and dompdf, files by weight and style] */
    public const LIST = [
        // The app font (DESIGN.md): modern certificates and studio letters
        'jakarta' => ['family' => 'docjakarta', 'label' => 'Plus Jakarta Sans', 'files' => [
            'normal' => 'PlusJakartaSans-Regular.ttf', 'bold' => 'PlusJakartaSans-Bold.ttf',
            'italic' => 'PlusJakartaSans-Italic.ttf', 'bold_italic' => 'PlusJakartaSans-BoldItalic.ttf',
        ]],
        // Same widths as Times New Roman, the usual face of Indonesian formal letters
        'tinos' => ['family' => 'doctinos', 'label' => 'Tinos (Times)', 'files' => [
            'normal' => 'Tinos-Regular.ttf', 'bold' => 'Tinos-Bold.ttf',
            'italic' => 'Tinos-Italic.ttf', 'bold_italic' => 'Tinos-BoldItalic.ttf',
        ]],
        // Display serif for certificate titles
        'playfair' => ['family' => 'docplayfair', 'label' => 'Playfair Display', 'files' => [
            'normal' => 'PlayfairDisplay-Regular.ttf', 'bold' => 'PlayfairDisplay-Bold.ttf',
            'italic' => 'PlayfairDisplay-Italic.ttf', 'bold_italic' => 'PlayfairDisplay-BoldItalic.ttf',
        ]],
        // Script for the recipient's name on a certificate; it has one weight, so bold and italic use the same file
        'greatvibes' => ['family' => 'docgreatvibes', 'label' => 'Great Vibes', 'files' => [
            'normal' => 'GreatVibes-Regular.ttf', 'bold' => 'GreatVibes-Regular.ttf',
            'italic' => 'GreatVibes-Regular.ttf', 'bold_italic' => 'GreatVibes-Regular.ttf',
        ]],
    ];

    public static function family(string $key): string
    {
        return self::LIST[$key]['family'] ?? self::LIST['jakarta']['family'];
    }

    public static function path(string $file): string
    {
        return public_path('fonts/documents/'.$file);
    }

    /** @return list<array{key: string, label: string, family: string}> */
    public static function forClient(): array
    {
        return collect(self::LIST)->map(fn (array $f, string $key) => ['key' => $key, 'label' => $f['label'], 'family' => $f['family']])->values()->all();
    }
}
