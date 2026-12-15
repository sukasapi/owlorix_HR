import AppShell from '@/layouts/AppShell';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { SelectField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, Plus } from '@phosphor-icons/react';
import { useEffect, useId, useRef, useState } from 'react';
import { BudgetMeter } from './BudgetMeter';
import { AddStagesDialog } from './AddStagesDialog';
import { SubProjectDialog } from './SubProjectDialog';
import { PersonLine, TaskListItem } from './TaskBits';
import { CellChip } from './TrackBits';
import { TaskDialog } from './TaskDialog';
import { ReorderGroup } from './TaskReorder';
import {
    type AssigneeOption,
    type BudgetData,
    cellState,
    formatFieldValue,
    PHASES,
    type PersonOption,
    type ProjectStatus,
    type StageOption,
    STATUS_ORDER,
    type SubProjectData,
    type TaskPriority,
    type TaskRow,
    type TaskStatus,
    type TypePart,
} from './taskTypes';

interface PageProps {
    project: { id: number; name: string; code: string | null; status: ProjectStatus };
    sub_project: SubProjectData;
    tasks: TaskRow[];
    can: { manage: boolean; lead: boolean; reorder: boolean; create_task: boolean; propose_task: boolean; budget: boolean };
    /** Project members a lead can put on a task; empty for everyone else */
    people: AssigneeOption[];
    max_assignees: number;
    leads: PersonOption[];
    statuses: ProjectStatus[];
    priorities: TaskPriority[];
    stages: StageOption[];
    /** Stages of the kind with no task yet; only for someone who may add tasks here */
    missing_stages: (StageOption & { optional: boolean })[];
    /** Kinds of sub project of the project type, for the edit form; empty without a type or right to edit */
    parts: TypePart[];
    /** The kind is fixed once the sub project has tasks */
    part_locked: boolean;
    /** Only for people with projects.budget; absent for everyone else. */
    budget?: BudgetData;
}

const STAGE_PARAM = 'tahap';

function stageFromUrl(): string {
    if (typeof window === 'undefined') return 'all';
    return new URLSearchParams(window.location.search).get(STAGE_PARAM) ?? 'all';
}

/** 'all', 'none' (tasks without a stage), or a stage id as text */
type StageFilter = string;

/**
 * One sub project: tasks grouped by where they stand, decisions first (DESIGN.md: focal point is what needs an answer).
 * A list instead of a board so it reads the same on a phone.
 */
