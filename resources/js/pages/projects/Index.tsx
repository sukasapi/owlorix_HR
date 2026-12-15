import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextAreaField, TextField } from '@/components/ui/Field';
import AppShell from '@/layouts/AppShell';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Notice } from '@/components/ui/Notice';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Plus, Trash, X } from '@phosphor-icons/react';
import { type FormEvent, useEffect, useId, useState } from 'react';
import { ProgramField, programPayload } from './ProgramField';
import { ConditionLine } from './TrackBits';
import type { ProgramInfo, ProjectCondition, ProjectStatus, ProjectSummary, ProjectTypeInfo } from './taskTypes';

interface ProjectRow {
    id: number;
    name: string;
    code: string | null;
    status: ProjectStatus;
    members_count: number;
    type_name: string | null;
    program: ProgramInfo | null;
    summary: ProjectSummary;
}

interface PageProps {
    projects: ProjectRow[];
    can_manage: boolean;
    /** projects.budget: the create form shows the hour budget field */
    can_budget: boolean;
    statuses: ProjectStatus[];
    /** Active project types; only for people who manage projects */
    types: ProjectTypeInfo[];
    /** Every program, for the project form; only for people who manage projects */
    programs: ProgramInfo[];
}

type Filter = ProjectStatus;
const FILTERS: Filter[] = ['active', 'planned', 'done'];
const FILTER_PARAM = 'status';
const PROGRAM_PARAM = 'program';
/** The program filter value for projects outside any program */
const NO_PROGRAM = 'none';

/** Projects that need someone first: late, then soon, then fine, then those with nothing in them yet. */
const CONDITION_ORDER: Record<ProjectCondition, number> = { late: 0, attention: 1, on_track: 2, empty: 3, done: 4 };

function filterFromUrl(): Filter {
    if (typeof window === 'undefined') return 'active';
    const value = new URLSearchParams(window.location.search).get(FILTER_PARAM);
    return FILTERS.includes(value as Filter) ? (value as Filter) : 'active';
}

function programFromUrl(): string {
    if (typeof window === 'undefined') return '';
    return new URLSearchParams(window.location.search).get(PROGRAM_PARAM) ?? '';
}

/**
 * The project list as a tracking board (docs/18 section 4): one row per project with its condition, progress, the
 * next milestone, and what is stuck. Projects that need someone sort to the top, so the first rows are the ones to
 * open.
 */
