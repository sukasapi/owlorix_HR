<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\Presenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Dokumen saya: a person's own documents, while Pengaturan dokumen lets recipients download them (docs/20). */
class MyDocumentsController extends Controller
{
    public function __invoke(Request $request, DocumentSettings $settings): Response
    {
        abort_unless($settings->recipientDownload(), 404);

        $documents = IssuedDocument::query()->receivedBy($request->user()->id)->with('people.user')
            ->orderByDesc('issued_on')->orderByDesc('id')->get()
            ->map(fn (IssuedDocument $d) => [...Presenter::document($d), 'recipient' => null]);

        return Inertia::render('documents/Mine', ['documents' => $documents]);
    }
}
