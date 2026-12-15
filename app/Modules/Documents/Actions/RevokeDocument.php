<?php

namespace App\Modules\Documents\Actions;

use App\Modules\Documents\Enums\DocumentStatus;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Revoking keeps the number used and shows the document as revoked on the verification page (docs/20 section 2). */
class RevokeDocument
{
    public function __construct(private readonly Auditor $auditor) {}

    public function __invoke(User $actor, IssuedDocument $document, string $reason): IssuedDocument
    {
        return DB::transaction(function () use ($actor, $document, $reason) {
            $document = IssuedDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->isRevoked()) {
                throw ValidationException::withMessages(['reason' => __('documents::messages.already_revoked')]);
            }

            $document->forceFill([
                'status' => DocumentStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by' => $actor->id,
                'revoke_reason' => $reason,
            ])->save();

            $this->auditor->record('document.revoked', $document, ['status' => 'issued'], ['status' => 'revoked', 'number' => $document->number, 'reason' => $reason]);

            return $document;
        });
    }
}
