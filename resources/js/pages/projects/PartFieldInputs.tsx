import { SelectField, TextField } from '@/components/ui/Field';
import { useT } from '@/lib/i18n';
import type { FieldValue, PartField } from './taskTypes';

export type FieldValues = Record<string, FieldValue | ''>;

/** Inputs for the extra fields of a kind (docs/18 section 9.3); errors come back under "<prefix>.<field id>". */
export function FieldInputs({
    fields,
    values,
    onChange,
    errors,
    prefix = 'values',
}: {
    fields: PartField[];
    values: FieldValues;
    onChange: (values: FieldValues) => void;
    errors: Record<string, string | undefined>;
    prefix?: string;
}) {
    const t = useT();
    const set = (id: number, value: FieldValue | '') => onChange({ ...values, [String(id)]: value });

    return (
        <div className="grid gap-[18px] sm:grid-cols-2">
            {fields.map((field) => {
                const value = values[String(field.id)] ?? '';
                const error = errors[`${prefix}.${field.id}`];
                const label = field.unit ? `${field.label} (${field.unit})` : field.label;

                if (field.type === 'checkbox') {
                    return (
                        <label key={field.id} className="flex min-h-11 cursor-pointer items-center gap-3 sm:mt-7">
                            <input type="checkbox" className="size-5 flex-none accent-[var(--primary-bg)]" checked={value === true} onChange={(e) => set(field.id, e.target.checked)} />
                            <span className="font-semibold">{field.label}</span>
                            {error && (
                                <span className="error-text" role="alert">
                                    {error}
                                </span>
                            )}
                        </label>
                    );
                }

                if (field.type === 'select') {
                    return (
                        <SelectField key={field.id} label={label} value={String(value)} onChange={(e) => set(field.id, e.target.value)} error={error}>
                            <option value="">{t('projects.fields.empty')}</option>
                            {field.options.map((option) => (
                                <option key={option} value={option}>
                                    {option}
                                </option>
                            ))}
                        </SelectField>
                    );
                }

                return (
                    <TextField
                        key={field.id}
                        label={label}
                        type={field.type === 'number' ? 'number' : 'text'}
                        inputMode={field.type === 'number' ? 'decimal' : undefined}
                        min={field.type === 'number' ? 0 : undefined}
                        step={field.type === 'number' ? 'any' : undefined}
                        maxLength={field.type === 'text' ? 120 : undefined}
                        value={String(value)}
                        onChange={(e) => set(field.id, field.type === 'number' && e.target.value !== '' ? Number(e.target.value) : e.target.value)}
                        error={error}
                    />
                );
            })}
        </div>
    );
}

/** What the form sends: empty values left out, so the server keeps only what was filled. */
export function filledValues(values: FieldValues): Record<string, FieldValue> {
    return Object.fromEntries(Object.entries(values).filter(([, value]) => value !== '' && value !== false)) as Record<string, FieldValue>;
}

export interface PastedRow {
    name: string;
    values: Record<string, FieldValue>;
    description: string | null;
}

/** Cells that mean "no" in a yes/no column; anything else filled in (ya, x, 1, the word itself) means yes */
const NO = ['', '-', '0', 'tidak', 'no', 'n', 'false'];

/**
 * "50", "50f", "1.630", "1,630", "17,5": the leading number of a cell. A single separator followed by exactly three
 * digits groups thousands; otherwise it is the decimal point. Null when the cell does not start with a number.
 */
export function parseNumber(cell: string): number | null {
    const match = cell.trim().match(/^\d[\d.,]*/);
    if (!match) return null;
    let text = match[0].replace(/[.,]$/, '');
    const dots = (text.match(/\./g) ?? []).length;
    const commas = (text.match(/,/g) ?? []).length;

    if (dots > 0 && commas > 0) {
        // The later separator is the decimal point
        const decimal = text.lastIndexOf('.') > text.lastIndexOf(',') ? '.' : ',';
        text = text.replace(decimal === '.' ? /,/g : /\./g, '').replace(',', '.');
    } else if (dots + commas > 0) {
        const sep = dots > 0 ? '.' : ',';
        const parts = text.split(sep);
        const thousands = parts.length > 2 || parts[parts.length - 1].length === 3;
        text = thousands ? parts.join('') : parts.join('.');
    }

    const value = Number(text);
    return Number.isFinite(value) ? value : null;
}

/**
 * Lines of the names box. A line with tabs (pasted from a spreadsheet) reads as: name, then the kind's fields in
 * order, then an optional description. A cell that does not fit its field is kept as typed, so the server names it.
 */
export function parseRows(text: string, fields: PartField[]): PastedRow[] {
    return text
        .split(/\r?\n/)
        .map((line) => line.split('\t').map((cell) => cell.trim()))
        .filter((cells) => cells[0] !== undefined && cells[0] !== '')
        .map((cells) => {
            const values: Record<string, FieldValue> = {};

            fields.forEach((field, i) => {
                const cell = cells[i + 1];
                if (cell === undefined || cell === '') return;

                if (field.type === 'number') {
                    values[String(field.id)] = parseNumber(cell) ?? cell;
                } else if (field.type === 'checkbox') {
                    if (!NO.includes(cell.toLowerCase())) values[String(field.id)] = true;
                } else if (field.type === 'select') {
                    values[String(field.id)] = field.options.find((option) => option.toLowerCase() === cell.toLowerCase()) ?? cell;
                } else {
                    values[String(field.id)] = cell.slice(0, 120);
                }
            });

            const description = cells
                .slice(fields.length + 1)
                .filter(Boolean)
                .join(' ')
                .trim();

            return { name: cells[0], values, description: description === '' ? null : description.slice(0, 2000) };
        });
}
