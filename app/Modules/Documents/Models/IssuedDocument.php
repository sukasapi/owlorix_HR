<?php

namespace App\Modules\Documents\Models;

use App\Modules\Documents\Enums\DocumentStatus;
use App\Modules\Documents\Enums\Orientation;
use App\Modules\Documents\Enums\Paper;
use App\Modules\Documents\Enums\TemplateKind;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A document given to a person (docs/20). The number, date, layout, and signer are fixed when issued. The values
 * from People, the internship, and Pengaturan dokumen are read again on each download, and a new PDF replaces the
 * stored one when they changed (owner 2026-12-15).
 *
 * A letter for many people (a template set to one for all) lists them in `people`, in the order chosen; the first of
 * them is also the recipient. A document for one person has no `people` rows.
 */
class IssuedDocument extends Model
{
    protected $fillable = [
        'template_id', 'recipient_id', 'internship_id', 'sender_institution', 'title', 'number', 'series', 'year', 'sequence', 'issued_on',
        'kind', 'locale', 'paper', 'orientation', 'layout', 'signer_name', 'signer_title', 'manual_values', 'values',
        'values_hash', 'pdf_path', 'pdf_rendered_at', 'verify_code', 'status', 'revoked_at', 'revoked_by',
        'revoke_reason', 'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date:Y-m-d',
            'kind' => TemplateKind::class,
            'paper' => Paper::class,
            'orientation' => Orientation::class,
            'layout' => 'array',
            'manual_values' => 'array',
            'values' => 'array',
            'pdf_rendered_at' => 'datetime',
            'status' => DocumentStatus::class,
            'revoked_at' => 'datetime',
            'year' => 'integer',
            'sequence' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function internship(): BelongsTo
    {
        return $this->belongsTo(Internship::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function people(): HasMany
    {
        return $this->hasMany(IssuedDocumentPerson::class)->orderBy('position');
    }

    /** Documents the person received: as the recipient, or listed in a letter for many people. */
    public function scopeReceivedBy(Builder $query, int $userId): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('recipient_id', $userId)
            ->orWhereHas('people', fn (Builder $p) => $p->where('user_id', $userId)));
    }

    public function isReceivedBy(int $userId): bool
    {
        return $this->recipient_id === $userId || $this->people()->where('user_id', $userId)->exists();
    }

    public function isRevoked(): bool
    {
        return $this->status === DocumentStatus::Revoked;
    }

    public function verifyUrl(): string
    {
        return route('documents.verify', ['code' => $this->verify_code]);
    }

    /** File name for the download: number and recipient, without characters Windows refuses. A letter for many has no name. */
    public function fileName(): string
    {
        $base = $this->title.' '.$this->number.($this->people()->count() > 1 ? '' : ' '.$this->recipient?->name);

        return trim(preg_replace('/[^\pL\pN\-_. ]+/u', '-', $base) ?? 'dokumen', ' -').'.pdf';
    }
}
