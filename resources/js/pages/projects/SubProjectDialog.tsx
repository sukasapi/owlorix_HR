import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextAreaField, TextField } from '@/components/ui/Field';
import { useLocale, useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { X } from '@phosphor-icons/react';
import { type FormEvent, useId, useMemo } from 'react';
import { budgetHoursValue } from './BudgetMeter';
import { FieldInputs, type FieldValues, filledValues, parseRows } from './PartFieldInputs';
import { StepPicker, type StepValue } from './StepPicker';
import { type AssigneeOption, formatFieldValue, type PersonOption, type ProjectStatus, type SubProjectData, type TypePart } from './taskTypes';

/** Same limit as SubProjectRequest::MAX_NAMES */
const MAX_NAMES = 100;

/** Rows of a paste shown before saving */
const PREVIEW_ROWS = 5;

interface Props {
    projectId: number;
    subProject?: SubProjectData;
    leads: PersonOption[];
    statuses: ProjectStatus[];
    /** Kinds of sub project from the project type; empty for a project without a type */
    parts?: TypePart[];
    /** Groups already used in the project (scenes), offered while typing */
    groups?: string[];
    /** Project members who can be put on the stage tasks */
    people?: AssigneeOption[];
    /** Editing only: the kind is fixed once the sub project has tasks */
    partLocked?: boolean;
    /** Set for people with projects.budget: the field is shown and sent only then. `null` means no budget yet. */
    budgetMinutes?: number | null;
    onClose: () => void;
}

/** Stages that can get a new task: a switched-off stage stays on the kind for older tasks only. */
function activeStages(part: TypePart | undefined) {
    return (part?.stages ?? []).filter((stage) => stage.is_active);
}

/** Ticked when the form opens: every active stage but the optional ones (FX on shots without simulation). */
function defaultSteps(part: TypePart | undefined): StepValue[] {
    return activeStages(part)
        .filter((stage) => !stage.optional)
        .map((stage) => ({ stage_id: stage.id, assignee_id: null }));
}

/**
 * Create or edit a sub project; the lead list holds only people who manage projects. Creating takes one name per
 * line, or rows pasted from a spreadsheet (name, then the kind's fields), and makes a task for each ticked stage of
 * the chosen kind (docs/18 sections 5 and 9), so a lead sets up a whole scene of shots in one go.
 */
export function SubProjectDialog({ projectId, subProject, leads, statuses, parts = [], groups = [], people = [], partLocked = false, budgetMinutes, onClose }: Props) {
    const t = useT();
    const locale = useLocale();
    const titleId = useId();
    const groupsId = useId();
    const editing = subProject !== undefined;
    const canBudget = budgetMinutes !== undefined;
    const firstPart = parts[0];
    const form = useForm({
        name: subProject?.name ?? '',
        names_text: '',
        part_id: subProject ? (subProject.part_id ? String(subProject.part_id) : '') : firstPart ? String(firstPart.id) : '',
        group_name: subProject?.group_name ?? '',
        values: { ...(subProject?.field_values ?? {}) } as FieldValues,
        steps: defaultSteps(firstPart),
        description: subProject?.description ?? '',
        status: subProject?.status ?? ('active' as ProjectStatus),
        lead_user_id: subProject?.lead ? String(subProject.lead.id) : '',
        due_date: subProject?.due_date ?? '',
        budget_hours: budgetHoursValue(budgetMinutes),
    });

    const part = parts.find((p) => String(p.id) === form.data.part_id);
    const fields = part?.fields ?? [];
    const rows = useMemo(() => parseRows(form.data.names_text, fields), [form.data.names_text, fields]);
    const pasted = form.data.names_text.includes('\t');
    const stepCount = part ? form.data.steps.length : 0;
    const errors = form.errors as Record<string, string | undefined>;
    const namesError = errors.items ?? errors.names ?? errors.name ?? Object.entries(errors).find(([key]) => key.startsWith('items.') || key.startsWith('names.'))?.[1];

    const choosePart = (value: string) => {
        const next = parts.find((p) => String(p.id) === value);
        form.setData((data) => ({ ...data, part_id: value, values: {}, steps: defaultSteps(next) }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ budget_hours, names_text, steps, name, part_id, values, group_name, ...data }) => ({
            ...data,
            ...(editing ? { name } : { items: parseRows(names_text, fields).map((row) => ({ name: row.name, values: row.values, description: row.description })), steps: part ? steps : [] }),
            part_id: part_id === '' ? null : Number(part_id),
            group_name: group_name.trim() || null,
            values: filledValues(values),
            lead_user_id: data.lead_user_id === '' ? null : Number(data.lead_user_id),
            due_date: data.due_date || null,
            // Without projects.budget the field is not sent at all, so the stored budget stays
            ...(canBudget ? { budget_hours: budget_hours === '' ? null : budget_hours } : {}),
        }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (editing) form.put(route('projects.sub.update', [projectId, subProject.id]), options);
        else form.post(route('projects.sub.store', projectId), options);
    };

    const tooMany = rows.length > MAX_NAMES;
    const columns = [t('tasks.sub.name'), ...fields.map((field) => field.label)].join(', ');

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[680px]" closeOnBackdrop={false}>
            <form onSubmit={submit} className="flex flex-col">
                <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                    <h2 id={titleId} className="h2">
                        {editing ? t('tasks.sub.form_edit') : t('tasks.sub.form_create')}
                    </h2>
                    <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                        <X weight="bold" size={18} aria-hidden />
                    </button>
                </header>
                <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                    {parts.length > 0 && (
                        <SelectField
                            label={t('projects.part.field')}
                            required={!editing || subProject?.part_id != null}
                            disabled={editing && partLocked}
                            help={editing && partLocked ? t('projects.part.locked') : t('projects.part.field_help')}
                            value={form.data.part_id}
                            onChange={(e) => (editing ? form.setData('part_id', e.target.value) : choosePart(e.target.value))}
                            error={form.errors.part_id}
                        >
                            {editing && subProject?.part_id == null && <option value="">{t('projects.part.none')}</option>}
                            {parts.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </SelectField>
                    )}
                    <TextField
                        label={t('projects.group.field')}
                        help={editing ? t('projects.group.help_edit') : t('projects.group.help')}
                        maxLength={60}
                        list={groups.length > 0 ? groupsId : undefined}
                        value={form.data.group_name}
                        onChange={(e) => form.setData('group_name', e.target.value)}
                        error={errors.group_name}
                    />
                    {groups.length > 0 && (
                        <datalist id={groupsId}>
                            {groups.map((group) => (
                                <option key={group} value={group} />
                            ))}
                        </datalist>
                    )}
                    {editing ? (
                        <TextField
                            data-autofocus
                            label={t('tasks.sub.name')}
                            help={t('tasks.sub.name_help')}
                            required
                            maxLength={120}
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            error={form.errors.name}
                        />
                    ) : (
                        <div>
                            <TextAreaField
                                data-autofocus
                                label={t('projects.part.names')}
                                help={
                                    fields.length > 0
                                        ? t('projects.part.names_help_paste', { columns, max: MAX_NAMES })
                                        : t('projects.part.names_help', { example: part ? `${part.name} 010, ${part.name} 020` : t('projects.part.names_example'), max: MAX_NAMES })
                                }
                                required
                                rows={pasted ? 6 : 4}
                                value={form.data.names_text}
                                onChange={(e) => form.setData('names_text', e.target.value)}
                                error={tooMany ? t('projects.part.names_max', { max: MAX_NAMES }) : namesError}
                            />
                            {pasted && fields.length > 0 && rows.length > 0 && <PastePreview rows={rows} fields={fields} locale={locale} />}
                        </div>
                    )}
                    {fields.length > 0 && (
                        <fieldset className="m-0 border-0 p-0">
                            <legend className="label p-0">{editing ? t('projects.fields.legend_edit') : t('projects.fields.legend_all')}</legend>
                            {!editing && <p className="help m-0 mb-2">{t('projects.fields.help_all')}</p>}
                            <FieldInputs fields={fields} values={form.data.values} onChange={(values) => form.setData('values', values)} errors={errors} />
                        </fieldset>
                    )}
                    {!editing && activeStages(part).length > 0 && (
                        <StepPicker
                            legend={t('projects.steps.legend')}
                            help={t('projects.steps.help')}
                            stages={activeStages(part)}
                            value={form.data.steps}
                            onChange={(steps) => form.setData('steps', steps)}
                            people={people}
                            errors={errors}
                        />
                    )}
                    <SelectField
                        label={t('tasks.sub.lead_field')}
                        help={t('tasks.sub.lead_help')}
                        value={form.data.lead_user_id}
                        onChange={(e) => form.setData('lead_user_id', e.target.value)}
                        error={form.errors.lead_user_id}
                    >
                        <option value="">{t('tasks.sub.lead_none')}</option>
                        {leads.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name} ({person.username})
                            </option>
                        ))}
                    </SelectField>
                    <div className="grid gap-[18px] sm:grid-cols-2">
                        <SelectField label={t('tasks.sub.status')} value={form.data.status} onChange={(e) => form.setData('status', e.target.value as ProjectStatus)} error={form.errors.status}>
                            {statuses.map((status) => (
                                <option key={status} value={status}>
                                    {t(`projects.status.${status}`)}
                                </option>
                            ))}
                        </SelectField>
                        <TextField
                            label={t('tasks.sub.due_date')}
                            help={!editing && stepCount > 0 ? t('projects.steps.due_help') : undefined}
                            type="date"
                            value={form.data.due_date}
                            onChange={(e) => form.setData('due_date', e.target.value)}
                            error={form.errors.due_date}
                        />
                    </div>
                    {canBudget && (
                        <TextField
                            label={t('projects.budget.field')}
                            help={editing ? t('projects.budget.field_help') : t('projects.budget.field_help_each')}
                            type="number"
                            inputMode="decimal"
                            min={0.25}
                            max={99999}
                            step={0.25}
                            value={form.data.budget_hours}
                            onChange={(e) => form.setData('budget_hours', e.target.value)}
                            error={form.errors.budget_hours}
                        />
                    )}
                    <TextAreaField
                        label={t('tasks.sub.description')}
                        help={!editing && fields.length > 0 ? t('projects.part.description_help_paste') : undefined}
                        rows={3}
                        maxLength={2000}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                        error={form.errors.description}
                    />
                </div>
                <footer className="flex flex-col gap-3 border-t border-line px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-7">
                    <p className="m-0 text-sm text-muted" aria-live="polite">
                        {!editing && rows.length > 0 && !tooMany ? t('projects.part.preview', { subs: rows.length, tasks: rows.length * stepCount }) : ''}
                    </p>
                    <div className="flex justify-end gap-2.5">
                        <button type="button" className="btn btn-secondary" onClick={onClose}>
                            {t('common.actions.cancel')}
                        </button>
                        <button type="submit" className="btn btn-primary" disabled={form.processing || (!editing && (rows.length === 0 || tooMany))}>
                            {form.processing ? t('common.actions.saving') : editing ? t('tasks.sub.submit_edit') : t('tasks.sub.submit_create')}
                        </button>
                    </div>
                </footer>
            </form>
        </Dialog>
    );
}

