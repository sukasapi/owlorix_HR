import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { CheckCircle } from '@phosphor-icons/react';
import { type ReactNode, useId } from 'react';
import type { TaskShow } from './ProjectTasks';
import { formatFieldValue, isOverdue, OPEN_STATUSES, type PartField, type ProjectSummary, type StageOption, studioToday, type SubProjectData, type TrackTask, type TypePart } from './taskTypes';

/** Rows per attention group before "Lihat semua" */
const PREVIEW = 5;

interface Props {
    summary: ProjectSummary;
    tasks: TrackTask[];
    subs: SubProjectData[];
    stages: StageOption[];
    waitingIds: number[];
    /** Kinds of the project type, for the number fields the workload adds up */
    parts: TypePart[];
    /** Setup steps are for people who manage projects, while the project is not done */
    setup: SetupState | null;
    onShowTasks: (show: TaskShow) => void;
}

export interface SetupState {
    hasType: boolean;
    /** False when no type is switched on: the step cannot be done, so it is left out */
    canPickType: boolean;
    hasMembers: boolean;
    hasMilestone: boolean;
    onPickType: () => void;
    onMembers: () => void;
    onAddSub: () => void;
    onMilestones: () => void;
}

/**
 * Ringkasan, the first tab of a project (docs/18 section 4). The focal block is "Perlu perhatian": late work, work
 * waiting for a decision, and open tasks nobody is on. A new project first shows the steps to set it up, so there is
 * always a clear next thing to do.
 */
export function Overview({ summary, tasks, subs, stages, waitingIds, parts, setup, onShowTasks }: Props) {
    const t = useT();
    const timezone = usePage<SharedProps>().props.app.timezone;
    const today = studioToday(timezone);

    const late = tasks.filter((task) => isOverdue(task, today)).sort((a, b) => (a.due_date ?? '').localeCompare(b.due_date ?? ''));
    // What waits for the viewer comes first in the decision group, the only gold rows
    const waiting = tasks.filter((task) => task.status === 'proposed' || task.status === 'in_review').sort((a, b) => Number(waitingIds.includes(b.id)) - Number(waitingIds.includes(a.id)));
    const unassigned = tasks.filter((task) => OPEN_STATUSES.includes(task.status) && task.assignees.length === 0);
    // Finished by the studio, still with the client: the lead records the answer on the task
    const client = tasks.filter((task) => task.client === 'waiting');
    const subName = new Map(subs.map((sub) => [sub.id, sub.name]));

    const steps: { key: string; done: boolean; action: ReactNode }[] = setup
        ? [
              ...(setup.hasType || setup.canPickType ? [{ key: 'type', done: setup.hasType, action: <StepButton onClick={setup.onPickType} label={t('projects.setup.type_action')} /> }] : []),
              { key: 'members', done: setup.hasMembers, action: <StepButton onClick={setup.onMembers} label={t('projects.setup.members_action')} /> },
              { key: 'subs', done: subs.length > 0, action: <StepButton onClick={setup.onAddSub} label={t('projects.setup.subs_action')} /> },
              // Nothing to assign while there are no tasks (a kind without stages, or no stage ticked)
              ...(summary.tasks_total > 0 ? [{ key: 'assign', done: summary.unassigned === 0, action: <StepButton onClick={() => onShowTasks('unassigned')} label={t('projects.setup.assign_action')} /> }] : []),
              { key: 'milestone', done: setup.hasMilestone, action: <StepButton onClick={setup.onMilestones} label={t('projects.setup.milestone_action')} /> },
          ]
        : [];
    const doneSteps = steps.filter((step) => step.done).length;
    const showSetup = steps.length > 0 && doneSteps < steps.length;
    const nextStep = steps.find((step) => !step.done && step.action !== null)?.key;

    return (
        <div className="flex flex-col gap-10">
            {showSetup && (
                <Section title={t('projects.setup.heading')} lead={t('projects.setup.progress', { done: doneSteps, total: steps.length })}>
                    <ol className="rows m-0 mt-3 list-none p-0">
                        {steps.map((step, i) => (
                            <li key={step.key} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <span className="flex items-start gap-3">
                                    {step.done ? (
                                        <CheckCircle weight="bold" size={22} className="mt-0.5 flex-none text-success" aria-hidden />
                                    ) : (
                                        <span className="num mt-0.5 inline-flex size-[22px] flex-none items-center justify-center rounded-full border border-line-strong text-xs font-semibold" aria-hidden>
                                            {i + 1}
                                        </span>
                                    )}
                                    <span>
                                        <span className={`block font-semibold ${step.done ? 'text-muted line-through decoration-1' : ''}`}>
                                            <span className="sr-only">{step.done ? t('projects.setup.done_sr') : t('projects.setup.todo_sr')}</span>
                                            {t(`projects.setup.steps.${step.key}`)}
                                        </span>
                                        {!step.done && <span className="block text-sm text-muted">{t(`projects.setup.hints.${step.key}`)}</span>}
                                    </span>
                                </span>
                                {!step.done && step.key === nextStep && step.action}
                            </li>
                        ))}
                    </ol>
                </Section>
            )}

            <Section title={t('projects.attention.heading')}>
                {late.length + waiting.length + unassigned.length + client.length === 0 ? (
                    <p className="m-0 mt-2 text-muted">{summary.tasks_total === 0 ? t('projects.attention.no_tasks') : t('projects.attention.clear')}</p>
                ) : (
                    <div className="mt-3 flex flex-col gap-6">
                        <AttentionGroup title={t('projects.attention.late')} tasks={late} subName={subName} waitingIds={waitingIds} tone="late" onAll={() => onShowTasks('late')} />
                        <AttentionGroup title={t('projects.attention.waiting')} tasks={waiting} subName={subName} waitingIds={waitingIds} onAll={() => onShowTasks('waiting')} />
                        <AttentionGroup title={t('projects.attention.unassigned')} tasks={unassigned} subName={subName} waitingIds={waitingIds} onAll={() => onShowTasks('unassigned')} />
                        <AttentionGroup title={t('projects.attention.client')} tasks={client} subName={subName} waitingIds={waitingIds} onAll={() => onShowTasks('client')} />
                    </div>
                )}
            </Section>

            <StageProgress tasks={tasks} stages={stages} />
            <Workload tasks={tasks} subs={subs} stages={stages} parts={parts} />
        </div>
    );
}

