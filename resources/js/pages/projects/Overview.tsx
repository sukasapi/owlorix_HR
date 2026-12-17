import { Card, CardBand, CardBody } from '@/components/ui/Card';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { CheckCircle } from '@phosphor-icons/react';
import { type ReactNode, useId } from 'react';
import type { TaskShow } from './ProjectTasks';
import { StatusChip } from './TaskBits';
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
    /** The project's description, shown in its own card */
    about: string | null;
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
 * Ringkasan, the first tab of a project (docs/18 section 4, docs/desainUI_v3 picture 10). Under the condition card
 * that the page draws, the wide column holds "Perlu perhatian", the focal card (late work, work waiting for a
 * decision, open tasks nobody is on, each group under a band), then the workload. The narrow column holds the setup
 * steps of a new project, progress per stage, and the description. Below 1280px the columns stack.
 */
export function Overview({ summary, tasks, subs, stages, waitingIds, parts, setup, about, onShowTasks }: Props) {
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
    const attention = late.length + waiting.length + unassigned.length + client.length;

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
        <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <div className="flex min-w-0 flex-col gap-4">
                <Card title={t('projects.attention.heading')} count={attention > 0 ? attention : undefined}>
                    {attention === 0 ? (
                        <CardBody>
                            <p className="m-0 text-muted">{summary.tasks_total === 0 ? t('projects.attention.no_tasks') : t('projects.attention.clear')}</p>
                        </CardBody>
                    ) : (
                        <>
                            <AttentionGroup title={t('projects.attention.late')} tasks={late} subName={subName} waitingIds={waitingIds} tone="late" onAll={() => onShowTasks('late')} />
                            <AttentionGroup title={t('projects.attention.waiting')} tasks={waiting} subName={subName} waitingIds={waitingIds} onAll={() => onShowTasks('waiting')} />
                            <AttentionGroup title={t('projects.attention.unassigned')} tasks={unassigned} subName={subName} waitingIds={waitingIds} onAll={() => onShowTasks('unassigned')} />
                            <AttentionGroup title={t('projects.attention.client')} tasks={client} subName={subName} waitingIds={waitingIds} onAll={() => onShowTasks('client')} />
                        </>
                    )}
                </Card>
                <Workload tasks={tasks} subs={subs} stages={stages} parts={parts} />
            </div>

            <div className="flex min-w-0 flex-col gap-4">
                {showSetup && (
                    <Card title={t('projects.setup.heading')} aside={<span className="num text-sm text-muted">{t('projects.setup.progress', { done: doneSteps, total: steps.length })}</span>}>
                        <ol className="card-rows">
                            {steps.map((step, i) => (
                                <li key={step.key} className="card-row flex items-start gap-3">
                                    {step.done ? (
                                        <CheckCircle weight="bold" size={22} className="flex-none text-success" aria-hidden />
                                    ) : (
                                        <span className="num inline-flex size-[22px] flex-none items-center justify-center rounded-full border border-line-strong text-xs font-semibold" aria-hidden>
                                            {i + 1}
                                        </span>
                                    )}
                                    <span className="min-w-0">
                                        <span className={`block break-words ${step.done ? 'text-muted' : 'font-semibold'}`}>
                                            <span className="sr-only">{step.done ? t('projects.setup.done_sr') : t('projects.setup.todo_sr')}</span>
                                            {t(`projects.setup.steps.${step.key}`)}
                                        </span>
                                        {!step.done && <span className="block text-sm text-muted">{t(`projects.setup.hints.${step.key}`)}</span>}
                                        {!step.done && step.key === nextStep && <span className="mt-2.5 block">{step.action}</span>}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </Card>
                )}
                <StageProgress tasks={tasks} stages={stages} />
                {about && (
                    <Card title={t('projects.about')}>
                        <CardBody>
                            <p className="m-0 break-words whitespace-pre-line">{about}</p>
                        </CardBody>
                    </Card>
                )}
            </div>
        </div>
    );
}

/** The next setup step's button: the one primary button of Ringkasan. */
function StepButton({ onClick, label }: { onClick: () => void; label: string }) {
    return (
        <button type="button" className="btn btn-primary btn-sm min-h-11" onClick={onClick}>
            {label}
        </button>
    );
}

function AttentionGroup({ title, tasks, subName, waitingIds, tone, onAll }: { title: string; tasks: TrackTask[]; subName: Map<number, string>; waitingIds: number[]; tone?: 'late'; onAll: () => void }) {
    const t = useT();
    const locale = useLocale();
    const headingId = useId();
    if (tasks.length === 0) return null;

    return (
        <div role="group" aria-labelledby={headingId}>
            <CardBand id={headingId} title={title} detail={tasks.length} />
            <ul className="card-rows">
                {tasks.slice(0, PREVIEW).map((task) => (
                    <li key={task.id} className="card-row flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                        <span className="min-w-0">
                            <Link href={route('tasks.show', task.id)} className="font-semibold break-words text-ink hover:underline">
                                {task.title}
                            </Link>
                            <span className="block text-sm break-words text-muted">{[subName.get(task.sub_project_id), task.stage?.name].filter(Boolean).join(', ')}</span>
                        </span>
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1.5 sm:flex-none sm:justify-end">
                            {(waitingIds.includes(task.id) || task.status === 'proposed') && <StatusChip status={task.status} client={task.client} yours={waitingIds.includes(task.id)} />}
                            {task.due_date && (
                                <span className={`num text-sm ${tone === 'late' ? 'font-semibold text-danger' : 'text-muted'}`}>
                                    {tone === 'late' ? t('projects.tasks_tab.late_on', { date: formatShortDate(task.due_date, locale) }) : t('tasks.list.due', { date: formatShortDate(task.due_date, locale) })}
                                </span>
                            )}
                        </span>
                    </li>
                ))}
                {tasks.length > PREVIEW && (
                    <li className="card-row py-1">
                        <button type="button" className="btn btn-quiet btn-sm min-h-11 px-0" onClick={onAll}>
                            {t('projects.attention.see_all', { count: tasks.length })}
                        </button>
                    </li>
                )}
            </ul>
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
        <Card title={t('projects.workload.heading')}>
            <div className="overflow-x-auto">
                <table className="table">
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
                                <td>{row.stage}</td>
                                <th scope="row" className="row-head text-left font-semibold break-words">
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
            {numberFields.length > 0 && <p className="card-foot m-0">{t('projects.workload.foot')}</p>}
        </Card>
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
        <Card title={t('projects.stage_progress.heading')}>
            <ul className="card-rows">
                {rows.map((row) => {
                    const done = row.items.filter((task) => task.status === 'done').length;
                    const label = t('projects.facts.tasks_value', { done, total: row.items.length });
                    return (
                        <li key={row.key} className="card-row grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2">
                            <span className="text-sm break-words">{row.name}</span>
                            <span className="num text-sm text-muted">{label}</span>
                            <span className="meter col-span-2 block" role="progressbar" aria-valuemin={0} aria-valuemax={row.items.length} aria-valuenow={done} aria-label={`${row.name}: ${label}`}>
                                <span style={{ width: `${Math.round((done / row.items.length) * 100)}%` }} />
                            </span>
                        </li>
                    );
                })}
            </ul>
        </Card>
    );
}