export default function ProjectsIndex() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const [creating, setCreating] = useState(false);
    const [filter, setFilter] = useState<Filter>('active');
    const [program, setProgram] = useState('');
    const [editingProgram, setEditingProgram] = useState(false);

    useEffect(() => {
        setFilter(filterFromUrl());
        setProgram(programFromUrl());
    }, []);

    const writeParam = (key: string, value: string, fallback: string) => {
        const url = new URL(window.location.href);
        if (value === fallback) url.searchParams.delete(key);
        else url.searchParams.set(key, value);
        window.history.replaceState(window.history.state, '', url);
    };

    const choose = (next: Filter) => {
        setFilter(next);
        writeParam(FILTER_PARAM, next, 'active');
    };

    const chooseProgram = (next: string) => {
        setProgram(next);
        writeParam(PROGRAM_PARAM, next, '');
    };

    // Programs that have projects here, for the filter; the form gets every program
    const programs = [...new Map(props.projects.filter((p) => p.program).map((p) => [p.program!.id, p.program!])).values()].sort((a, b) => a.name.localeCompare(b.name));
    const hasLoose = props.projects.some((p) => p.program === null);
    const inProgram = props.projects.filter((p) => (program === '' ? true : program === NO_PROGRAM ? p.program === null : String(p.program?.id) === program));
    const chosenProgram = programs.find((p) => String(p.id) === program) ?? null;

    const counts = Object.fromEntries(FILTERS.map((f) => [f, inProgram.filter((p) => p.status === f).length])) as Record<Filter, number>;
    const shown = inProgram.filter((project) => project.status === filter).sort((a, b) => CONDITION_ORDER[a.summary.condition] - CONDITION_ORDER[b.summary.condition] || a.name.localeCompare(b.name));

    return (
        <AppShell title={t('projects.title')}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="h1">{t('projects.title')}</h1>
                    <p className="m-0 mt-1 max-w-[60ch] text-muted">{t('projects.board.lead')}</p>
                </div>
                {props.can_manage && (
                    <div className="flex flex-wrap items-center gap-2.5">
                        <Link href={route('admin.project-types.index')} className="btn btn-quiet">
                            {t('projects.board.types_link')}
                        </Link>
                        <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {t('projects.add')}
                        </button>
                    </div>
                )}
            </div>

            {props.projects.length === 0 ? (
                <section className="card mt-6 flex flex-col items-start gap-3 px-5 py-6">
                    <h2 className="h2">{t('projects.empty_title')}</h2>
                    <p className="m-0 max-w-[60ch] text-muted">{props.can_manage ? t('projects.board.empty_manage') : t('projects.empty_body')}</p>
                    {props.can_manage && (
                        <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {t('projects.add')}
                        </button>
                    )}
                </section>
            ) : (
                <>
                    <div className="mt-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="seg max-w-full overflow-x-auto" role="group" aria-label={t('projects.board.filter_label')}>
                            {FILTERS.map((f) => (
                                <button key={f} type="button" className="min-h-11 whitespace-nowrap" aria-pressed={filter === f} onClick={() => choose(f)}>
                                    {t(`projects.board.filter.${f}`)} <span className="num font-medium text-muted">{counts[f]}</span>
                                </button>
                            ))}
                        </div>
                        {programs.length > 0 && (
                            <SelectField className="w-full sm:max-w-[280px]" label={t('projects.program.filter')} value={program} onChange={(e) => chooseProgram(e.target.value)}>
                                <option value="">{t('projects.program.all')}</option>
                                {programs.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                                {hasLoose && <option value={NO_PROGRAM}>{t('projects.program.none')}</option>}
                            </SelectField>
                        )}
                    </div>

                    {chosenProgram && <ProgramSummary program={chosenProgram} projects={inProgram} canManage={props.can_manage} onEdit={() => setEditingProgram(true)} />}

                    {shown.length === 0 ? (
                        <p className="m-0 mt-5 text-muted">{t(`projects.board.filter_empty.${filter}`)}</p>
                    ) : (
                        <>
                            <div className="table-wrap mt-4 hidden md:block">
                                <table className="table">
                                    <thead>
                                        <tr>
                                            <th scope="col">{t('projects.columns.name')}</th>
                                            <th scope="col">{t('projects.board.columns.condition')}</th>
                                            <th scope="col">{t('projects.board.columns.progress')}</th>
                                            <th scope="col">{t('projects.board.columns.next')}</th>
                                            <th scope="col">{t('projects.board.columns.stuck')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {shown.map((project) => (
                                            <tr key={project.id}>
                                                <td className="min-w-[200px]">
                                                    <ProjectName project={project} />
                                                </td>
                                                <td className="min-w-[160px]">
                                                    <ConditionLine summary={project.summary} />
                                                </td>
                                                <td className="w-[200px]">
                                                    <Progress summary={project.summary} />
                                                </td>
                                                <td className="min-w-[160px]">
                                                    <NextMilestone summary={project.summary} />
                                                </td>
                                                <td>
                                                    <Stuck summary={project.summary} />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <ul className="card m-0 mt-4 list-none divide-y divide-line p-0 md:hidden">
                                {shown.map((project) => (
                                    <li key={project.id} className="flex flex-col gap-3 px-4 py-4">
                                        <div className="flex items-start justify-between gap-3">
                                            <ProjectName project={project} />
                                        </div>
                                        <ConditionLine summary={project.summary} />
                                        <Progress summary={project.summary} />
                                        <div className="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                                            <NextMilestone summary={project.summary} />
                                            <Stuck summary={project.summary} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </>
            )}

            {props.can_manage && creating && (
                <CreateProjectDialog
                    statuses={props.statuses}
                    types={props.types}
                    programs={props.programs}
                    defaultProgram={chosenProgram ? String(chosenProgram.id) : ''}
                    canBudget={props.can_budget}
                    onClose={() => setCreating(false)}
                />
            )}
            {props.can_manage && editingProgram && chosenProgram && (
                <ProgramDialog
                    program={chosenProgram}
                    onClose={() => setEditingProgram(false)}
                    onDeleted={() => {
                        setEditingProgram(false);
                        chooseProgram('');
                    }}
                />
            )}
        </AppShell>
    );
}

/**
 * One program at a glance, like a project's facts row: how many projects, how many are late, and the tasks done over
 * all of them (docs/18 section 9.1).
 */
function ProgramSummary({ program, projects, canManage, onEdit }: { program: ProgramInfo; projects: ProjectRow[]; canManage: boolean; onEdit: () => void }) {
    const t = useT();
    const late = projects.filter((p) => p.summary.condition === 'late').length;
    const done = projects.reduce((sum, p) => sum + p.summary.tasks_done, 0);
    const total = projects.reduce((sum, p) => sum + p.summary.tasks_total, 0);
    const label = t('projects.facts.tasks_value', { done, total });

    return (
        <section aria-label={t('projects.program.summary_label', { name: program.name })} className="mt-5 flex flex-col gap-3 border-y border-line py-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0">
                <p className="m-0 font-semibold break-words">{program.name}</p>
                {program.description && <p className="m-0 mt-0.5 text-sm break-words text-muted">{program.description}</p>}
                <p className="num m-0 mt-1 text-sm">
                    {[t('projects.program.projects', { count: projects.length }), late > 0 ? t('projects.program.late', { count: late }) : null, total > 0 ? t('projects.program.tasks', { value: label }) : null]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                {total > 0 && (
                    <span className="meter mt-2 block max-w-[320px]" role="progressbar" aria-valuemin={0} aria-valuemax={total} aria-valuenow={done} aria-label={label}>
                        <span style={{ width: `${Math.round((done / total) * 100)}%` }} />
                    </span>
                )}
            </div>
            {canManage && (
                <button type="button" className="btn btn-secondary btn-sm min-h-11 self-start sm:self-auto" onClick={onEdit}>
                    {t('projects.program.edit')}
                </button>
            )}
        </section>
    );
}

/** Rename a program or remove it; a program with projects stays until they move (ProgramController). */
function ProgramDialog({ program, onClose, onDeleted }: { program: ProgramInfo; onClose: () => void; onDeleted: () => void }) {
    const t = useT();
    const titleId = useId();
    const [failed, setFailed] = useState<string | null>(null);
    const form = useForm({ name: program.name, description: program.description ?? '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ name: data.name, description: data.description || null }));
        form.put(route('projects.programs.update', program.id), { preserveScroll: true, onSuccess: onClose });
    };

    const remove = () => {
        if (!window.confirm(t('projects.program.delete_confirm', { name: program.name }))) return;
        setFailed(null);
        router.delete(route('projects.programs.destroy', program.id), {
            preserveScroll: true,
            onSuccess: onDeleted,
            onError: (errors) => setFailed(errors.program ?? t('projects.program.failed')),
            onHttpException: () => {
                setFailed(t('projects.program.failed'));
                return false;
            },
            onNetworkError: () => {
                setFailed(t('projects.program.failed'));
                return false;
            },
        });
    };

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[520px]">
            <form onSubmit={submit} className="flex flex-col">
                <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                    <h2 id={titleId} className="h2">
                        {t('projects.program.edit_title')}
                    </h2>
                    <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                        <X weight="bold" size={18} aria-hidden />
                    </button>
                </header>
                <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                    {failed && <Notice tone="danger">{failed}</Notice>}
                    <TextField data-autofocus label={t('projects.program.name')} required maxLength={120} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    <TextAreaField
                        label={t('projects.program.description')}
                        rows={2}
                        maxLength={1000}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                        error={form.errors.description}
                    />
                </div>
                <footer className="flex flex-col-reverse gap-2.5 border-t border-line px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-7">
                    <button type="button" className="btn btn-quiet self-start" onClick={remove}>
                        <Trash weight="bold" size={18} aria-hidden />
                        {t('projects.program.delete')}
                    </button>
                    <div className="flex justify-end gap-2.5">
                        <button type="button" className="btn btn-secondary" onClick={onClose}>
                            {t('projects.form.cancel')}
                        </button>
                        <button type="submit" className="btn btn-primary" disabled={form.processing}>
                            {form.processing ? t('common.actions.saving') : t('projects.program.save')}
                        </button>
                    </div>
                </footer>
            </form>
        </Dialog>
    );
}

function ProjectName({ project }: { project: ProjectRow }) {
    const t = useT();
    const meta = [project.program?.name, project.code, project.type_name ?? t('projects.type.none')].filter(Boolean).join(' · ');

    return (
        <div className="min-w-0">
            <Link href={route('projects.show', project.id)} className="font-semibold break-words text-ink hover:underline">
                {project.name}
            </Link>
            <p className="m-0 text-sm break-words text-muted">{meta}</p>
        </div>
    );
}

function Progress({ summary }: { summary: ProjectSummary }) {
    const t = useT();
    if (summary.tasks_total === 0) return <span className="text-sm text-muted">{t('projects.facts.no_tasks')}</span>;
    const label = t('projects.facts.tasks_value', { done: summary.tasks_done, total: summary.tasks_total });

    return (
        <span className="flex flex-col gap-1.5">
            <span className="num text-sm">
                {label}
                {summary.current_stage && <span className="text-muted"> · {t('projects.board.at_stage', { name: summary.current_stage.name })}</span>}
            </span>
            <span className="meter block" role="progressbar" aria-valuemin={0} aria-valuemax={summary.tasks_total} aria-valuenow={summary.tasks_done} aria-label={label}>
                <span style={{ width: `${Math.round((summary.tasks_done / summary.tasks_total) * 100)}%` }} />
            </span>
        </span>
    );
}

function NextMilestone({ summary }: { summary: ProjectSummary }) {
    const t = useT();
    const locale = useLocale();
    const next = summary.next_milestone;
    if (!next) return <span className="text-sm text-muted">{t('projects.facts.no_milestone')}</span>;

    return (
        <span className="flex min-w-0 flex-col text-sm">
            <span className="break-words">{next.name}</span>
            <span className={`num ${next.status === 'overdue' ? 'font-semibold text-danger' : 'text-muted'}`}>{formatShortDate(next.due_date, locale)}</span>
        </span>
    );
}

/** Late tasks, work waiting for a decision, open tasks nobody is on, and work waiting for the client: what stops a project. */
function Stuck({ summary }: { summary: ProjectSummary }) {
    const t = useT();
    const items: { key: string; text: string; tone: string }[] = [];
    if (summary.overdue > 0) items.push({ key: 'overdue', text: t('projects.board.stuck.overdue', { count: summary.overdue }), tone: 'font-semibold text-danger' });
    const waiting = summary.review + summary.proposed;
    if (waiting > 0) items.push({ key: 'waiting', text: t('projects.board.stuck.waiting', { count: waiting }), tone: '' });
    if (summary.unassigned > 0) items.push({ key: 'unassigned', text: t('projects.board.stuck.unassigned', { count: summary.unassigned }), tone: '' });
    if (summary.client_waiting > 0) items.push({ key: 'client', text: t('projects.board.stuck.client', { count: summary.client_waiting }), tone: '' });

    if (items.length === 0) return <span className="text-sm text-muted">{t('projects.board.stuck.none')}</span>;

    return (
        <ul className="m-0 flex list-none flex-col gap-0.5 p-0 text-sm">
            {items.map((item) => (
                <li key={item.key} className={`num ${item.tone}`}>
                    {item.text}
                </li>
            ))}
        </ul>
    );
}

function CreateProjectDialog({
    statuses,
    types,
    programs,
    defaultProgram,
    canBudget,
    onClose,
}: {
    statuses: ProjectStatus[];
    types: ProjectTypeInfo[];
    programs: ProgramInfo[];
    /** The program the list is filtered to, so the next episode of a series lands in it */
    defaultProgram: string;
    canBudget: boolean;
    onClose: () => void;
}) {
    const t = useT();
    const titleId = useId();
    const form = useForm({ name: '', code: '', status: 'active' as ProjectStatus, project_type_id: '', program: defaultProgram, new_program: '', description: '', budget_hours: '' });
    const chosen = types.find((type) => String(type.id) === form.data.project_type_id);
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ budget_hours, project_type_id, program, new_program, ...data }) => ({
            ...data,
            ...programPayload(program, new_program),
            project_type_id: project_type_id === '' ? null : Number(project_type_id),
            ...(canBudget ? { budget_hours: budget_hours === '' ? null : budget_hours } : {}),
        }));
        form.post(route('projects.store'), { onSuccess: onClose });
    };

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[520px]">
            <form onSubmit={submit} className="flex flex-col">
                <header className="border-b border-line px-5 py-4 sm:px-7">
                    <h2 id={titleId} className="h2">
                        {t('projects.form.create_title')}
                    </h2>
                </header>
                <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                    <TextField label={t('projects.form.name')} name="name" required maxLength={120} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} data-autofocus />
                    {types.length > 0 && (
                        <SelectField
                            label={t('projects.type.field')}
                            name="project_type_id"
                            required
                            help={chosen?.description ?? t('projects.type.field_help')}
                            value={form.data.project_type_id}
                            onChange={(e) => form.setData('project_type_id', e.target.value)}
                            error={form.errors.project_type_id}
                        >
                            <option value="">{t('projects.type.pick')}</option>
                            {types.map((type) => (
                                <option key={type.id} value={type.id}>
                                    {type.name}
                                </option>
                            ))}
                        </SelectField>
                    )}
                    <ProgramField
                        programs={programs}
                        value={form.data.program}
                        newName={form.data.new_program}
                        onChange={(value) => form.setData('program', value)}
                        onNewName={(name) => form.setData('new_program', name)}
                        error={errors.new_program ?? errors.program_id}
                    />
                    <TextField
                        label={t('projects.form.code')}
                        name="code"
                        maxLength={40}
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                        help={t('projects.form.code_help')}
                        error={form.errors.code}
                    />
                    <SelectField label={t('projects.form.status')} name="status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value as ProjectStatus)} error={form.errors.status}>
                        {statuses.map((status) => (
                            <option key={status} value={status}>
                                {t(`projects.status.${status}`)}
                            </option>
                        ))}
                    </SelectField>
                    {canBudget && (
                        <TextField
                            label={t('projects.budget.field')}
                            name="budget_hours"
                            help={t('projects.budget.field_help')}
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
                    <TextAreaField label={t('projects.form.description')} name="description" rows={3} maxLength={2000} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
                </div>
                <footer className="flex justify-end gap-2.5 border-t border-line px-5 py-3.5 sm:px-7">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>
                        {t('projects.form.cancel')}
                    </button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing}>
                        {form.processing ? t('common.actions.saving') : t('projects.form.submit_create')}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}
