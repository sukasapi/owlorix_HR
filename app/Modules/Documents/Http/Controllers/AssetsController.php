<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\DocumentAsset;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\LayoutRules;
use App\Modules\Identity\Access\Permission;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Images for the document builder: backgrounds, signatures, stamps (docs/20 section 4.2). Kept on the private disk;
 * an image a template or an issued document uses is never deleted, so a PDF made later still has it.
 */
class AssetsController extends Controller
{
    public const MAX_KB = 4096;

    public function store(Request $request, Auditor $auditor): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:'.self::MAX_KB, 'dimensions:min_width=16,min_height=16,max_width=6000,max_height=6000'],
        ], [
            'file.mimes' => __('documents::messages.asset_type'),
            'file.image' => __('documents::messages.asset_type'),
            'file.max' => __('documents::messages.asset_size', ['kb' => self::MAX_KB]),
            'file.dimensions' => __('documents::messages.asset_dimensions'),
        ]);

        $file = $request->file('file');
        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];
        $extension = $file->extension() === 'jpeg' ? 'jpg' : $file->extension();
        $path = $file->storeAs('documents/assets', Str::lower(Str::random(24)).'.'.$extension, DocumentAsset::DISK);
        $name = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'gambar', 120, '');

        $asset = DocumentAsset::query()->create([
            'name' => $name,
            'path' => $path,
            'mime' => $extension === 'png' ? 'image/png' : 'image/jpeg',
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $request->user()->id,
        ]);

        $auditor->record('document_asset.uploaded', $asset, null, ['name' => $asset->name]);

        return back()->with('status', __('documents::messages.asset_saved'))->with('uploaded_asset_id', $asset->id);
    }

    public function show(Request $request, DocumentAsset $asset): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission(Permission::ManageDocumentTemplates) || $user->hasPermission(Permission::IssueDocuments), 403);
        abort_unless(Storage::disk(DocumentAsset::DISK)->exists($asset->path), 404);

        return Storage::disk(DocumentAsset::DISK)->response($asset->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function destroy(DocumentAsset $asset, Auditor $auditor): RedirectResponse
    {
        $used = DocumentTemplate::query()->get(['id', 'layout'])->contains(fn ($t) => in_array($asset->id, LayoutRules::assetIds($t->layout), true));

        if (! $used) {
            IssuedDocument::query()->select(['id', 'layout'])->chunkById(200, function ($documents) use ($asset, &$used) {
                $used = $documents->contains(fn ($d) => in_array($asset->id, LayoutRules::assetIds($d->layout), true));

                return ! $used;
            });
        }

        if ($used) {
            throw ValidationException::withMessages(['asset' => __('documents::messages.asset_in_use')]);
        }

        Storage::disk(DocumentAsset::DISK)->delete($asset->path);
        $asset->delete();
        $auditor->record('document_asset.deleted', null, ['id' => $asset->id, 'name' => $asset->name], null);

        return back()->with('status', __('documents::messages.asset_deleted'));
    }
}
