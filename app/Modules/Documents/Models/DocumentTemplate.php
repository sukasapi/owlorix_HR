<?php

namespace App\Modules\Documents\Models;

use App\Modules\Documents\Enums\Audience;
use App\Modules\Documents\Enums\Orientation;
use App\Modules\Documents\Enums\Paper;
use App\Modules\Documents\Enums\TemplateKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A document built in the editor (docs/20): pages of positioned elements in millimetres, the letter number format,
 * the signer, and fields the issuer types. Never deleted once used; switched off instead.
 */
class DocumentTemplate extends Model
{
    protected $fillable = [
        'name', 'kind', 'audience', 'paper', 'orientation', 'locale', 'layout', 'number_series', 'number_format',
        'signer_name', 'signer_title', 'manual_fields', 'one_for_all', 'is_active', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => TemplateKind::class,
            'audience' => Audience::class,
            'paper' => Paper::class,
            'orientation' => Orientation::class,
            'layout' => 'array',
            'manual_fields' => 'array',
            'one_for_all' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function issued(): HasMany
    {
        return $this->hasMany(IssuedDocument::class, 'template_id');
    }

    /** @return list<array{key: string, label: string, required: bool}> */
    public function manualFields(): array
    {
        return collect($this->manual_fields ?? [])
            ->filter(fn ($field) => is_array($field) && isset($field['key'], $field['label']))
            ->map(fn (array $field) => ['key' => (string) $field['key'], 'label' => (string) $field['label'], 'required' => (bool) ($field['required'] ?? true)])
            ->values()
            ->all();
    }
}