export default function SubProjectShow() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const locale = useLocale();
    const { project, sub_project: sub, tasks, can } = props;
    const [dialog, setDialog] = useState<'task' | 'edit' | 'stages' | null>(null);
    const [showRejected, setShowRejected] = useState(false);
    const [stageFilter, setStageFilter] = useState<StageFilter>('all');
    const [reordering, setReordering] = useState(false);
    const [moving, setMoving] = useState(false);
    const [moveFailed, setMoveFailed] = useState(false);
    const [announce, setAnnounce] = useState('');
    const [focusAfterMove, setFocusAfterMove] = useState<{ id: number; direction: 'up' | 'down' } | null>(null);
    const groupsRef = useRef<HTMLDivElement>(null);
    const partStages = sub.part?.stages ?? [];
    const allowedStageIds = partStages.length > 0 ? partStages.map((stage) => stage.id) : null;
    const requiredMissing = props.missing_stages.filter((stage) => !stage.optional).length;

    // A cell of the project's stage grid links here with ?tahap=<id>
    useEffect(() => setStageFilter(stageFromUrl()), []);

    const chooseStage = (value: string) => {
        setStageFilter(value);
        const url = new URL(window.location.href);
        if (value === 'all') url.searchParams.delete(STAGE_PARAM);
        else url.searchParams.set(STAGE_PARAM, value);
        window.history.replaceState(window.history.state, '', url);
    };

    // The filter lists only stages that tasks here use, in pipeline order
    const usedIds = new Set(tasks.map((task) => task.stage?.id).filter((id): id is number => id !== undefined));
    const usedStages = props.stages.filter((stage) => usedIds.has(stage.id));
    const hasUnstaged = tasks.some((task) => task.stage === null);
    const visible = tasks.filter((task) => (stageFilter === 'all' ? true : stageFilter === 'none' ? task.stage === null : String(task.stage?.id) === stageFilter));

    const byStatus = (status: TaskStatus) => visible.filter((task) => task.status === status);
    const rejected = byStatus('rejected');
    const canAdd = can.create_task || can.propose_task;
    const closed = sub.status === 'done' || project.status === 'done';
    // Reordering works on whole status groups, so it needs at least one group with two tasks and no stage filter
    const canReorder = can.reorder && STATUS_ORDER.some((status) => status !== 'rejected' && tasks.filter((task) => task.status === status).length > 1);
    const showReorder = reordering && canReorder;

    // React re-inserts the moved row, which drops focus; put it back on the same arrow, or the other one at an end
    useEffect(() => {
        if (!focusAfterMove) return;
        const { id, direction } = focusAfterMove;
        const other = direction === 'up' ? 'down' : 'up';
        const same = groupsRef.current?.querySelector<HTMLButtonElement>(`[data-move="${id}-${direction}"]:not(:disabled)`);
        (same ?? groupsRef.current?.querySelector<HTMLButtonElement>(`[data-move="${id}-${other}"]`))?.focus();
        setFocusAfterMove(null);
    }, [tasks, focusAfterMove]);

    const failMove = () => {
        setMoveFailed(true);
        return false;
    };

    const move = (task: TaskRow, index: number, via: 'drag' | 'up' | 'down', done: () => void) => {
        setMoveFailed(false);
        const total = tasks.filter((item) => item.status === task.status).length;
        router.post(
            route('tasks.move', task.id),
            { index },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setMoving(true),
                onFinish: () => {
                    setMoving(false);
                    done();
                },
                onSuccess: () => {
                    setAnnounce(t('tasks.order.moved', { name: task.title, position: index + 1, total }));
                    if (via !== 'drag') setFocusAfterMove({ id: task.id, direction: via });
                },
                onError: () => setMoveFailed(true),
                onHttpException: failMove,
                onNetworkError: failMove,
            },
        );
    };

    const toggleReorder = () => {
        chooseStage('all');
        setMoveFailed(false);
        setReordering((on) => !on);
    };

    return (
        <AppShell title={`${sub.name} · ${project.name}`}>
            <p className="m-0 text-sm text-muted">
                <Link href={route('projects.index')} className="link">
                    {t('projects.title')}
                </Link>
                {' / '}
                <Link href={route('projects.show', project.id)} className="link">
                    {project.name}
                </Link>
            </p>

            <div className="mt-1 flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    {sub.group_name && <p className="m-0 text-sm font-semibold text-muted">{sub.group_name}</p>}
                    <h1 className="h1 break-words">{sub.name}</h1>
                    <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-muted">
                        <PersonLine person={sub.lead} fallback={t('tasks.sub.no_lead')} />
                        <span>{t(`projects.status.${sub.status}`)}</span>
                        {sub.due_date && <span className="num">{t('tasks.sub.due', { date: formatShortDate(sub.due_date, locale) })}</span>}
                    </div>
                    {(sub.part?.fields ?? []).length > 0 && (
                        <dl className="m-0 mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                            {(sub.part?.fields ?? []).map((field) => {
                                const value = formatFieldValue(field, sub.field_values?.[String(field.id)], locale, t('projects.fields.yes'));
                                return (
                                    <div key={field.id} className="flex gap-1.5">
                                        <dt className="text-muted">{field.label}</dt>
                                        <dd className="num m-0 font-semibold">{value || <span className="font-normal text-muted">{t('projects.fields.empty')}</span>}</dd>
                                    </div>
                                );
                            })}
                        </dl>
                    )}
                    {sub.description && <p className="m-0 mt-3 max-w-[70ch] whitespace-pre-line">{sub.description}</p>}
                </div>
                <div className="flex flex-wrap gap-2">
                    {props.missing_stages.length > 0 && !showReorder && (
                        // Only optional stages left (FX on a shot without simulation): offered, but quietly
                        <button type="button" className={requiredMissing > 0 ? 'btn btn-secondary' : 'btn btn-quiet'} onClick={() => setDialog('stages')}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {requiredMissing > 0 ? t('projects.steps.add_missing', { count: requiredMissing }) : t('projects.steps.add_optional')}
                        </button>
                    )}
                    {canReorder && (
                        <button type="button" className="btn btn-secondary" aria-pressed={showReorder} onClick={toggleReorder}>
                            {showReorder ? (
                                <>
                                    <Check weight="bold" size={18} aria-hidden />
                                    {t('tasks.order.done')}
                                </>
                            ) : (
                                t('tasks.order.start')
                            )}
                        </button>
                    )}
                    {canAdd && !showReorder && (
                        <button type="button" className="btn btn-primary" onClick={() => setDialog('task')}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {can.create_task ? t('tasks.list.add') : t('tasks.list.propose')}
                        </button>
                    )}
                    {can.manage && (
                        <button type="button" className="btn btn-secondary" onClick={() => setDialog('edit')}>
                            {t('tasks.sub.edit')}
                        </button>
                    )}
                </div>
            </div>

            {partStages.length > 0 && <StageStrip part={sub.part as TypePart} tasks={tasks} active={stageFilter} onChoose={(id) => chooseStage(stageFilter === id ? 'all' : id)} />}

            {props.budget && (
                <div className="mt-5 max-w-[560px]">
                    <BudgetMeter
                        budget={props.budget}
                        source={t('projects.budget.source_sub')}
                        action={
                            can.manage && (
                                <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => setDialog('edit')}>
                                    {t('projects.budget.set')}
                                </button>
                            )
                        }
                    />
                </div>
            )}

            <p className="m-0 mt-4 max-w-[70ch] text-sm">
                {showReorder
                    ? t('tasks.order.hint')
                    : closed
                      ? t('tasks.list.closed_note')
                      : can.create_task
                        ? t('tasks.list.lead_hint')
                        : can.propose_task
                          ? t('tasks.list.propose_hint')
                          : t('tasks.list.cannot_propose')}
            </p>

            <p className="sr-only" aria-live="polite">
                {announce}
            </p>
            {moveFailed && (
                <Notice tone="danger" className="mt-4">
                    {t('tasks.order.failed')}
                </Notice>
            )}

            {tasks.length === 0 ? (
                <div className="card mt-6 px-5 py-5">
                    <p className="m-0 font-semibold">{t('tasks.list.empty_title')}</p>
                    <p className="m-0 mt-1 text-sm text-muted">{can.create_task ? t('tasks.list.empty_lead') : t('tasks.list.empty_member')}</p>
                </div>
            ) : (
                <div ref={groupsRef} className="mt-6 flex flex-col gap-7">
                    {usedStages.length > 0 && !showReorder && (
                        <SelectField className="w-full sm:max-w-[320px]" label={t('tasks.list.filter_stage')} value={stageFilter} onChange={(e) => chooseStage(e.target.value)}>
                            <option value="all">{t('tasks.list.filter_all')}</option>
                            {hasUnstaged && <option value="none">{t('tasks.list.filter_none')}</option>}
                            {PHASES.map((phase) => {
                                const inPhase = usedStages.filter((stage) => stage.phase === phase);
                                if (inPhase.length === 0) return null;
                                return (
                                    <optgroup key={phase} label={t(`pipeline.phase.${phase}`)}>
                                        {inPhase.map((stage) => (
                                            <option key={stage.id} value={stage.id}>
                                                {stage.name}
                                            </option>
                                        ))}
                                    </optgroup>
                                );
                            })}
                        </SelectField>
                    )}
                    {visible.length === 0 && (
                        <div className="card px-5 py-5">
                            <p className="m-0 font-semibold">{t('tasks.list.filter_empty')}</p>
                            <button type="button" className="btn btn-quiet btn-sm mt-1 min-h-11 px-0" onClick={() => chooseStage('all')}>
                                {t('tasks.list.filter_reset')}
                            </button>
                        </div>
                    )}
                    {STATUS_ORDER.filter((status) => status !== 'rejected').map((status) => {
                        const items = byStatus(status);
                        if (items.length === 0) return null;
                        if (showReorder && items.length > 1) return <ReorderGroup key={status} status={status} items={items} busy={moving} onMove={move} />;
                        return <TaskGroup key={status} status={status} items={items} />;
                    })}
                    {rejected.length > 0 && !showReorder && (
                        <div>
                            <button type="button" className="btn btn-quiet btn-sm min-h-11 px-0" aria-expanded={showRejected} onClick={() => setShowRejected((v) => !v)}>
                                {showRejected ? t('tasks.list.rejected_hide') : t('tasks.list.rejected_toggle', { count: rejected.length })}
                            </button>
                            {showRejected && <TaskGroup status="rejected" items={rejected} />}
                        </div>
                    )}
                </div>
            )}

            {dialog === 'task' && (
                <TaskDialog
                    mode={can.create_task ? 'create' : 'propose'}
                    lead={can.create_task}
                    projectId={project.id}
                    subProjectId={sub.id}
                    people={props.people}
                    maxAssignees={props.max_assignees}
                    priorities={props.priorities}
                    stages={props.stages}
                    allowedStageIds={allowedStageIds}
                    defaultStageId={stageFilter !== 'all' && stageFilter !== 'none' ? Number(stageFilter) : null}
                    clientStageIds={partStages.filter((stage) => stage.client).map((stage) => stage.id)}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'edit' && (
                <SubProjectDialog
                    projectId={project.id}
                    subProject={sub}
                    leads={props.leads}
                    statuses={props.statuses}
                    parts={props.parts}
                    partLocked={props.part_locked}
                    budgetMinutes={props.budget?.minutes}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'stages' && <AddStagesDialog projectId={project.id} subProjectId={sub.id} stages={props.missing_stages} people={props.people} onClose={() => setDialog(null)} />}
        </AppShell>
    );
}

