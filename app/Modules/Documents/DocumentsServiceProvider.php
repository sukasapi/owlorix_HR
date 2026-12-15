<?php

namespace App\Modules\Documents;

use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Navigation\Navigation;
use Illuminate\Support\ServiceProvider;

/** Documents module (docs/20): intern data, the document builder, issued documents, verification. */
class DocumentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'documents');

        // Dokumen saya: only while recipients may download and the person has received something
        Navigation::condition('my_documents', fn (User $user) => app(DocumentSettings::class)->recipientDownload()
            && IssuedDocument::query()->where('recipient_id', $user->id)->exists());
    }
}
