<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\DocumentValues;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public page behind the QR code (docs/20 section 7). It shows only what is printed on the document anyway: kind,
 * number, name, internship period, date, and whether it still stands. No sign-in, not indexed, throttled.
 */
class VerifyController extends Controller
{
    public function __invoke(Request $request, string $code, DocumentValues $values, DocumentSettings $settings): Response
    {
        $document = IssuedDocument::query()->with(['recipient', 'internship'])->where('verify_code', strtoupper($code))->first();
        $current = $document ? $values->forIssued($document) : null;

        return Inertia::render('documents/Verify', [
            'studio' => $settings->legalName(),
            'document' => $document ? [
                'title' => $document->title,
                'number' => $document->number,
                'recipient' => $document->recipient?->name,
                'period' => $current['internship.period'] ?? '',
                'issued_on' => $document->issued_on->format('Y-m-d'),
                'status' => $document->status->value,
                'revoked_at' => $document->revoked_at?->toIso8601String(),
            ] : null,
        ])->toResponse($request)->setStatusCode($document ? 200 : 404)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
    }
}
