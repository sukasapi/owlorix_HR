import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { CaretDown, CaretRight } from '@phosphor-icons/react';
import { type ReactNode, useEffect, useId, useState } from 'react';
import { AssigneeStack, PriorityMark, StatusChip } from './TaskBits';
import { groupOf, isOverdue, OPEN_STATUSES, type StageOption, studioToday, type SubProjectData, type TrackTask } from './taskTypes';

/** What the list shows; `open` (everything not done) is where people start. */
export type TaskShow = 'open' | 'all' | 'todo' | 'doing' | 'waiting' | 'done' | 'late' | 'unassigned' | 'client';
const SHOWS: TaskShow[] = ['open', 'late', 'unassigned', 'waiting', 'client', 'todo', 'doing', 'done', 'all'];

/** Address keys, so a link from Ringkasan or a shared URL opens the same list. */
export const TASK_PARAMS = { show: 'tampil', stage: 'tahap', person: 'orang' } as const;

interface Filters {
    show: TaskShow;
    stage: string;
    person: string;
}

const DEFAULTS: Filters = { show: 'open', stage: 'all', person: 'all' };

function filtersFromUrl(): Filters {
    if (typeof window === 'undefined') return DEFAULTS;
    const params = new URLSearchParams(window.location.search);
    const show = params.get(TASK_PARAMS.show) as TaskShow | null;

    return {
        show: show && SHOWS.includes(show) ? show : DEFAULTS.show,
        stage: params.get(TASK_PARAMS.stage) ?? DEFAULTS.stage,
        person: params.get(TASK_PARAMS.person) ?? DEFAULTS.person,
    };
}

function writeUrl(filters: Filters) {
    const url = new URL(window.location.href);
    (Object.keys(TASK_PARAMS) as (keyof Filters)[]).forEach((key) => {
        if (filters[key] === DEFAULTS[key]) url.searchParams.delete(TASK_PARAMS[key]);
        else url.searchParams.set(TASK_PARAMS[key], filters[key]);
    });
    window.history.replaceState(window.history.state, '', url);
}

interface Props {
    tasks: TrackTask[];
    subs: SubProjectData[];
    stages: StageOption[];
    waitingIds: number[];
}

interface Group {
    sub: SubProjectData;
    done: number;
    total: number;
    rows: TrackTask[];
}

/**
 * Every task of the project in one card (docs/desainUI_v3, picture 3), grouped by sub project under a band that folds
 * away, so nobody has to open each sub project to find work. The soonest due date comes first inside a group.
 */
