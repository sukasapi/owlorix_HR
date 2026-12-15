<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Enums\AssessmentMode;
use App\Modules\Documents\Models\DocumentAsset;
use App\Modules\Shared\Branding\Branding;
use App\Modules\Shared\Settings\Setting;
use InvalidArgumentException;

/**
 * Pengaturan dokumen (docs/20): letterhead, the organization code in letter numbers, whether recipients download their
 * own documents, and intern scores. Stored as `documents.*` rows in `settings`, defaults in config('owlorix.documents').
 */
class DocumentSettings
{
    public const PREFIX = 'documents.';

    /** @var array<string, mixed>|null */
    private ?array $overrides = null;

    public function __construct(private readonly Branding $branding) {}

    public function get(string $key): mixed
    {
        $defaults = config('owlorix.documents');

        if (! array_key_exists($key, $defaults)) {
            throw new InvalidArgumentException("Unknown document setting [{$key}].");
        }

        $this->overrides ??= Setting::query()
            ->where('key', 'like', self::PREFIX.'%')
            ->pluck('value', 'key')
            ->mapWithKeys(fn ($value, string $k) => [substr($k, strlen(self::PREFIX)) => $value])
            ->all();

        return $this->overrides[$key] ?? $defaults[$key];
    }

    public function set(string $key, mixed $value, ?int $actorId = null): void
    {
        $this->get($key);

        Setting::query()->updateOrCreate(['key' => self::PREFIX.$key], ['value' => $value, 'updated_by' => $actorId]);

        $this->overrides = null;
    }

    public function text(string $key): string
    {
        return trim((string) $this->get($key));
    }

    /** The name on the letterhead: the legal name when set, else the studio name from Pengaturan aplikasi. */
    public function legalName(): string
    {
        return $this->text('legal_name') !== '' ? $this->text('legal_name') : trim((string) $this->branding->get('studio_name'));
    }

    public function studioName(): string
    {
        return trim((string) $this->branding->get('studio_name'));
    }

    public function email(): string
    {
        return $this->text('email') !== '' ? $this->text('email') : trim((string) $this->branding->get('contact_email'));
    }

    public function recipientDownload(): bool
    {
        return (bool) $this->get('recipient_download');
    }

    public function assessmentMode(): AssessmentMode
    {
        return AssessmentMode::tryFrom((string) $this->get('assessment_mode')) ?? AssessmentMode::Optional;
    }

    /** 'image' only while a letterhead image is saved; otherwise the letterhead is drawn from the text. */
    public function letterheadMode(): string
    {
        return $this->get('letterhead_mode') === 'image' && $this->letterheadAsset() !== null ? 'image' : 'text';
    }

    /** The saved letterhead image, whatever the mode, so switching back to it needs no new upload. */
    public function letterheadAsset(): ?DocumentAsset
    {
        $id = $this->get('letterhead_asset_id');

        return $id === null || $id === '' ? null : DocumentAsset::query()->find((int) $id);
    }

    /** The image the letterhead prints, or null when it is drawn from the text. */
    public function letterheadImage(): ?DocumentAsset
    {
        return $this->letterheadMode() === 'image' ? $this->letterheadAsset() : null;
    }

    /** @return list<string> */
    public function aspects(): array
    {
        $aspects = $this->get('assessment_aspects');

        return collect(is_array($aspects) ? $aspects : [])->map(fn ($a) => trim((string) $a))->filter()->values()->all();
    }

    /** Logo file on the private disk, or null for the bundled logo in public/. */
    public function logoFile(): string
    {
        $path = $this->branding->logoPath();

        return $path !== null ? storage_path('app/private/'.$path) : public_path(ltrim(Branding::DEFAULT_LOGO, '/'));
    }
}
