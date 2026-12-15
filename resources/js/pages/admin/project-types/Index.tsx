import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextAreaField, TextField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';
import { type FieldType, PHASES, type PartField, type PartStage, type StageOption } from '../../projects/taskTypes';

interface PartRow {
    id: number;
    name: string;
    stages: PartStage[];
    fields: PartField[];
    sub_projects_count: number;
}

/** Same limits as ProjectTypeRequest */
const MAX_FIELDS = 8;
const FIELD_TYPES: FieldType[] = ['number', 'text', 'select', 'checkbox'];

interface FieldDraft {
    id: number | null;
    key: string;
    label: string;
    type: FieldType;
    unit: string;
    /** Choices of a list field, one per line */
    options_text: string;
}

interface TypeRow {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
    projects_count: number;
    parts: PartRow[];
}

interface PageProps {
    types: TypeRow[];
    stages: StageOption[];
    can_pipeline: boolean;
}

interface PartDraft {
    /** Null for a kind that is not saved yet */
    id: number | null;
    /** Stable key for React while the list is edited */
    key: string;
    name: string;
    stage_ids: number[];
    optional_ids: number[];
    client_ids: number[];
    fields: FieldDraft[];
    sub_projects_count: number;
}

let draftKey = 0;
const newKey = () => `new-${++draftKey}`;

const emptyPart = (): PartDraft => ({ id: null, key: newKey(), name: '', stage_ids: [], optional_ids: [], client_ids: [], fields: [], sub_projects_count: 0 });

function partDraft(part: PartRow): PartDraft {
    return {
        id: part.id,
        key: String(part.id),
        name: part.name,
        stage_ids: part.stages.map((s) => s.id),
        optional_ids: part.stages.filter((s) => s.optional).map((s) => s.id),
        client_ids: part.stages.filter((s) => s.client).map((s) => s.id),
        fields: part.fields.map((f) => ({ id: f.id, key: `f${f.id}`, label: f.label, type: f.type, unit: f.unit ?? '', options_text: f.options.join('\n') })),
        sub_projects_count: part.sub_projects_count,
    };
}

function lines(text: string): string[] {
    return text
        .split(/\r?\n|,/)
        .map((line) => line.trim())
        .filter((line) => line !== '');
}

/**
 * Jenis proyek (docs/18): what a project of each type is made of. Each type lists its kinds of sub project and the
 * stages each kind goes through; new projects pick a type, so every project of that type is built the same way.
 * Calm rows like Pipeline produksi (DESIGN.md: data screens stay ENERGY 1).
 */
