<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Enums\Orientation;
use App\Modules\Documents\Enums\Paper;
use App\Modules\Documents\Models\DocumentAsset;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Closure;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Prints a layout to PDF with dompdf (docs/20 section 5). Pure PHP, so it runs on the shared hosting; images and the
 * QR code go in as data URIs and remote loading stays off.
 */
class DocumentPdf
{
    public function __construct(private readonly DocumentSettings $settings) {}

    /**
     * @param  array<string, string>  $values
     * @param  string  $locale  the document's language: the words the PDF prints itself (table headings, the revoked
     *                          stamp) follow the document, not the language of whoever opens it
     */
    public function render(array $layout, Paper $paper, Orientation $orientation, array $values, ?string $verifyUrl, bool $revoked = false, string $locale = 'id'): string
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $this->print($layout, $paper, $orientation, $values, $verifyUrl, $revoked);
        } finally {
            app()->setLocale($previous);
        }
    }

    /**
     * Text width in points as the PDF prints it, for checks made before printing (does a recipient list fit).
     *
     * @return Closure(string, string, bool, bool, float, float): float
     */
    public function measurer(): Closure
    {
        return $this->engine()[1];
    }

    /** @param  array<string, string>  $values */
    private function print(array $layout, Paper $paper, Orientation $orientation, array $values, ?string $verifyUrl, bool $revoked): string
    {
        [$dompdf, $measure, $heights] = $this->engine();

        $html = (new DocumentHtml($values, $this->assets($layout), $this->logo(), $verifyUrl ? $this->qr($verifyUrl) : null, $measure, $heights, $this->letterheadImage()))
            ->render($layout, $paper, $orientation, $revoked);

        [$w, $h] = $paper->sizeFor($orientation);
        $dompdf->setPaper([0, 0, $w * DocumentHtml::PT_PER_MM, $h * DocumentHtml::PT_PER_MM]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * dompdf with the document fonts, a text measurer, and each font's line height.
     *
     * @return array{0: Dompdf, 1: Closure(string, string, bool, bool, float, float): float, 2: array<string, float>}
     */
    private function engine(): array
    {
        $fontCache = storage_path('fonts/dompdf');
        File::ensureDirectoryExists($fontCache);

        $options = new Options;
        $options->setChroot([public_path('fonts/documents'), $fontCache]);
        $options->setFontDir($fontCache);
        $options->setFontCache($fontCache);
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont(Fonts::family('jakarta'));
        $options->setDpi(96);

        $dompdf = new Dompdf($options);
        $metrics = $dompdf->getFontMetrics();

        foreach (Fonts::LIST as $font) {
            foreach (['normal' => ['normal', 'normal'], 'bold' => ['bold', 'normal'], 'italic' => ['normal', 'italic'], 'bold_italic' => ['bold', 'italic']] as $variant => [$weight, $style]) {
                $metrics->registerFont(['family' => $font['family'], 'weight' => $weight, 'style' => $style], Fonts::path($font['files'][$variant]));
            }
        }

        $measure = function (string $text, string $font, bool $bold, bool $italic, float $size, float $spacing) use ($metrics): float {
            $file = $metrics->getFont(Fonts::family($font), ($bold ? 'bold' : '').($italic ? 'italic' : '') ?: 'normal');

            return $file === null ? 0.0 : (float) $metrics->getTextWidth($text, $file, $size, 0, $spacing);
        };

        // dompdf multiplies line-height by the font's ascender-to-descender height; the browser does not. DocumentHtml
        // divides by this ratio so a line is as tall in the PDF as in the editor.
        $heights = [];
        foreach (array_keys(Fonts::LIST) as $key) {
            $file = $metrics->getFont(Fonts::family($key), 'normal');
            $heights[$key] = $file === null ? 1.0 : max(0.5, (float) $metrics->getFontHeight($file, 100) / 100);
        }

        return [$dompdf, $measure, $heights];
    }

    /** @return array<int, array{data: string, width: int, height: int}> */
    private function assets(array $layout): array
    {
        $ids = LayoutRules::assetIds($layout);

        if ($ids === []) {
            return [];
        }

        return DocumentAsset::query()->whereIn('id', $ids)->get()
            ->filter(fn (DocumentAsset $a) => Storage::disk(DocumentAsset::DISK)->exists($a->path))
            ->mapWithKeys(fn (DocumentAsset $a) => [$a->id => [
                'data' => 'data:'.$a->mime.';base64,'.base64_encode((string) Storage::disk(DocumentAsset::DISK)->get($a->path)),
                'width' => $a->width,
                'height' => $a->height,
            ]])
            ->all();
    }

    /** The letterhead image from Pengaturan dokumen, when the letterhead is an image. @return array{data: string, width: int, height: int}|null */
    private function letterheadImage(): ?array
    {
        $asset = $this->settings->letterheadImage();

        if ($asset === null || ! Storage::disk(DocumentAsset::DISK)->exists($asset->path)) {
            return null;
        }

        return [
            'data' => 'data:'.$asset->mime.';base64,'.base64_encode((string) Storage::disk(DocumentAsset::DISK)->get($asset->path)),
            'width' => $asset->width,
            'height' => $asset->height,
        ];
    }

    /** The studio logo from Pengaturan aplikasi, as on the letterhead. @return array{data: string, width: int, height: int}|null */
    private function logo(): ?array
    {
        $file = $this->settings->logoFile();

        if (! is_file($file) || ($size = @getimagesize($file)) === false) {
            return null;
        }

        return ['data' => 'data:'.$size['mime'].';base64,'.base64_encode((string) file_get_contents($file)), 'width' => (int) $size[0], 'height' => (int) $size[1]];
    }

    public function qr(string $url): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'scale' => 10,
            'quietzoneSize' => 1,
        ])))->render($url);
    }
}