function StepButton({ onClick, label }: { onClick: () => void; label: string }) {
    return (
        <button type="button" className="btn btn-secondary btn-sm min-h-11 self-start sm:self-auto" onClick={onClick}>
            {label}
        </button>
    );
}

function Section({ title, lead, children }: { title: string; lead?: string; children: ReactNode }) {
    const id = useId();

    return (
        <section aria-labelledby={id}>
            <h2 id={id} className="h2">
                {title}
            </h2>
            {lead && <p className="m-0 mt-1 text-sm text-muted">{lead}</p>}
            {children}
        </section>
    );
}

function AttentionGroup({ title, tasks, subName, waitingIds, tone, onAll }: { title: string; tasks: TrackTask[]; subName: Map<number, string>; waitingIds: number[]; tone?: 'late'; onAll: () => void }) {
    const t = useT();
    const locale = useLocale();
    const headingId = useId();
    if (tasks.length === 0) return null;

    return (
        <div role="group" aria-labelledby={headingId}>
            <h3 id={headingId} className="m-0 flex items-baseline gap-2 text-base font-semibold">
                {title} <span className="num font-normal text-muted">({tasks.length})</span>
            </h3>
            <ul className="card m-0 mt-2 list-none divide-y divide-line p-0">
                {tasks.slice(0, PREVIEW).map((task) => (
                    <li key={task.id} className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                        <span className="min-w-0">
                            <Link href={route('tasks.show', task.id)} className="font-semibold break-words text-ink hover:underline">
                                {task.title}
                            </Link>
                            <span className="block text-sm break-words text-muted">{[subName.get(task.sub_project_id), task.stage?.name].filter(Boolean).join(' · ')}</span>
                        </span>
                        <span className="flex flex-wrap items-center gap-3 sm:flex-none">
                            {waitingIds.includes(task.id) && <span className="chip chip-pending">{t('projects.attention.yours')}</span>}
                            {task.due_date && (
                                <span className={`num text-sm ${tone === 'late' ? 'font-semibold text-danger' : 'text-muted'}`}>
                                    {tone === 'late' ? t('projects.tasks_tab.late_on', { date: formatShortDate(task.due_date, locale) }) : t('tasks.list.due', { date: formatShortDate(task.due_date, locale) })}
                                </span>
                            )}
                            {task.status === 'proposed' && <span className="text-sm text-muted">{t('tasks.status.proposed')}</span>}
                        </span>
                    </li>
                ))}
            </ul>
            {tasks.length > PREVIEW && (
                <button type="button" className="btn btn-quiet btn-sm mt-1 min-h-11 px-0" onClick={onAll}>
                    {t('projects.attention.see_all', { count: tasks.length })}
                </button>
            )}
        </div>
    );
}

interface WorkloadRow {
    key: string;
    person: string;
    stage: string;
    done: number;
    total: number;
    /** Sum per number field of the sub projects this person works on in this stage, such as frames */
    sums: Map<number, number>;
}

/**
 * Who carries what, per person and stage (the studio's Man Power sheet): tasks done against all, and the sum of the
 * kinds' number fields over the sub projects they work on, such as frames to animate. Someone on a task with others
 * counts the whole sub project.
 */