export default function ProjectTypesIndex() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const [editing, setEditing] = useState<TypeRow | 'new' | null>(null);
    const [failed, setFailed] = useState<string | null>(null);

    const remove = (type: TypeRow) => {
        if (!window.confirm(t('project-types.delete_confirm', { name: type.name }))) return;
        setFailed(null);
        router.delete(route('admin.project-types.destroy', type.id), {
            preserveScroll: true,
            onError: (errors) => setFailed(errors.type ?? t('project-types.failed')),
            onHttpException: () => {
                setFailed(t('project-types.failed'));
                return false;
            },
            onNetworkError: () => {
                setFailed(t('project-types.failed'));
                return false;
            },
        });
    };

    return (
        <AppShell title={t('project-types.title')}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="h1">{t('project-types.title')}</h1>
                    <p className="m-0 mt-1 max-w-[70ch] text-muted">{t('project-types.lead')}</p>
                </div>
                <button type="button" className="btn btn-primary" onClick={() => setEditing('new')}>
                    <Plus weight="bold" size={18} aria-hidden />
                    {t('project-types.add')}
                </button>
            </div>

            {failed && (
                <Notice tone="danger" className="mt-4">
                    {failed}
                </Notice>
            )}

            {props.types.length === 0 ? (
                <div className="card mt-6 px-5 py-5">
                    <p className="m-0 font-semibold">{t('project-types.empty_title')}</p>
                    <p className="m-0 mt-1 text-sm text-muted">{t('project-types.empty_body')}</p>
                </div>
            ) : (
                <ul className="card m-0 mt-6 list-none divide-y divide-line p-0">
                    {props.types.map((type) => (
                        <li key={type.id} className="flex flex-col gap-3 px-4 py-4 sm:px-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="m-0 flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span className="font-semibold break-words">{type.name}</span>
                                        {!type.is_active && <span className="chip chip-info">{t('project-types.inactive')}</span>}
                                    </p>
                                    {type.description && <p className="m-0 mt-0.5 text-sm break-words text-muted">{type.description}</p>}
                                    <p className="num m-0 mt-0.5 text-sm text-muted">{t('project-types.used', { count: type.projects_count })}</p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={() => setEditing(type)} aria-label={t('project-types.edit_label', { name: type.name })}>
                                        {t('project-types.edit')}
                                    </button>
                                    {type.projects_count === 0 && (
                                        <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => remove(type)} aria-label={t('project-types.delete_label', { name: type.name })}>
                                            <Trash weight="bold" size={16} aria-hidden />
                                            {t('project-types.delete')}
                                        </button>
                                    )}
                                </div>
                            </div>
                            <dl className="m-0 grid gap-x-6 gap-y-2 sm:grid-cols-[160px_minmax(0,1fr)]">
                                {type.parts.map((part) => (
                                    <div key={part.id} className="contents">
                                        <dt className="text-sm font-semibold">{part.name}</dt>
                                        <dd className="m-0 text-sm break-words text-muted">
                                            {part.stages.length > 0
                                                ? part.stages
                                                      .map((stage) => [stage.name, stage.optional && t('project-types.marks.optional'), stage.client && t('project-types.marks.client')].filter(Boolean).join(' '))
                                                      .join(' · ')
                                                : t('project-types.no_stages')}
                                            {part.fields.length > 0 && (
                                                <span className="block">{t('project-types.fields_line', { fields: part.fields.map((f) => (f.unit ? `${f.label} (${f.unit})` : f.label)).join(', ') })}</span>
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </li>
                    ))}
                </ul>
            )}

            {editing && <TypeDialog type={editing === 'new' ? null : editing} stages={props.stages} canPipeline={props.can_pipeline} onClose={() => setEditing(null)} />}
        </AppShell>
    );
}

function TypeDialog({ type, stages, canPipeline, onClose }: { type: TypeRow | null; stages: StageOption[]; canPipeline: boolean; onClose: () => void }) {
    const t = useT();
    const titleId = useId();
    const form = useForm({ name: type?.name ?? '', description: type?.description ?? '', is_active: type?.is_active ?? true, parts: (type?.parts.map(partDraft) ?? [emptyPart()]) as PartDraft[] });
    const errors = form.errors as Record<string, string | undefined>;

    const setPart = (index: number, change: Partial<PartDraft>) =>
        form.setData(
            'parts',
            form.data.parts.map((part, i) => (i === index ? { ...part, ...change } : part)),
        );
    const move = (index: number, by: -1 | 1) => {
        const parts = [...form.data.parts];
        [parts[index], parts[index + by]] = [parts[index + by], parts[index]];
        form.setData('parts', parts);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            name: data.name,
            description: data.description || null,
            is_active: data.is_active,
            parts: data.parts.map((part) => ({
                id: part.id,
                name: part.name,
                stage_ids: part.stage_ids,
                // Only ticked stages can be optional or approved by the client
                optional_ids: part.optional_ids.filter((id) => part.stage_ids.includes(id)),
                client_ids: part.client_ids.filter((id) => part.stage_ids.includes(id)),
                fields: part.fields.map((field) => ({
                    id: field.id,
                    label: field.label,
                    type: field.type,
                    unit: field.type === 'number' ? field.unit || null : null,
                    options: field.type === 'select' ? lines(field.options_text) : [],
                })),
            })),
        }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (type) form.put(route('admin.project-types.update', type.id), options);
        else form.post(route('admin.project-types.store'), options);
    };

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[760px]" closeOnBackdrop={false}>
            <form onSubmit={submit} className="flex flex-col">
                <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                    <h2 id={titleId} className="h2">
                        {type ? t('project-types.form.edit_title') : t('project-types.form.create_title')}
                    </h2>
                    <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                        <X weight="bold" size={18} aria-hidden />
                    </button>
                </header>
                <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                    <TextField
                        data-autofocus
                        label={t('project-types.form.name')}
                        help={t('project-types.form.name_help')}
                        required
                        maxLength={80}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        error={errors.name}
                    />
                    <TextAreaField
                        label={t('project-types.form.description')}
                        rows={2}
                        maxLength={500}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                        error={errors.description}
                    />
                    {type && (
                        <label className="flex min-h-11 cursor-pointer items-start gap-3">
                            <input type="checkbox" className="mt-1 size-5 flex-none accent-[var(--primary-bg)]" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                            <span>
                                <span className="font-semibold">{t('project-types.form.active')}</span>
                                <span className="help block">{t('project-types.form.active_help')}</span>
                            </span>
                        </label>
                    )}

                    <div>
                        <p className="label m-0">{t('project-types.form.parts')}</p>
                        <p className="help m-0 mt-1">
                            {t('project-types.form.parts_help')}{' '}
                            {canPipeline ? (
                                <Link href={route('admin.pipeline.index')} className="link">
                                    {t('project-types.form.pipeline_link')}
                                </Link>
                            ) : (
                                t('project-types.form.pipeline_ask')
                            )}
                        </p>
                        {errors.parts && (
                            <p className="error-text m-0 mt-1.5" role="alert">
                                {errors.parts}
                            </p>
                        )}
                        <ol className="m-0 mt-3 flex list-none flex-col gap-4 p-0">
                            {form.data.parts.map((part, index) => (
                                <PartEditor
                                    key={part.key}
                                    part={part}
                                    index={index}
                                    count={form.data.parts.length}
                                    stages={stages}
                                    errors={errors}
                                    onChange={(change) => setPart(index, change)}
                                    onMove={(by) => move(index, by)}
                                    onRemove={() =>
                                        form.setData(
                                            'parts',
                                            form.data.parts.filter((_, i) => i !== index),
                                        )
                                    }
                                />
                            ))}
                        </ol>
                        <button type="button" className="btn btn-secondary mt-3" onClick={() => form.setData('parts', [...form.data.parts, emptyPart()])}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {t('project-types.form.add_part')}
                        </button>
                    </div>
                </div>
                <footer className="flex justify-end gap-2.5 border-t border-line px-5 py-3.5 sm:px-7">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>
                        {t('common.actions.cancel')}
                    </button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing}>
                        {form.processing ? t('common.actions.saving') : type ? t('project-types.form.submit_edit') : t('project-types.form.submit_create')}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

function PartEditor({
    part,
    index,
    count,
    stages,
    errors,
    onChange,
    onMove,
    onRemove,
}: {
    part: PartDraft;
    index: number;
    count: number;
    stages: StageOption[];
    errors: Record<string, string | undefined>;
    onChange: (change: Partial<PartDraft>) => void;
    onMove: (by: -1 | 1) => void;
    onRemove: () => void;
}) {
    const t = useT();
    const groupId = useId();
    const label = part.name || t('project-types.form.part_untitled', { number: index + 1 });
    // A stage that was switched off stays ticked where it already is, but is not offered elsewhere
    const offered = stages.filter((stage) => stage.is_active || part.stage_ids.includes(stage.id));
    const toggle = (id: number, on: boolean) => onChange({ stage_ids: on ? [...part.stage_ids, id] : part.stage_ids.filter((s) => s !== id) });
    const stageError = errors[`parts.${index}.stage_ids`] ?? Object.entries(errors).find(([key]) => key.startsWith(`parts.${index}.stage_ids.`))?.[1];

    return (
        <li className="rounded-[var(--radius-md)] border border-line p-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                <TextField
                    className="min-w-0 flex-1"
                    label={t('project-types.form.part_name', { number: index + 1 })}
                    help={t('project-types.form.part_name_help')}
                    required
                    maxLength={60}
                    value={part.name}
                    onChange={(e) => onChange({ name: e.target.value })}
                    error={errors[`parts.${index}.name`] ?? errors[`parts.${index}.id`]}
                />
                <div className="flex gap-1 sm:pt-7">
                    <button type="button" className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" disabled={index === 0} onClick={() => onMove(-1)} aria-label={t('project-types.form.move_up', { name: label })}>
                        <ArrowUp weight="bold" size={16} aria-hidden />
                    </button>
                    <button
                        type="button"
                        className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0"
                        disabled={index === count - 1}
                        onClick={() => onMove(1)}
                        aria-label={t('project-types.form.move_down', { name: label })}
                    >
                        <ArrowDown weight="bold" size={16} aria-hidden />
                    </button>
                    <button
                        type="button"
                        className="btn btn-quiet btn-sm min-h-11 min-w-11 px-0"
                        disabled={count === 1 || part.sub_projects_count > 0}
                        title={part.sub_projects_count > 0 ? t('project-types.form.part_in_use', { count: part.sub_projects_count }) : undefined}
                        onClick={onRemove}
                        aria-label={t('project-types.form.remove_part', { name: label })}
                    >
                        <Trash weight="bold" size={16} aria-hidden />
                    </button>
                </div>
            </div>
            {part.sub_projects_count > 0 && <p className="help m-0 mt-1">{t('project-types.form.part_in_use', { count: part.sub_projects_count })}</p>}
            <div role="group" aria-labelledby={groupId} className="mt-3">
                <p id={groupId} className="m-0 text-sm font-semibold">
                    {t('project-types.form.stages_of', { name: label })}
                </p>
                <div className="mt-2 grid gap-x-6 gap-y-3 sm:grid-cols-3">
                    {PHASES.map((phase) => {
                        const inPhase = offered.filter((stage) => stage.phase === phase);
                        if (inPhase.length === 0) return null;
                        return (
                            <div key={phase}>
                                <p className="m-0 text-sm text-muted">{t(`pipeline.phase.${phase}`)}</p>
                                <ul className="m-0 mt-1 list-none p-0">
                                    {inPhase.map((stage) => (
                                        <li key={stage.id}>
                                            <label className="flex min-h-11 cursor-pointer items-center gap-2.5">
                                                <input
                                                    type="checkbox"
                                                    className="size-5 flex-none accent-[var(--primary-bg)]"
                                                    checked={part.stage_ids.includes(stage.id)}
                                                    onChange={(e) => toggle(stage.id, e.target.checked)}
                                                />
                                                <span className="text-sm">{stage.is_active ? stage.name : t('tasks.form.stage_inactive', { name: stage.name })}</span>
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        );
                    })}
                </div>
                {stageError && (
                    <p className="error-text m-0 mt-1.5" role="alert">
                        {stageError}
                    </p>
                )}
            </div>
            <StageFlags part={part} stages={stages} label={label} onChange={onChange} />
            <FieldsEditor part={part} index={index} label={label} errors={errors} onChange={onChange} />
        </li>
    );
}

/**
 * Per ticked stage: optional (not ticked when a sub project is made, such as FX on shots that need no simulation) and
 * approved by the client after the lead. Folded away, since most kinds keep the defaults.
 */
function StageFlags({ part, stages, label, onChange }: { part: PartDraft; stages: StageOption[]; label: string; onChange: (change: Partial<PartDraft>) => void }) {
    const t = useT();
    const ticked = stages.filter((stage) => part.stage_ids.includes(stage.id));
    if (ticked.length === 0) return null;

    const flip = (key: 'optional_ids' | 'client_ids', id: number, on: boolean) => onChange({ [key]: on ? [...part[key], id] : part[key].filter((s) => s !== id) });
    const optional = part.optional_ids.filter((id) => part.stage_ids.includes(id)).length;
    const client = part.client_ids.filter((id) => part.stage_ids.includes(id)).length;

    return (
        <details className="mt-3 border-t border-line pt-3" open={optional + client > 0 || undefined}>
            <summary className="flex min-h-11 cursor-pointer items-center text-sm font-semibold">{t('project-types.flags.summary', { optional, client })}</summary>
            <p className="help m-0">{t('project-types.flags.help')}</p>
            <div className="table-wrap mt-2">
                <table className="w-full text-sm">
                    <caption className="sr-only">{t('project-types.flags.caption', { name: label })}</caption>
                    <thead>
                        <tr className="text-left text-muted">
                            <th scope="col" className="py-1.5 pr-4 font-normal">
                                {t('project-types.flags.stage')}
                            </th>
                            <th scope="col" className="py-1.5 pr-4 font-normal">
                                {t('project-types.flags.optional')}
                            </th>
                            <th scope="col" className="py-1.5 font-normal">
                                {t('project-types.flags.client')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {ticked.map((stage) => (
                            <tr key={stage.id} className="border-t border-line">
                                <th scope="row" className="py-1 pr-4 text-left font-semibold">
                                    {stage.name}
                                </th>
                                <td className="py-1 pr-4">
                                    <label className="inline-flex min-h-11 min-w-11 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            className="size-5 accent-[var(--primary-bg)]"
                                            checked={part.optional_ids.includes(stage.id)}
                                            onChange={(e) => flip('optional_ids', stage.id, e.target.checked)}
                                        />
                                        <span className="sr-only">{t('project-types.flags.optional_sr', { stage: stage.name })}</span>
                                    </label>
                                </td>
                                <td className="py-1">
                                    <label className="inline-flex min-h-11 min-w-11 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            className="size-5 accent-[var(--primary-bg)]"
                                            checked={part.client_ids.includes(stage.id)}
                                            onChange={(e) => flip('client_ids', stage.id, e.target.checked)}
                                        />
                                        <span className="sr-only">{t('project-types.flags.client_sr', { stage: stage.name })}</span>
                                    </label>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

/** Extra values each sub project of this kind carries: duration in frames, render device, a yes/no for priority. */
function FieldsEditor({ part, index, label, errors, onChange }: { part: PartDraft; index: number; label: string; errors: Record<string, string | undefined>; onChange: (change: Partial<PartDraft>) => void }) {
    const t = useT();
    const setField = (i: number, change: Partial<FieldDraft>) => onChange({ fields: part.fields.map((field, j) => (j === i ? { ...field, ...change } : field)) });
    const fieldsError = errors[`parts.${index}.fields`];

    return (
        <details className="mt-3 border-t border-line pt-3" open={part.fields.length > 0 || undefined}>
            <summary className="flex min-h-11 cursor-pointer items-center text-sm font-semibold">{t('project-types.fields.summary', { count: part.fields.length })}</summary>
            <p className="help m-0">{t('project-types.fields.help')}</p>
            {fieldsError && (
                <p className="error-text m-0 mt-1.5" role="alert">
                    {fieldsError}
                </p>
            )}
            <ol className="m-0 mt-2 flex list-none flex-col gap-3 p-0">
                {part.fields.map((field, i) => {
                    const name = field.label || t('project-types.fields.untitled', { number: i + 1 });
                    const at = `parts.${index}.fields.${i}`;
                    return (
                        <li key={field.key} className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_150px_110px_auto] sm:items-start">
                            <TextField
                                label={t('project-types.fields.label', { number: i + 1 })}
                                required
                                maxLength={40}
                                value={field.label}
                                onChange={(e) => setField(i, { label: e.target.value })}
                                error={errors[`${at}.label`] ?? errors[`${at}.id`]}
                            />
                            <SelectField label={t('project-types.fields.type')} value={field.type} onChange={(e) => setField(i, { type: e.target.value as FieldType })} error={errors[`${at}.type`]}>
                                {FIELD_TYPES.map((type) => (
                                    <option key={type} value={type}>
                                        {t(`project-types.fields.types.${type}`)}
                                    </option>
                                ))}
                            </SelectField>
                            {field.type === 'number' ? (
                                <TextField
                                    label={t('project-types.fields.unit')}
                                    help={t('project-types.fields.unit_help')}
                                    maxLength={12}
                                    value={field.unit}
                                    onChange={(e) => setField(i, { unit: e.target.value })}
                                    error={errors[`${at}.unit`]}
                                />
                            ) : (
                                <span className="hidden sm:block" aria-hidden />
                            )}
                            <button
                                type="button"
                                className="btn btn-quiet btn-sm min-h-11 min-w-11 self-end px-0 sm:mt-7 sm:self-start"
                                onClick={() => onChange({ fields: part.fields.filter((_, j) => j !== i) })}
                                aria-label={t('project-types.fields.remove', { name, part: label })}
                            >
                                <Trash weight="bold" size={16} aria-hidden />
                            </button>
                            {field.type === 'select' && (
                                <TextAreaField
                                    className="sm:col-span-4"
                                    label={t('project-types.fields.options')}
                                    help={t('project-types.fields.options_help')}
                                    rows={3}
                                    value={field.options_text}
                                    onChange={(e) => setField(i, { options_text: e.target.value })}
                                    error={errors[`${at}.options`] ?? Object.entries(errors).find(([key]) => key.startsWith(`${at}.options.`))?.[1]}
                                />
                            )}
                        </li>
                    );
                })}
            </ol>
            <button
                type="button"
                className="btn btn-secondary btn-sm mt-3 min-h-11"
                disabled={part.fields.length >= MAX_FIELDS}
                onClick={() => onChange({ fields: [...part.fields, { id: null, key: newKey(), label: '', type: 'number', unit: '', options_text: '' }] })}
            >
                <Plus weight="bold" size={16} aria-hidden />
                {t('project-types.fields.add')}
            </button>
        </details>
    );
}
