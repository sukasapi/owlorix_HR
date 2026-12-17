import type { Person } from '@/types';

export type TaskStatus = 'proposed' | 'rejected' | 'todo' | 'in_progress' | 'in_review' | 'changes_requested' | 'done';
/** One assignee's own part of a task (docs/15): their evidence and their review. */
export type PartStatus = 'open' | 'submitted' | 'changes_requested' | 'approved';
export type TaskPriority = 'low' | 'normal' | 'high' | 'urgent';

/** Who a task list shows as working on it: `name` is the nickname, `full_name` is read out by screen readers. */
export interface AssigneeName extends Person {
    full_name: string;
}

/** A person on a task, with the state of their part. */
export interface Assignee extends AssigneeName {
    part_status: PartStatus;
}
export type ProjectStatus = 'planned' | 'active' | 'done';
export type PipelinePhase = 'pre_production' | 'production' | 'post_production';

export const PHASES: PipelinePhase[] = ['pre_production', 'production', 'post_production'];

/** A production pipeline stage. Inactive stages stay on the tasks that have them but are not offered for new ones. */
export interface StageOption {
    id: number;
    name: string;
    phase: PipelinePhase;
    is_active: boolean;
}

/** Hour budget, sent only to people with projects.budget. `minutes` is null when no budget is set. */
export interface BudgetData {
    minutes: number | null;
    logged_minutes: number;
}

export interface TaskRow {
    id: number;
    title: string;
    status: TaskStatus;
    priority: TaskPriority;
    stage: StageOption | null;
    due_date: string | null;
    estimate_minutes: number | null;
    evidence_required: boolean;
    /** The client approves this task after the lead (docs/18 section 9.5) */
    client_review: boolean;
    /** Only for done tasks with client review: still waiting for the client, or approved */
    client: 'waiting' | 'approved' | null;
    /** First assigned first; empty when nobody is on the task yet */
    assignees: Assignee[];
    /** The viewer's own part; only on lists built for one person (Tugas saya, a sub project) */
    my_part?: PartStatus | null;
    creator: Person | null;
    logged_minutes: number;
    decision_note: string | null;
    updated_at: string | null;
    project?: { id: number; name: string; code: string | null } | null;
    sub_project?: { id: number; name: string } | null;
}

/** A stage of a kind: `optional` is not ticked by default, `client` is approved by the client after the lead. */
export interface PartStage extends StageOption {
    optional: boolean;
    client: boolean;
}

export type FieldType = 'number' | 'text' | 'select' | 'checkbox';

/** An extra value each sub project of a kind carries, such as the duration of a shot (docs/18 section 9.3). */
export interface PartField {
    id: number;
    label: string;
    type: FieldType;
    unit: string | null;
    options: string[];
}

export type FieldValue = number | string | boolean;

/** A kind of sub project in a project type (Aset, Shot) and the stages it goes through, in pipeline order (docs/18). */
export interface TypePart {
    id: number;
    name: string;
    stages: PartStage[];
    fields: PartField[];
}

/** Related projects under one name: the episodes of a series, the jobs of one client (docs/18 section 9.1). */
export interface ProgramInfo {
    id: number;
    name: string;
    description: string | null;
}

export interface ProjectTypeInfo {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
}

export interface ProjectTypeWithParts extends ProjectTypeInfo {
    parts: TypePart[];
}

/** Worked out on the server from written rules (docs/18 section 4, ProjectTracker). */
export type ProjectCondition = 'late' | 'attention' | 'on_track' | 'empty' | 'done';

export interface MilestoneBrief {
    id: number;
    name: string;
    kind: string;
    due_date: string;
    status: 'done' | 'overdue' | 'soon' | 'scheduled';
    days_until: number;
}

/** Where a project stands. Counts leave out proposals and rejected tasks. */
export interface ProjectSummary {
    tasks_total: number;
    tasks_done: number;
    tasks_open: number;
    overdue: number;
    review: number;
    proposed: number;
    unassigned: number;
    /** Finished by the studio, still waiting for the client */
    client_waiting: number;
    milestones_overdue: number;
    next_milestone: MilestoneBrief | null;
    current_stage: StageOption | null;
    condition: ProjectCondition;
}

export interface SubProjectData {
    id: number;
    project_id: number;
    /** The kind from the project type; null for sub projects without one */
    part_id?: number | null;
    /** Sent only where the page needs the kind's stages */
    part?: TypePart | null;
    /** A group inside the project, such as a scene; null when not grouped */
    group_name?: string | null;
    name: string;
    /** Values of the kind's fields, keyed by field id */
    field_values?: Record<string, FieldValue>;
    description: string | null;
    status: ProjectStatus;
    due_date: string | null;
    lead: Person | null;
    tasks_total?: number;
    tasks_done?: number;
    tasks_waiting?: number;
}