function Workload({ tasks, subs, stages, parts }: { tasks: TrackTask[]; subs: SubProjectData[]; stages: StageOption[]; parts: TypePart[] }) {
    const t = useT();
    const locale = useLocale();
    const numberFields: PartField[] = [];
    for (const part of parts) for (const field of part.fields ?? []) if (field.type === 'number' && !numberFields.some((f) => f.label === field.label && f.unit === field.unit)) numberFields.push(field);

    const subById = new Map(subs.map((sub) => [sub.id, sub]));
    const fieldsByPart = new Map(parts.map((part) => [part.id, part.fields ?? []]));
    const stageOrder = new Map(stages.map((stage, i) => [stage.id, i]));
    const rows = new Map<string, WorkloadRow & { order: number }>();

    for (const task of tasks) {
        if (task.status === 'proposed' || !task.stage) continue;
        const sub = subById.get(task.sub_project_id);
        const fields = sub?.part_id ? (fieldsByPart.get(sub.part_id) ?? []) : [];

        for (const person of task.assignees) {
            const key = `${person.id}:${task.stage.id}`;
            const row = rows.get(key) ?? { key, person: person.full_name || person.name, stage: task.stage.name, done: 0, total: 0, sums: new Map(), order: stageOrder.get(task.stage.id) ?? 0 };
            row.total += 1;
            if (task.status === 'done') row.done += 1;
            for (const field of fields) {
                const value = sub?.field_values?.[String(field.id)];
                const target = numberFields.find((f) => f.label === field.label && f.unit === field.unit);
                if (field.type === 'number' && typeof value === 'number' && target) row.sums.set(target.id, (row.sums.get(target.id) ?? 0) + value);
            }
            rows.set(key, row);
        }
    }

    const list = [...rows.values()].sort((a, b) => a.order - b.order || a.person.localeCompare(b.person, locale));
    if (list.length === 0) return null;

    return (
        <Section title={t('projects.workload.heading')} lead={t('projects.workload.lead')}>
            <div className="table-wrap mt-3">
                <table className="table">
                    <caption className="sr-only">{t('projects.workload.heading')}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{t('projects.workload.stage')}</th>
                            <th scope="col">{t('projects.workload.person')}</th>
                            <th scope="col">{t('projects.workload.tasks')}</th>
                            {numberFields.map((field) => (
                                <th key={field.id} scope="col">
                                    {field.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {list.map((row) => (
                            <tr key={row.key}>
                                <td className="whitespace-nowrap">{row.stage}</td>
                                <th scope="row" className="text-left font-semibold">
                                    {row.person}
                                </th>
                                <td className="num whitespace-nowrap">{t('projects.facts.tasks_value', { done: row.done, total: row.total })}</td>
                                {numberFields.map((field) => (
                                    <td key={field.id} className="num whitespace-nowrap">
                                        {row.sums.has(field.id) ? formatFieldValue(field, row.sums.get(field.id), locale, '') : <span className="text-muted">-</span>}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Section>
    );
}

/** Done against all tasks per stage, in pipeline order; proposals do not count yet. */
function StageProgress({ tasks, stages }: { tasks: TrackTask[]; stages: StageOption[] }) {
    const t = useT();
    const counted = tasks.filter((task) => task.status !== 'proposed');
    if (counted.length === 0) return null;

    const rows = [
        ...stages.map((stage) => ({ key: String(stage.id), name: stage.name, items: counted.filter((task) => task.stage?.id === stage.id) })),
        { key: 'none', name: t('tasks.list.filter_none'), items: counted.filter((task) => task.stage === null) },
    ].filter((row) => row.items.length > 0);

    return (
        <Section title={t('projects.stage_progress.heading')} lead={t('projects.stage_progress.lead')}>
            <ul className="rows m-0 mt-3 list-none p-0">
                {rows.map((row) => {
                    const done = row.items.filter((task) => task.status === 'done').length;
                    const label = t('projects.facts.tasks_value', { done, total: row.items.length });
                    return (
                        <li key={row.key} className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1.5 py-2.5 sm:grid-cols-[180px_minmax(0,1fr)_110px]">
                            <span className="font-semibold break-words">{row.name}</span>
                            <span
                                className="meter col-span-2 block sm:col-span-1 sm:row-start-1 sm:col-start-2"
                                role="progressbar"
                                aria-valuemin={0}
                                aria-valuemax={row.items.length}
                                aria-valuenow={done}
                                aria-label={`${row.name}: ${label}`}
                            >
                                <span style={{ width: `${Math.round((done / row.items.length) * 100)}%` }} />
                            </span>
                            <span className="num row-start-1 text-right text-sm sm:col-start-3">{label}</span>
                        </li>
                    );
                })}
            </ul>
        </Section>
    );
}