/**
 * The stages of this sub project in pipeline order with where each stands: the clear sequence of steps (docs/18
 * section 5). "Berikutnya" marks the first stage still to do: not done, not only waiting for the client, and not an
 * optional stage this sub project does not use. Pressing a stage filters the list to it.
 */
function StageStrip({ part, tasks, active, onChoose }: { part: TypePart; tasks: TaskRow[]; active: string; onChoose: (stageId: string) => void }) {
    const t = useT();
    const headingId = useId();
    const live = tasks.filter((task) => task.status !== 'rejected');
    const states = part.stages.map((stage) => ({ stage, state: cellState(live.filter((task) => task.stage?.id === stage.id)) }));
    const next = states.find((item) => item.state !== 'done' && item.state !== 'client' && !(item.stage.optional && item.state === 'none'))?.stage.id;

    return (
        <section aria-labelledby={headingId} className="mt-6">
            <h2 id={headingId} className="m-0 text-base font-semibold">
                {t('projects.strip.heading', { part: part.name })}
            </h2>
            <ol className="m-0 mt-2 flex list-none flex-wrap gap-2 p-0">
                {states.map(({ stage, state }, i) => {
                    const pressed = active === String(stage.id);
                    return (
                        <li key={stage.id}>
                            <button
                                type="button"
                                aria-pressed={pressed}
                                onClick={() => onChoose(String(stage.id))}
                                className={`flex min-h-11 items-center gap-2 rounded-[var(--radius-sm)] border px-3 py-1.5 text-left ${pressed ? 'border-[var(--primary-bg)] bg-[var(--selected)]' : 'border-line'}`}
                            >
                                <span className="num text-sm text-muted">{i + 1}</span>
                                <span className="text-sm font-semibold">{stage.name}</span>
                                <CellChip state={state} compact optional={stage.optional} />
                                {stage.id === next && <span className="text-sm font-semibold text-teal-text">{t('projects.strip.next')}</span>}
                            </button>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

function TaskGroup({ status, items }: { status: TaskStatus; items: TaskRow[] }) {
    const t = useT();
    const headingId = useId();

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="m-0 flex items-center gap-2 text-base font-semibold">
                {t(`tasks.status.${status}`)}
                <span className="num font-normal text-muted">({items.length})</span>
            </h2>
            <ul className="card m-0 mt-2 list-none divide-y divide-line p-0">
                {items.map((task) => (
                    <TaskListItem key={task.id} task={task} showStatus={false} />
                ))}
            </ul>
        </section>
    );
}