export function ProjectTasks({ tasks, subs, stages, waitingIds }: Props) {
    const t = useT();
    const timezone = usePage<SharedProps>().props.app.timezone;
    const today = studioToday(timezone);
    const [filters, setFilters] = useState<Filters>(DEFAULTS);
    const [folded, setFolded] = useState<Set<number>>(new Set());

    useEffect(() => setFilters(filtersFromUrl()), []);

    const update = (key: keyof Filters, value: string) => {
        const next = { ...filters, [key]: value } as Filters;
        setFilters(next);
        writeUrl(next);
    };

    const reset = () => {
        setFilters(DEFAULTS);
        writeUrl(DEFAULTS);
    };

    const toggle = (subId: number) =>
        setFolded((current) => {
            const next = new Set(current);
            if (next.has(subId)) next.delete(subId);
            else next.add(subId);
            return next;
        });

    const usedStageIds = new Set(tasks.map((task) => task.stage?.id).filter((id): id is number => id !== undefined));
    const usedStages = stages.filter((stage) => usedStageIds.has(stage.id));
    const people = [...new Map(tasks.flatMap((task) => task.assignees).map((person) => [person.id, person])).values()].sort((a, b) => a.name.localeCompare(b.name));

    const matchesShow = (task: TrackTask): boolean => {
        switch (filters.show) {
            case 'open':
                return OPEN_STATUSES.includes(task.status) || task.status === 'proposed';
            case 'late':
                return isOverdue(task, today);
            case 'unassigned':
                return OPEN_STATUSES.includes(task.status) && task.assignees.length === 0;
            case 'client':
                return task.client === 'waiting';
            case 'all':
                return true;
            default:
                return groupOf(task.status) === filters.show;
        }
    };

    const visible = tasks
        .filter(matchesShow)
        .filter((task) => (filters.stage === 'all' ? true : filters.stage === 'none' ? task.stage === null : String(task.stage?.id) === filters.stage))
        .filter((task) => (filters.person === 'all' ? true : filters.person === 'none' ? task.assignees.length === 0 : task.assignees.some((a) => String(a.id) === filters.person)))
        .sort((a, b) => (a.due_date ?? '9999').localeCompare(b.due_date ?? '9999') || a.position - b.position);

    const groups: Group[] = subs
        .map((sub) => {
            const own = tasks.filter((task) => task.sub_project_id === sub.id);
            return { sub, done: own.filter((task) => task.status === 'done').length, total: own.length, rows: visible.filter((task) => task.sub_project_id === sub.id) };
        })
        .filter((group) => group.rows.length > 0);

    const filtered = JSON.stringify(filters) !== JSON.stringify(DEFAULTS);

    if (tasks.length === 0) {
        return <p className="m-0 text-muted">{t('projects.tasks_tab.empty')}</p>;
    }

    return (
        <section aria-labelledby="tasks-tab-heading">
            <h2 id="tasks-tab-heading" className="sr-only">
                {t('projects.tabs.tasks')}
            </h2>
            <div className="grid gap-2.5 sm:flex sm:flex-wrap sm:items-center">
                <ToolSelect label={t('projects.tasks_tab.show')} value={filters.show} onChange={(value) => update('show', value)}>
                    {SHOWS.map((show) => (
                        <option key={show} value={show}>
                            {t(`projects.tasks_tab.shows.${show}`)}
                        </option>
                    ))}
                </ToolSelect>
                <ToolSelect label={t('tasks.list.filter_stage')} value={filters.stage} onChange={(value) => update('stage', value)}>
                    <option value="all">{t('tasks.list.filter_all')}</option>
                    {tasks.some((task) => task.stage === null) && <option value="none">{t('tasks.list.filter_none')}</option>}
                    {usedStages.map((stage) => (
                        <option key={stage.id} value={stage.id}>
                            {stage.name}
                        </option>
                    ))}
                </ToolSelect>
                <ToolSelect label={t('projects.tasks_tab.person')} value={filters.person} onChange={(value) => update('person', value)}>
                    <option value="all">{t('projects.tasks_tab.person_all')}</option>
                    <option value="none">{t('tasks.list.unassigned')}</option>
                    {people.map((person) => (
                        <option key={person.id} value={person.id}>
                            {person.full_name}
                        </option>
                    ))}
                </ToolSelect>
                <div className="flex min-h-11 flex-wrap items-center gap-x-3 sm:ml-auto">
                    <p className="m-0 num text-sm text-muted" aria-live="polite">
                        {t('projects.tasks_tab.count', { shown: visible.length, total: tasks.length })}
                    </p>
                    {filtered && (
                        <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={reset}>
                            {t('projects.tasks_tab.reset')}
                        </button>
                    )}
                </div>
            </div>

            {visible.length === 0 ? (
                <p className="card card-body m-0 mt-3 text-muted">{t('projects.tasks_tab.none')}</p>
            ) : (
                <>
                    <div className="card mt-3 hidden overflow-x-auto md:block">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th scope="col">{t('projects.tasks_tab.columns.task')}</th>
                                    <th scope="col">{t('projects.tasks_tab.columns.stage')}</th>
                                    <th scope="col">{t('projects.tasks_tab.columns.people')}</th>
                                    <th scope="col">{t('projects.tasks_tab.columns.due')}</th>
                                    <th scope="col">{t('projects.tasks_tab.columns.status')}</th>
                                </tr>
                            </thead>
                            {groups.map((group) => {
                                const open = !folded.has(group.sub.id);
                                return (
                                    <tbody key={group.sub.id}>
                                        <tr className="table-group">
                                            <th scope="colgroup" colSpan={5}>
                                                <GroupToggle group={group} open={open} onToggle={() => toggle(group.sub.id)} />
                                            </th>
                                        </tr>
                                        {open &&
                                            group.rows.map((task) => (
                                                <tr key={task.id}>
                                                    <td className="min-w-[220px]">
                                                        <TaskTitle task={task} />
                                                    </td>
                                                    <td className="text-sm">{task.stage?.name ?? <span className="text-muted">{t('tasks.list.filter_none')}</span>}</td>
                                                    <td>
                                                        <AssigneeStack people={task.assignees} fallback={t('tasks.list.unassigned')} />
                                                    </td>
                                                    <td className="text-sm whitespace-nowrap">
                                                        <Due task={task} late={isOverdue(task, today)} />
                                                    </td>
                                                    <td>
                                                        <StatusChip status={task.status} client={task.client} yours={waitingIds.includes(task.id)} />
                                                    </td>
                                                </tr>
                                            ))}
                                    </tbody>
                                );
                            })}
                        </table>
                    </div>

                    <div className="card mt-3 md:hidden">
                        {groups.map((group) => {
                            const open = !folded.has(group.sub.id);
                            return (
                                <div key={group.sub.id} className="table-group">
                                    <GroupToggle group={group} open={open} onToggle={() => toggle(group.sub.id)} controls={`tasks-sub-m-${group.sub.id}`} />
                                    {open && (
                                        <ul id={`tasks-sub-m-${group.sub.id}`} className="card-rows">
                                            {group.rows.map((task) => (
                                                <li key={task.id} className="card-row flex flex-col gap-2">
                                                    <div className="min-w-0">
                                                        <TaskTitle task={task} />
                                                        {task.stage && <p className="m-0 text-sm break-words text-muted">{task.stage.name}</p>}
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                                        <StatusChip status={task.status} client={task.client} yours={waitingIds.includes(task.id)} />
                                                        {task.due_date && (
                                                            <span className="text-sm">
                                                                <Due task={task} late={isOverdue(task, today)} withWord />
                                                            </span>
                                                        )}
                                                        <AssigneeStack people={task.assignees} fallback={t('tasks.list.unassigned')} />
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </>
            )}
        </section>
    );
}

/** A filter in the toolbar: the first option says what it filters, so the label is for screen readers only. */
function ToolSelect({ label, value, onChange, children }: { label: string; value: string; onChange: (value: string) => void; children: ReactNode }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <select id={id} className="input font-medium sm:w-auto sm:max-w-[16rem]" value={value} onChange={(e) => onChange(e.target.value)}>
                {children}
            </select>
        </div>
    );
}

/** The band over one sub project's rows: its name and how many of all its tasks are done; it folds the rows away. */
function GroupToggle({ group, open, onToggle, controls }: { group: Group; open: boolean; onToggle: () => void; controls?: string }) {
    const t = useT();
    const Caret = open ? CaretDown : CaretRight;

    return (
        <button type="button" className="table-group-toggle" aria-expanded={open} aria-controls={open && controls ? controls : undefined} onClick={onToggle}>
            <Caret weight="bold" size={14} aria-hidden className="mt-[3px] flex-none" />
            <span className="min-w-0 flex-1 break-words">
                {group.sub.name}{' '}
                <span className="num ml-1 font-medium whitespace-nowrap text-muted">{t('projects.tasks_tab.group_done', { done: group.done, total: group.total })}</span>
            </span>
        </button>
    );
}

function TaskTitle({ task }: { task: TrackTask }) {
    return (
        <>
            <Link href={route('tasks.show', task.id)} className="font-semibold break-words text-ink hover:underline">
                {task.title}
            </Link>
            <span className="block">
                <PriorityMark priority={task.priority} />
            </span>
        </>
    );
}

/** The due date, red and bold once it has passed; `withWord` adds "Tenggat" where there is no column heading. */
function Due({ task, late, withWord = false }: { task: TrackTask; late: boolean; withWord?: boolean }) {
    const t = useT();
    const locale = useLocale();

    if (!task.due_date) return <span className="text-muted">{t('projects.tasks_tab.no_due')}</span>;
    const date = formatShortDate(task.due_date, locale);
    if (late) return <span className="num font-semibold text-danger">{t('projects.tasks_tab.late_on', { date })}</span>;

    return <span className={`num ${withWord ? 'text-muted' : ''}`}>{withWord ? t('tasks.list.due', { date }) : date}</span>;
}
