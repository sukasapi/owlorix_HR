<?php

namespace App\Modules\Documents\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person listed in a letter for many people, with the internship their row is read from. */
class IssuedDocumentPerson extends Model
{
    protected $table = 'issued_document_people';

    protected $fillable = ['issued_document_id', 'user_id', 'internship_id', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(IssuedDocument::class, 'issued_document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function internship(): BelongsTo
    {
        return $this->belongsTo(Internship::class);
    }
}
