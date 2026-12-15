<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\DocumentAsset;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentAssets;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\LayoutRules;
use App\Modules\Identity\Access\Permission;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Images for the document builder: backgrounds, signatures, stamps (docs/20 section 4.2). Kept on the private disk;
 * an image a template or an issued document uses is never deleted, so a PDF made later still has it.
 */
class AssetsController extends Controller
{
    public function store(Request $request, DocumentAssets $assets, Auditor $auditor): RedirectResponse
    {
        $request->validate(['file' => DocumentAssets::rules()], DocumentAssets::messages());

        $asset = $assets->store($request->file('file'), $request->user()->id);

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

    public function destroy(DocumentAsset $asset, DocumentSettings $settings, Auditor $auditor): RedirectResponse
    {
        if ($settings->letterheadAsset()?->id === $asset->id) {
            throw ValidationException::withMessages(['asset' => __('documents::messages.asset_is_letterhead')]);
        }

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
