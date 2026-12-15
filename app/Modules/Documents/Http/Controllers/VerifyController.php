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
 * number, name (every name of a letter for many people, and the sending institution), internship period, date, and
 * whether it still stands. No sign-in, not indexed, throttled.
 */
class VerifyController extends Controller
{
    public function __invoke(Request $request, string $code, DocumentValues $values, DocumentSettings $settings): Response
    {
        $document = IssuedDocument::query()->with(['recipient', 'internship', 'people.user'])->where('verify_code', strtoupper($code))->first();
        $group = $document !== null && $document->people->count() > 1;
        $current = $document ? $values->forIssued($document) : null;

        return Inertia::render('documents/Verify', [
            'studio' => $settings->legalName(),
            'document' => $document ? [
                'title' => $document->title,
                'number' => $document->number,
                'recipient' => $document->recipient?->name,
                // A letter for many people: the names it lists and where they came from, no student numbers
                'people' => $group ? $document->people->map(fn ($p) => $p->user?->name)->filter()->values()->all() : [],
                'sender' => $group ? $document->sender_institution : null,
                'period' => $current['internship.period'] ?? '',
                'issued_on' => $document->issued_on->format('Y-m-d'),
                'status' => $document->status->value,
                'revoked_at' => $document->revoked_at?->toIso8601String(),
            ] : null,
        ])->toResponse($request)->setStatusCode($document ? 200 : 404)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
    }
}
