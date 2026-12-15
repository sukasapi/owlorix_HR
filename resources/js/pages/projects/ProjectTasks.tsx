import { SelectField } from '@/components/ui/Field';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AssigneeStack, PriorityMark, StatusChip } from './TaskBits';
import { groupOf, isOverdue, OPEN_STATUSES, type StageOption, studioToday, type SubProjectData, type TrackTask } from './taskTypes';

/** What the list shows; `open` (everything not done) is where people start. */
export type TaskShow = 'open' | 'all' | 'todo' | 'doing' | 'waiting' | 'done' | 'late' | 'unassigned' | 'client';
const SHOWS: TaskShow[] = ['open', 'late', 'unassigned', 'waiting', 'client', 'todo', 'doing', 'done', 'all'];

/** Address keys, so a link from Ringkasan or a shared URL opens the same list. */
export const TASK_PARAMS = { show: 'tampil', sub: 'sub', stage: 'tahap', person: 'orang' } as const;

interface Filters {
    show: TaskShow;
    sub: string;
    stage: string;
    person: string;
}

const DEFAULTS: Filters = { show: 'open', sub: 'all', stage: 'all', person: 'all' };

function filtersFromUrl(): Filters {
    if (typeof window === 'undefined') return DEFAULTS;
    const params = new URLSearchParams(window.location.search);
    const show = params.get(TASK_PARAMS.show) as TaskShow | null;

    return {
        show: show && SHOWS.includes(show) ? show : DEFAULTS.show,
        sub: params.get(TASK_PARAMS.sub) ?? DEFAULTS.sub,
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

/**
 * Every task of the project in one list (docs/18 section 4), so nobody has to open each sub project to find work.
 * Filters are plain selects so they fit a phone; the soonest due date comes first.
 */
export function ProjectTasks({ tasks, subs, stages, waitingIds }: Props) {
    const t = useT();
    const locale = useLocale();
    const timezone = usePage<SharedProps>().props.app.timezone;
    const today = studioToday(timezone);
    const [filters, setFilters] = useState<Filters>(DEFAULTS);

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

    const subName = new Map(subs.map((sub) => [sub.id, sub.name]));
    const subOrder = new Map(subs.map((sub, i) => [sub.id, i]));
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
        .filter((task) => filters.sub === 'all' || String(task.sub_project_id) === filters.sub)
        .filter((task) => (filters.stage === 'all' ? true : filters.stage === 'none' ? task.stage === null : String(task.stage?.id) === filters.stage))
        .filter((task) => (filters.person === 'all' ? true : filters.person === 'none' ? task.assignees.length === 0 : task.assignees.some((a) => String(a.id) === filters.person)))
        .sort((a, b) => (a.due_date ?? '9999').localeCompare(b.due_date ?? '9999') || (subOrder.get(a.sub_project_id) ?? 0) - (subOrder.get(b.sub_project_id) ?? 0) || a.position - b.position);

    const filtered = JSON.stringify(filters) !== JSON.stringify(DEFAULTS);

    if (tasks.length === 0) {
        return <p className="m-0 text-muted">{t('projects.tasks_tab.empty')}</p>;
    }

    return (
        <section aria-labelledby="tasks-tab-heading">
            <h2 id="tasks-tab-heading" className="sr-only">
                {t('projects.tabs.tasks')}
            </h2>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <SelectField label={t('projects.tasks_tab.show')} value={filters.show} onChange={(e) => update('show', e.target.value)}>
                    {SHOWS.map((show) => (
                        <option key={show} value={show}>
                            {t(`projects.tasks_tab.shows.${show}`)}
                        </option>
                    ))}
                </SelectField>
                <SelectField label={t('projects.tasks_tab.sub')} value={filters.sub} onChange={(e) => update('sub', e.target.value)}>
                    <option value="all">{t('projects.tasks_tab.sub_all')}</option>
                    {subs.map((sub) => (
                        <option key={sub.id} value={sub.id}>
                            {sub.name}
                        </option>
                    ))}
                </SelectField>
                <SelectField label={t('tasks.list.filter_stage')} value={filters.stage} onChange={(e) => update('stage', e.target.value)}>
                    <option value="all">{t('tasks.list.filter_all')}</option>
                    {tasks.some((task) => task.stage === null) && <option value="none">{t('tasks.list.filter_none')}</option>}
                    {usedStages.map((stage) => (
                        <option key={stage.id} value={stage.id}>
                            {stage.name}
                        </option>
                    ))}
                </SelectField>
                <SelectField label={t('projects.tasks_tab.person')} value={filters.person} onChange={(e) => update('person', e.target.value)}>
                    <option value="all">{t('projects.tasks_tab.person_all')}</option>
                    <option value="none">{t('tasks.list.unassigned')}</option>
                    {people.map((person) => (
                        <option key={person.id} value={person.id}>
                            {person.full_name}
                        </option>
                    ))}
                </SelectField>
            </div>

            <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                <p className="m-0 text-sm text-muted" aria-live="polite">
                    {t('projects.tasks_tab.count', { shown: visible.length, total: tasks.length })}
                </p>
                {filtered && (
                    <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={reset}>
                        {t('projects.tasks_tab.reset')}
                    </button>
                )}
            </div>

            {visible.length === 0 ? (
                <p className="m-0 mt-3 text-muted">{t('projects.tasks_tab.none')}</p>
            ) : (
                <>
                    <div className="table-wrap mt-2 hidden md:block">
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
                            <tbody>
                                {visible.map((task) => {
                                    const late = isOverdue(task, today);
                                    return (
                                        <tr key={task.id}>
                                            <td className="min-w-[220px]">
                                                <Link href={route('tasks.show', task.id)} className="font-semibold break-words text-ink hover:underline">
                                                    {task.title}
                                                </Link>
                                                <span className="flex flex-wrap items-center gap-x-3 text-sm text-muted">
                                                    {subName.get(task.sub_project_id)}
                                                    <PriorityMark priority={task.priority} />
                                                </span>
                                            </td>
                                            <td className="text-sm">{task.stage?.name ?? <span className="text-muted">{t('tasks.list.filter_none')}</span>}</td>
                                            <td>
                                                <AssigneeStack people={task.assignees} fallback={t('tasks.list.unassigned')} />
                                            </td>
                                            <td className={`num text-sm whitespace-nowrap ${late ? 'font-semibold text-danger' : ''}`}>
                                                {task.due_date ? (
                                                    late ? (
                                                        t('projects.tasks_tab.late_on', { date: formatShortDate(task.due_date, locale) })
                                                    ) : (
                                                        formatShortDate(task.due_date, locale)
                                                    )
                                                ) : (
                                                    <span className="text-muted">{t('projects.tasks_tab.no_due')}</span>
                                                )}
                                            </td>
                                            <td>
                                                <span className="flex flex-col items-start gap-1">
                                                    <StatusChip status={task.status} client={task.client} />
                                                    {waitingIds.includes(task.id) && <span className="chip chip-pending">{t('projects.attention.yours')}</span>}
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <ul className="card m-0 mt-2 list-none divide-y divide-line p-0 md:hidden">
                        {visible.map((task) => {
                            const late = isOverdue(task, today);
                            return (
                                <li key={task.id} className="flex flex-col gap-2 px-4 py-3.5">
                                    <div className="min-w-0">
                                        <Link href={route('tasks.show', task.id)} className="font-semibold break-words text-ink hover:underline">
                                            {task.title}
                                        </Link>
                                        <p className="m-0 text-sm break-words text-muted">{[subName.get(task.sub_project_id), task.stage?.name].filter(Boolean).join(' · ')}</p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                        <StatusChip status={task.status} client={task.client} />
                                        {waitingIds.includes(task.id) && <span className="chip chip-pending">{t('projects.attention.yours')}</span>}
                                        {task.due_date && (
                                            <span className={`num text-sm ${late ? 'font-semibold text-danger' : 'text-muted'}`}>
                                                {late ? t('projects.tasks_tab.late_on', { date: formatShortDate(task.due_date, locale) }) : t('tasks.list.due', { date: formatShortDate(task.due_date, locale) })}
                                            </span>
                                        )}
                                        <AssigneeStack people={task.assignees} fallback={t('tasks.list.unassigned')} />
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}
        </section>
    );
}