/** The first pasted rows as they will be saved, so a wrong column order shows before anything is made. */
function PastePreview({ rows, fields, locale }: { rows: ReturnType<typeof parseRows>; fields: TypePart['fields']; locale: string }) {
    const t = useT();

    return (
        <div className="mt-2">
            <p className="m-0 text-sm text-muted">{t('projects.part.paste_read', { count: rows.length })}</p>
            <div className="table-wrap mt-1.5">
                <table className="w-full text-sm">
                    <caption className="sr-only">{t('projects.part.paste_caption')}</caption>
                    <thead>
                        <tr className="text-left text-muted">
                            <th scope="col" className="py-1 pr-4 font-normal">
                                {t('tasks.sub.name')}
                            </th>
                            {fields.map((field) => (
                                <th key={field.id} scope="col" className="py-1 pr-4 font-normal">
                                    {field.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.slice(0, PREVIEW_ROWS).map((row, i) => (
                            <tr key={i} className="border-t border-line">
                                <th scope="row" className="py-1 pr-4 text-left font-semibold break-words">
                                    {row.name}
                                </th>
                                {fields.map((field) => (
                                    <td key={field.id} className="num py-1 pr-4">
                                        {formatFieldValue(field, row.values[String(field.id)], locale, t('projects.fields.yes'))}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {rows.length > PREVIEW_ROWS && <p className="m-0 mt-1 text-sm text-muted">{t('projects.part.paste_more', { count: rows.length - PREVIEW_ROWS })}</p>}
        </div>
    );
}
