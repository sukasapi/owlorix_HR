import { SelectField, TextField } from '@/components/ui/Field';
import { useT } from '@/lib/i18n';
import type { ProgramInfo } from './taskTypes';

/** The select value that opens the name field for a new program */
export const NEW_PROGRAM = 'new';

/**
 * Which program a project belongs to (docs/18 section 9.1), with "Program baru" right in the list, so a new series is
 * made while making its first episode instead of on another page.
 */
export function ProgramField({
    programs,
    value,
    newName,
    onChange,
    onNewName,
    error,
}: {
    programs: ProgramInfo[];
    value: string;
    newName: string;
    onChange: (value: string) => void;
    onNewName: (name: string) => void;
    error?: string;
}) {
    const t = useT();
    const chosen = programs.find((program) => String(program.id) === value);

    return (
        <>
            <SelectField
                label={t('projects.program.field')}
                help={chosen?.description ?? t('projects.program.help')}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                error={value === NEW_PROGRAM ? undefined : error}
            >
                <option value="">{t('projects.program.none')}</option>
                {programs.map((program) => (
                    <option key={program.id} value={program.id}>
                        {program.name}
                    </option>
                ))}
                <option value={NEW_PROGRAM}>{t('projects.program.new')}</option>
            </SelectField>
            {value === NEW_PROGRAM && (
                <TextField label={t('projects.program.new_name')} help={t('projects.program.new_help')} required maxLength={120} value={newName} onChange={(e) => onNewName(e.target.value)} error={error} />
            )}
        </>
    );
}

/** The two keys the project forms send for the program. */
export function programPayload(value: string, newName: string): { program_id: number | null; new_program?: string } {
    if (value === NEW_PROGRAM) return { program_id: null, new_program: newName.trim() };
    return { program_id: value === '' ? null : Number(value) };
}
