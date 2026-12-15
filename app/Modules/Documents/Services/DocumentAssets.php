<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\DocumentAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Stores an uploaded image for documents (docs/20 section 4.2): the builder's images and the letterhead image. */
class DocumentAssets
{
    public const MAX_KB = 4096;

    /** Validation rules for an image upload: PNG or JPG, at most 4 MB. @return list<string> */
    public static function rules(int $minWidth = 16, int $minHeight = 16): array
    {
        return ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:'.self::MAX_KB, "dimensions:min_width={$minWidth},min_height={$minHeight},max_width=6000,max_height=6000"];
    }

    /** @return array<string, string> */
    public static function messages(string $field = 'file'): array
    {
        return [
            "{$field}.mimes" => __('documents::messages.asset_type'),
            "{$field}.image" => __('documents::messages.asset_type'),
            "{$field}.max" => __('documents::messages.asset_size', ['kb' => self::MAX_KB]),
            "{$field}.dimensions" => __('documents::messages.asset_dimensions'),
        ];
    }

    public function store(UploadedFile $file, int $uploadedBy): DocumentAsset
    {
        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];
        $extension = $file->extension() === 'jpeg' ? 'jpg' : $file->extension();
        $path = $file->storeAs('documents/assets', Str::lower(Str::random(24)).'.'.$extension, DocumentAsset::DISK);

        return DocumentAsset::query()->create([
            'name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'gambar', 120, ''),
            'path' => $path,
            'mime' => $extension === 'png' ? 'image/png' : 'image/jpeg',
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $uploadedBy,
        ]);
    }
}
