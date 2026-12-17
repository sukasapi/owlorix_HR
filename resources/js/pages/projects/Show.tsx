import { Avatar } from '@/components/ui/Avatar';
import { Card, CardBody } from '@/components/ui/Card';
import { TextField, SelectField, TextAreaField } from '@/components/ui/Field';
import { Dialog } from '@/components/ui/Dialog';
import AppShell from '@/layouts/AppShell';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { NotePencil, Plus, Trash, X } from '@phosphor-icons/react';
import { type FormEvent, type KeyboardEvent, type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { budgetHoursValue, formatHours } from './BudgetMeter';
import { type Milestone, type MilestoneKind, Milestones } from './Milestones';
import { ProgramField, programPayload } from './ProgramField';
import { Overview } from './Overview';
import { type LinkCategory, type ProjectLink, ProjectLinks } from './ProjectLinks';
import { ProjectSchedules } from './ProjectSchedules';
import { ProjectTasks, TASK_PARAMS, type TaskShow } from './ProjectTasks';
import { StageGrid } from './StageGrid';
import { SubProjectDialog } from './SubProjectDialog';
import { TabTools } from './TabTools';
import { ConditionLine } from './TrackBits';
import type { AssigneeOption, BudgetData, PersonOption as LeadOption, ProjectSummary, ProjectTypeInfo, ProgramInfo, ProjectTypeWithParts, StageOption, SubProjectData, TrackTask } from './taskTypes';

type ProjectStatus = 'planned' | 'active' | 'done';

interface Member {
    id: number;
    name: string;
    username: string;
    initials: string;
    photo_url: string | null;
    status: string;
    assigned_at: string | null;
}

interface PersonOption {
    id: number;
    name: string;
    username: string;
    status: string;
}

interface ProjectDetail {
    id: number;
    name: string;
    code: string | null;
    status: ProjectStatus;
    type: ProjectTypeWithParts | null;
    program: ProgramInfo | null;
    description: string | null;
    members_count: number;
    members: Member[];
}

interface PageProps {
    project: ProjectDetail;
    people: PersonOption[];
    can_manage: boolean;
    statuses: ProjectStatus[];
    is_assigned: boolean;
    sub_projects: SubProjectData[];
    summary: ProjectSummary;
    /** Every task but rejected proposals */
    tasks: TrackTask[];
    /** Tasks here waiting for the viewer's decision */
    waiting_ids: number[];
    stages: StageOption[];
    /** Types a manager can pick; empty for everyone else */
    types: ProjectTypeInfo[];
    /** Every program, for the edit form; empty for everyone else */
    programs: ProgramInfo[];
    /** The type is fixed once a sub project uses one of its kinds */
    type_locked: boolean;
    /** Project members for the stage tasks of a new sub project; only for managers */
    assignee_options: AssigneeOption[];
    leads: LeadOption[];
    milestones: Milestone[];
    milestone_kinds: MilestoneKind[];
    /** Null when the viewer is not involved in the project */
    links: ProjectLink[] | null;
    link_categories: LinkCategory[];
    can_budget: boolean;
    /** Only for people with projects.budget; absent for everyone else. */
    budget?: BudgetData;
}

type Tab = 'overview' | 'subs' | 'tasks' | 'milestones' | 'schedules' | 'links' | 'members';
const TABS: Tab[] = ['overview', 'subs', 'tasks', 'milestones', 'schedules', 'links', 'members'];
const TAB_PARAM = 'bagian';
const DEFAULT_TAB: Tab = 'overview';

function tabFromUrl(): Tab {
    if (typeof window === 'undefined') return DEFAULT_TAB;
    const value = new URLSearchParams(window.location.search).get(TAB_PARAM);
    return TABS.includes(value as Tab) ? (value as Tab) : DEFAULT_TAB;
}

/**
 * One project, layout A (docs/desainUI_v2): the name and the two actions, the facts in one ruled row, then the parts
 * of the project as tabs so one part shows at a time instead of one long page. Ringkasan opens first: where the
 * project stands and what needs someone (docs/18). The open tab is kept in the address (?bagian=) so a reload or a
 * shared link opens the same part.
 */
export default function ProjectShow() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const { project, can_manage, is_assigned } = props;
    const [editing, setEditing] = useState(false);
    const [creatingSub, setCreatingSub] = useState(false);
    const [tab, setTab] = useState<Tab>(DEFAULT_TAB);
    const pageUrl = usePage().url;

    // Visits keep this component (Inertia preserves state on form posts), so read the tab again when the URL the
    // server answered with changes, for example ?bagian=subs after several sub projects are made at once
    useEffect(() => setTab(tabFromUrl()), [pageUrl]);

    const choose = (next: Tab) => {
        setTab(next);
        const url = new URL(window.location.href);
        if (next === DEFAULT_TAB) url.searchParams.delete(TAB_PARAM);
        else url.searchParams.set(TAB_PARAM, next);
        // Task filters belong to the Tugas tab only
        if (next !== 'tasks') Object.values(TASK_PARAMS).forEach((key) => url.searchParams.delete(key));
        window.history.replaceState(window.history.state, '', url);
    };

    /** From Ringkasan to the Tugas tab with one list shown, for example only late tasks. */
    const showTasks = (show: TaskShow) => {
        const url = new URL(window.location.href);
        Object.values(TASK_PARAMS).forEach((key) => url.searchParams.delete(key));
        url.searchParams.set(TASK_PARAMS.show, show);
        url.searchParams.set(TAB_PARAM, 'tasks');
        window.history.replaceState(window.history.state, '', url);
        setTab('tasks');
        document.getElementById('tab-tasks')?.focus();
    };

    const unassign = (member: Member) => {
        if (!window.confirm(t('projects.unassign_label', { name: member.name }))) return;
        router.delete(route('projects.unassign', [project.id, member.id]), { preserveScroll: true });
    };

    const labels: Record<Tab, string> = {
        overview: t('projects.tabs.overview'),
        subs: t('tasks.sub.heading'),
        tasks: t('projects.tabs.tasks'),
        milestones: t('projects.milestones.heading'),
        schedules: t('schedules.project_tab.heading'),
        links: t('projects.links.heading'),
        members: t('projects.members_heading'),
    };
    const counts: Partial<Record<Tab, number>> = { subs: props.sub_projects.length, tasks: props.tasks.length, milestones: props.milestones.length, links: props.links?.length, members: project.members.length };
    const parts = project.type?.parts ?? [];
    const canEdit = can_manage;
    const canLog = is_assigned || can_manage;

    return (
        <AppShell
            title={project.name}
            header={{
                crumb: (
                    <>
                        <Link href={route('projects.index')} className="link">
                            {t('projects.title')}
                        </Link>
                        {project.program && (
                            <>
                                <span className="text-muted"> / </span>
                                <Link href={route('projects.index', { program: project.program.id })} className="link">
                                    {project.program.name}
                                </Link>
                            </>
                        )}
                    </>
                ),
                title: project.name,
                line: (
                    <>
                        <strong>{t(`projects.status.${project.status}`)}.</strong> {project.code && `${t('projects.line_code', { code: project.code })} `}
                        {`${project.type?.name ?? t('projects.type.none')}.`}
                    </>
                ),
                actions:
                    canEdit || canLog ? (
                        <>
                            {canEdit && (
                                <button type="button" className="btn btn-secondary" onClick={() => setEditing(true)}>
                                    {t('projects.manage')}
                                </button>
                            )}
                            {canLog && (
                                <Link href={route('activity.index', { project_id: project.id })} className="btn btn-secondary">
                                    <NotePencil weight="bold" size={18} aria-hidden />
                                    {t('projects.log_activity')}
                                </Link>
                            )}
                        </>
                    ) : undefined,
                tabs: <Tabs tab={tab} onChoose={choose} labels={labels} counts={counts} />,
            }}
        >
            <div role="tabpanel" id={`panel-${tab}`} aria-labelledby={`tab-${tab}`} tabIndex={0} className="focus-visible:outline-offset-4">
                {tab === 'overview' && (
                    <Card title={t('projects.facts.heading')} className="mb-4">
                        <ProjectFacts summary={props.summary} budget={props.budget} />
                    </Card>
                )}
                {tab === 'overview' && (
                    <Overview
                        summary={props.summary}
                        tasks={props.tasks}
                        subs={props.sub_projects}
                        stages={props.stages}
                        waitingIds={props.waiting_ids}
                        parts={parts}
                        about={project.description}
                        setup={
                            can_manage && project.status !== 'done'
                                ? {
                                      hasType: project.type !== null,
                                      canPickType: props.types.length > 0,
                                      hasMembers: project.members.length > 0,
                                      hasMilestone: props.milestones.length > 0,
                                      onPickType: () => setEditing(true),
                                      onMembers: () => choose('members'),
                                      onAddSub: () => setCreatingSub(true),
                                      onMilestones: () => choose('milestones'),
                                  }
                                : null
                        }
                        onShowTasks={showTasks}
                    />
                )}

                {tab === 'tasks' && <ProjectTasks tasks={props.tasks} subs={props.sub_projects} stages={props.stages} waitingIds={props.waiting_ids} />}

                {tab === 'subs' && (
                    <section aria-labelledby="subs-heading">
                        <h2 id="subs-heading" className="sr-only">
                            {t('tasks.sub.heading')}
                        </h2>
                        {can_manage && (
                            <TabTools>
                                <button type="button" className="btn btn-primary" onClick={() => setCreatingSub(true)}>
                                    <Plus weight="bold" size={18} aria-hidden />
                                    {t('tasks.sub.add')}
                                </button>
                            </TabTools>
                        )}
                        <StageGrid projectId={project.id} type={project.type} subs={props.sub_projects} tasks={props.tasks} waitingIds={props.waiting_ids} canManage={can_manage} />
                    </section>
                )}

                {tab === 'milestones' && <Milestones projectId={project.id} items={props.milestones} kinds={props.milestone_kinds} canManage={can_manage} />}

                {/* Jadwal live in the Schedules module and load when the tab opens (docs/21) */}
                {tab === 'schedules' && <ProjectSchedules project={{ id: project.id, name: project.name, code: project.code }} />}

                {tab === 'links' && <ProjectLinks projectId={project.id} items={props.links} categories={props.link_categories} canManage={can_manage} />}

                {/* Picture 15: the members on the left, the form to add one on the right for managers */}
                {tab === 'members' && (
                    <div className={`grid items-start gap-4 ${can_manage ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : ''}`}>
                        <Card title={t('projects.members_heading')} count={project.members.length}>
                            {project.members.length === 0 ? (
                                <CardBody>
                                    <p className="m-0 text-muted">{t('projects.members_empty')}</p>
                                </CardBody>
                            ) : (
                                <ul className="card-rows">
                                    {project.members.map((member) => (
                                        <li key={member.id} className="card-row flex flex-wrap items-center gap-3">
                                            <Avatar initials={member.initials} photoUrl={member.photo_url} />
                                            <div className="min-w-0 flex-1">
                                                <p className="m-0 font-semibold break-words">{member.name}</p>
                                                <p className="m-0 text-sm break-all text-muted">{member.username}</p>
                                            </div>
                                            {can_manage && (
                                                <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={() => unassign(member)} aria-label={t('projects.unassign_label', { name: member.name })}>
                                                    <Trash weight="bold" size={16} aria-hidden />
                                                    {t('projects.unassign')}
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                        {can_manage && <AssignForm projectId={project.id} people={props.people} />}
                    </div>
                )}
            </div>

            {can_manage && editing && (
                <EditProjectDialog
                    project={project}
                    statuses={props.statuses}
                    types={props.types}
                    programs={props.programs}
                    typeLocked={props.type_locked}
                    budgetMinutes={props.budget?.minutes}
                    onClose={() => setEditing(false)}
                />
            )}
            {can_manage && creatingSub && (
                <SubProjectDialog
                    projectId={project.id}
                    leads={props.leads}
                    statuses={props.statuses}
                    parts={parts}
                    groups={[...new Set(props.sub_projects.map((sub) => sub.group_name).filter((name): name is string => Boolean(name)))]}
                    people={props.assignee_options}
                    budgetMinutes={props.can_budget ? null : undefined}
                    onClose={() => setCreatingSub(false)}
                />
            )}
        </AppShell>
    );
}

/**
 * Condition, tasks done, the next milestone, and the hour budget (budget holders only): one ruled row on a wide
 * screen, two by two below it, one under another on the narrowest phones. The hairlines are the gaps of the grid, so
 * they hold for three facts or four.
 */
function ProjectFacts({ summary, budget }: { summary: ProjectSummary; budget?: BudgetData }) {
    const t = useT();
    const locale = useLocale();
    const next = summary.next_milestone;

    return (
        <dl className={`m-0 grid gap-px overflow-hidden bg-line min-[380px]:grid-cols-2 ${budget ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`}>
            <Fact label={t('projects.facts.condition')}>
                <ConditionLine summary={summary} />
            </Fact>
            <Fact label={t('projects.facts.tasks')}>
                {summary.tasks_total === 0 ? (
                    <span className="text-muted">{t('projects.facts.no_tasks')}</span>
                ) : (
                    <>
                        <span className="num">{t('projects.facts.tasks_value', { done: summary.tasks_done, total: summary.tasks_total })}</span>
                        <span className="meter mt-2.5 block" role="progressbar" aria-valuemin={0} aria-valuemax={summary.tasks_total} aria-valuenow={summary.tasks_done} aria-label={t('projects.facts.tasks')}>
                            <span style={{ width: `${Math.round((summary.tasks_done / summary.tasks_total) * 100)}%` }} />
                        </span>
                        {summary.current_stage && <span className="mt-1.5 block text-sm font-normal text-muted">{t('projects.board.at_stage', { name: summary.current_stage.name })}</span>}
                    </>
                )}
            </Fact>
            <Fact label={t('projects.facts.next_milestone')}>
                {next ? (
                    <>
                        <span className="block break-words">{next.name}</span>
                        <span className={`num mt-0.5 block text-sm font-normal ${next.status === 'overdue' ? 'text-danger' : 'text-muted'}`}>{formatShortDate(next.due_date, locale)}</span>
                    </>
                ) : (
                    <span className="text-muted">{t('projects.facts.no_milestone')}</span>
                )}
            </Fact>
            {budget && (
                <Fact label={t('projects.budget.heading')}>
                    {budget.minutes === null ? (
                        <span className="num text-[15px] font-normal">{t('projects.budget.none', { logged: formatHours(budget.logged_minutes, locale) })}</span>
                    ) : (
                        <BudgetFact logged={budget.logged_minutes} limit={budget.minutes} />
                    )}
                </Fact>
            )}
        </dl>
    );
}

/** Hours logged against the budget: teal while comfortable, gold from 80 percent, red past it; the numbers are always written. */
function BudgetFact({ logged, limit }: { logged: number; limit: number }) {
    const t = useT();
    const locale = useLocale();
    const ratio = limit > 0 ? logged / limit : 0;
    const fill = ratio > 1 ? 'var(--danger)' : ratio >= 0.8 ? 'var(--gold)' : undefined;
    const text =
        logged > limit
            ? t('projects.budget.over', { logged: formatHours(logged, locale), budget: formatHours(limit, locale), over: formatHours(logged - limit, locale) })
            : t('projects.budget.text', { logged: formatHours(logged, locale), budget: formatHours(limit, locale) });

    return (
        <>
            <span className="num">{text}</span>
            <span className="meter mt-2.5 block" role="meter" aria-valuemin={0} aria-valuemax={limit} aria-valuenow={Math.round(logged)} aria-valuetext={text} aria-label={t('projects.budget.meter_label')}>
                <span style={{ width: `${Math.min(100, ratio * 100)}%`, ...(fill ? { background: fill } : {}) }} />
            </span>
        </>
    );
}

/** A lone last fact on the two-column grid takes the whole row, so no empty cell shows. */
function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0 bg-surface px-4 py-4 sm:px-5 min-[380px]:last:odd:col-span-2 lg:last:odd:col-span-1">
            <dt className="text-sm text-muted">{label}</dt>
            <dd className="m-0 mt-1 text-[17px] font-semibold">{children}</dd>
        </div>
    );
}

/** WAI-ARIA tabs: arrow keys, Home, and End move between tabs; the panel follows the selected tab. */
function Tabs({ tab, onChoose, labels, counts }: { tab: Tab; onChoose: (tab: Tab) => void; labels: Record<Tab, string>; counts: Partial<Record<Tab, number>> }) {
    const t = useT();
    const refs = useRef<Partial<Record<Tab, HTMLButtonElement | null>>>({});

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        const index = TABS.indexOf(tab);
        const next =
            event.key === 'ArrowRight' ? TABS[(index + 1) % TABS.length] : event.key === 'ArrowLeft' ? TABS[(index - 1 + TABS.length) % TABS.length] : event.key === 'Home' ? TABS[0] : event.key === 'End' ? TABS[TABS.length - 1] : null;
        if (!next) return;
        event.preventDefault();
        onChoose(next);
        refs.current[next]?.focus();
    };

    return (
        <div role="tablist" aria-label={t('projects.tabs.label')} className="tabbar tabbar-strip" onKeyDown={onKeyDown}>
            {TABS.map((key) => (
                <button
                    key={key}
                    ref={(node) => {
                        refs.current[key] = node;
                    }}
                    type="button"
                    role="tab"
                    id={`tab-${key}`}
                    aria-selected={tab === key}
                    aria-controls={tab === key ? `panel-${key}` : undefined}
                    tabIndex={tab === key ? 0 : -1}
                    onClick={() => onChoose(key)}
                >
                    {labels[key]}
                    {counts[key] !== undefined && <span className="num font-medium text-muted">{counts[key]}</span>}
                </button>
            ))}
        </div>
    );
}

/** The card that adds a member; the card title names the field, so its label is for screen readers only. */
function AssignForm({ projectId, people }: { projectId: number; people: PersonOption[] }) {
    const t = useT();
    const id = useId();
    const form = useForm({ user_id: people[0]?.id?.toString() ?? '' });
    const error = form.errors.user_id;

    return (
        <Card title={t('projects.form.assign_title')}>
            <CardBody>
                {people.length === 0 ? (
                    <p className="m-0 text-sm text-muted">{t('projects.form.assign_empty')}</p>
                ) : (
                    <form
                        className="flex flex-col gap-1.5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(route('projects.assign', projectId), { preserveScroll: true, onSuccess: () => form.reset('user_id') });
                        }}
                    >
                        <label htmlFor={id} className="sr-only">
                            {t('projects.form.assign_title')}
                        </label>
                        <select
                            id={id}
                            name="user_id"
                            className="input"
                            aria-describedby={`${id}-help${error ? ` ${id}-error` : ''}`}
                            aria-invalid={error ? true : undefined}
                            value={form.data.user_id}
                            onChange={(e) => form.setData('user_id', e.target.value)}
                        >
                            <option value="">{t('projects.form.pick_person')}</option>
                            {people.map((person) => (
                                <option key={person.id} value={person.id}>
                                    {person.name} ({person.username})
                                </option>
                            ))}
                        </select>
                        <p id={`${id}-help`} className="help m-0">
                            {t('projects.form.assign_help')}
                        </p>
                        {error && (
                            <p id={`${id}-error`} className="error-text m-0">
                                {error}
                            </p>
                        )}
                        <button type="submit" className="btn btn-primary mt-2.5 w-full" disabled={form.processing || form.data.user_id === ''}>
                            {t('projects.form.assign_submit')}
                        </button>
                    </form>
                )}
            </CardBody>
        </Card>
    );
}

/** `budgetMinutes` is passed only to people with projects.budget; without it the budget field is not shown or sent. */
function EditProjectDialog({
    project,
    statuses,
    types,
    programs,
    typeLocked,
    budgetMinutes,
    onClose,
}: {
    project: ProjectDetail;
    statuses: ProjectStatus[];
    types: ProjectTypeInfo[];
    programs: ProgramInfo[];
    typeLocked: boolean;
    budgetMinutes?: number | null;
    onClose: () => void;
}) {
    const t = useT();
    const titleId = useId();
    const canBudget = budgetMinutes !== undefined;
    const form = useForm({
        name: project.name,
        code: project.code ?? '',
        status: project.status,
        project_type_id: project.type ? String(project.type.id) : '',
        program: project.program ? String(project.program.id) : '',
        new_program: '',
        description: project.description ?? '',
        budget_hours: budgetHoursValue(budgetMinutes),
    });
    const chosen = types.find((type) => String(type.id) === form.data.project_type_id);
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ budget_hours, project_type_id, program, new_program, ...data }) => ({
            ...data,
            ...programPayload(program, new_program),
            // A locked type is not sent, so the server keeps it
            ...(typeLocked ? {} : { project_type_id: project_type_id === '' ? null : Number(project_type_id) }),
            ...(canBudget ? { budget_hours: budget_hours === '' ? null : budget_hours } : {}),
        }));
        form.put(route('projects.update', project.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[520px]">
            <form onSubmit={submit} className="flex flex-col">
                <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                    <h2 id={titleId} className="h2">
                        {t('projects.form.edit_title')}
                    </h2>
                    <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                        <X weight="bold" size={18} aria-hidden />
                    </button>
                </header>
                <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                    <TextField label={t('projects.form.name')} name="name" required maxLength={120} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    {types.length > 0 && (
                        <SelectField
                            label={t('projects.type.field')}
                            name="project_type_id"
                            required={!typeLocked}
                            disabled={typeLocked}
                            help={typeLocked ? t('projects.type.locked') : (chosen?.description ?? t('projects.type.field_help'))}
                            value={form.data.project_type_id}
                            onChange={(e) => form.setData('project_type_id', e.target.value)}
                            error={form.errors.project_type_id}
                        >
                            {project.type === null && <option value="">{t('projects.type.pick')}</option>}
                            {types.map((type) => (
                                <option key={type.id} value={type.id}>
                                    {type.is_active ? type.name : t('projects.type.inactive', { name: type.name })}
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
                        {form.processing ? t('common.actions.saving') : t('projects.form.submit_edit')}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}