export interface PersonOption {
    id: number;
    name: string;
    username: string;
}

/** Someone a lead can put on a task: a project member, or a current assignee (`active` false once deactivated). */
export interface AssigneeOption extends Person {
    username: string;
    active: boolean;
}

export interface RunningTimer {
    session_id: number;
    task_id: number;
    task_title: string;
    started_at: string;
}

/** A task in the tracking views of one project: which sub project it sits in and its place there. */
export interface TrackTask extends TaskRow {
    sub_project_id: number;
    position: number;
}

/**
 * The four buckets people read status in (same as Monitor kerja): not started, being worked on (revisions too),
 * waiting for someone's decision (proposal or review), done.
 */
export type StatusGroup = 'todo' | 'doing' | 'waiting' | 'done';

export function groupOf(status: TaskStatus): StatusGroup | null {
    switch (status) {
        case 'todo':
            return 'todo';
        case 'in_progress':
        case 'changes_requested':
            return 'doing';
        case 'proposed':
        case 'in_review':
            return 'waiting';
        case 'done':
            return 'done';
        default:
            return null;
    }
}

export const OPEN_STATUSES: TaskStatus[] = ['todo', 'in_progress', 'changes_requested', 'in_review'];

export function isOverdue(task: Pick<TaskRow, 'status' | 'due_date'>, today: string): boolean {
    return task.due_date !== null && OPEN_STATUSES.includes(task.status) && task.due_date < today;
}

/**
 * The state of one stage in one sub project, from its tasks: the state that most needs someone wins (revision, then
 * review, then work, then not started); done only when every task is done.
 */
export type CellState = 'none' | 'proposed' | 'todo' | 'in_progress' | 'in_review' | 'changes_requested' | 'client' | 'done';

export function cellState(tasks: Pick<TaskRow, 'status' | 'client'>[]): CellState {
    if (tasks.length === 0) return 'none';
    const has = (status: TaskStatus) => tasks.some((task) => task.status === status);
    if (has('changes_requested')) return 'changes_requested';
    if (has('in_review')) return 'in_review';
    if (has('in_progress')) return 'in_progress';
    if (has('todo')) return 'todo';
    if (tasks.every((task) => task.status === 'done')) return tasks.some((task) => task.client === 'waiting') ? 'client' : 'done';
    return 'proposed';
}

/** A field value as people read it: the number with its unit, yes for a ticked box, the text as is. */
export function formatFieldValue(field: PartField, value: FieldValue | undefined, locale: string, yes: string): string {
    if (value === undefined || value === null || value === '' || value === false) return '';
    if (field.type === 'checkbox') return yes;
    if (field.type === 'number') return `${new Intl.NumberFormat(locale).format(Number(value))}${field.unit ? ` ${field.unit}` : ''}`;
    return String(value);
}

/** Sum of a number field over sub projects; null when none of them has a value. */
export function sumField(field: PartField, subs: Pick<SubProjectData, 'field_values'>[]): number | null {
    let total: number | null = null;
    for (const sub of subs) {
        const value = sub.field_values?.[String(field.id)];
        if (typeof value === 'number') total = (total ?? 0) + value;
    }
    return total;
}

/** Order of the groups on a sub project: what needs a decision first, finished work last. */
export const STATUS_ORDER: TaskStatus[] = ['proposed', 'in_review', 'changes_requested', 'in_progress', 'todo', 'done', 'rejected'];

/**
 * Fill per status on top of `.chip-task` (grey when empty). Waiting states stay grey: gold (`is-need`) is only for a
 * decision that waits for the viewer, which the caller knows and the status does not.
 */
export const STATUS_CHIP: Record<TaskStatus, string> = {
    proposed: '',
    in_review: '',
    changes_requested: 'is-bad',
    in_progress: 'is-doing',
    todo: '',
    done: 'is-ok',
    rejected: 'is-bad',
};

/** Fill per part, the same tones as the task statuses. */
export const PART_CHIP: Record<PartStatus, string> = {
    open: '',
    submitted: '',
    changes_requested: 'is-bad',
    approved: 'is-ok',
};

/** Today in the studio time zone as Y-m-d, to compare with due dates. */
export function studioToday(timezone: string): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: timezone }).format(new Date());
}
