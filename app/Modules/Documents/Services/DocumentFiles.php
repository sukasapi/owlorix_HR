<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The stored PDF of an issued document (owner 2026-12-15: saved, not made again on every download, and made again when
 * its data changed). The check runs on download, so nothing depends on a cron job (docs/brainstorm/01 section 2.5).
 */
class DocumentFiles
{
    public const DISK = 'local';

    public function __construct(
        private readonly DocumentValues $values,
        private readonly DocumentPdf $pdf,
        private readonly Auditor $auditor,
    ) {}

    /** Path of an up-to-date PDF on the private disk. */
    public function fresh(IssuedDocument $document): string
    {
        return Cache::lock('document-pdf-'.$document->id, 30)->block(25, function () use ($document) {
            $document->refresh();
            $values = $this->values->forIssued($document);
            $hash = DocumentValues::hash($values);
            $stored = $document->pdf_path !== null && Storage::disk(self::DISK)->exists($document->pdf_path);

            if ($stored && hash_equals($document->values_hash, $hash)) {
                return $document->pdf_path;
            }

            $before = $document->values ?? [];
            $changed = $hash !== $document->values_hash
                ? collect($values)->filter(fn ($value, $key) => ($before[$key] ?? null) !== $value)->keys()->all()
                : [];

            $this->store($document, $values);

            if ($changed !== []) {
                $this->auditor->record(
                    'document.regenerated',
                    $document,
                    collect($changed)->mapWithKeys(fn ($key) => [$key => $before[$key] ?? null])->all(),
                    collect($changed)->mapWithKeys(fn ($key) => [$key => $values[$key]])->all(),
                );
            }

            return $document->pdf_path;
        });
    }

    /** Renders and saves the PDF, replacing the old file. @param  array<string, string>  $values */
    public function store(IssuedDocument $document, array $values): void
    {
        $bytes = $this->render($document, $values);
        $path = 'documents/issued/'.$document->id.'-'.Str::lower(Str::random(12)).'.pdf';
        $old = $document->pdf_path;

        Storage::disk(self::DISK)->put($path, $bytes);

        $document->forceFill([
            'values' => $values,
            'values_hash' => DocumentValues::hash($values),
            'pdf_path' => $path,
            'pdf_rendered_at' => now(),
        ])->save();

        if ($old !== null && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }
    }

    /** @param  array<string, string>  $values */
    public function render(IssuedDocument $document, array $values, bool $revoked = false): string
    {
        return $this->pdf->render($document->layout, $document->paper, $document->orientation, $values, $document->verifyUrl(), $revoked, $document->locale);
    }

    /** A revoked document is never stored again; managers get it with the revoked stamp, made on the spot. */
    public function revokedCopy(IssuedDocument $document): string
    {
        return $this->render($document, $this->values->forIssued($document), true);
    }
}
