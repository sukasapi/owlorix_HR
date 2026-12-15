<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\ProjectTypePartField;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * Values of the extra fields of a kind of sub project (docs/18 section 9.3), keyed by field id. Empty values are left
 * out, and keys that are not a field of the kind are dropped, so a sub project that changes kind keeps only what fits.
 */
class PartFields
{
    public const NUMBER_MAX = 9_999_999;

    public const TEXT_MAX = 120;

    /**
     * Adds an error under "$key.<field id>" for each value that does not fit its field.
     *
     * @param  Collection<int, ProjectTypePartField>  $fields
     */
    public static function check(Validator $validator, string $key, mixed $values, Collection $fields): void
    {
        if ($values === null) {
            return;
        }

        if (! is_array($values)) {
            $validator->errors()->add($key, __('projects::messages.field_value_invalid'));

            return;
        }

        foreach ($fields as $field) {
            $value = $values[$field->id] ?? $values[(string) $field->id] ?? null;

            if (self::isEmpty($value)) {
                continue;
            }

            $ok = match ($field->type) {
                'number' => is_numeric($value) && (float) $value >= 0 && (float) $value <= self::NUMBER_MAX,
                'text' => is_string($value) && mb_strlen(trim($value)) <= self::TEXT_MAX && ! preg_match('/[\x00-\x1F\x7F]/', $value),
                'select' => is_string($value) && in_array(trim($value), $field->options ?? [], true),
                'checkbox' => in_array($value, [true, false, 0, 1, '0', '1'], true),
                default => false,
            };

            if (! $ok) {
                $validator->errors()->add("{$key}.{$field->id}", __('projects::messages.field_value_invalid_for', ['field' => $field->label]));
            }
        }
    }

    /**
     * Checked values in their stored form: numbers as int or float, texts trimmed, yes/no as bool; a "no" is left out
     * like an empty value.
     *
     * @param  Collection<int, ProjectTypePartField>  $fields
     * @return array<int, int|float|string|bool>
     */
    public static function clean(mixed $values, Collection $fields): array
    {
        if (! is_array($values)) {
            return [];
        }

        $clean = [];

        foreach ($fields as $field) {
            $value = $values[$field->id] ?? $values[(string) $field->id] ?? null;

            if (self::isEmpty($value)) {
                continue;
            }

            $clean[$field->id] = match ($field->type) {
                'number' => fmod((float) $value, 1.0) === 0.0 ? (int) $value : round((float) $value, 2),
                'checkbox' => (bool) (int) $value,
                default => trim((string) $value),
            };

            if ($clean[$field->id] === false) {
                unset($clean[$field->id]);
            }
        }

        return $clean;
    }

    /** A stored value in the form a changed field takes, or null when it no longer fits (docs/18 section 9.3). */
    public static function refit(mixed $value, ProjectTypePartField $field): int|float|string|bool|null
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        return match ($field->type) {
            'number' => is_numeric($value) && (float) $value >= 0 && (float) $value <= self::NUMBER_MAX ? self::clean([$field->id => $value], collect([$field]))[$field->id] : null,
            'text' => is_bool($value) ? null : mb_substr(trim((string) $value), 0, self::TEXT_MAX),
            'select' => in_array(trim((string) $value), $field->options ?? [], true) ? trim((string) $value) : null,
            'checkbox' => $value === true ? true : null,
            default => null,
        };
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
