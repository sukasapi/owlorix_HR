import type { TaskPriority, TaskStatus, AssigneeOption } from '@/pages/projects/taskTypes';
import type { Person } from '@/types';

/** A kind of jadwal, set by Superadmin (docs/21). */
export interface ScheduleType {
    id: number;
    name: string;
    uses_time: boolean;
    multi_day: boolean;
    is_active: boolean;
}

export interface ProjectRef {
    id: number;
    name: string;
    code: string | null;
}

/** Where a jadwal meets: a room of the studio, or its own link. */
export interface Meeting {
    room: { id: number; name: string } | null;
    /** "Discord", "Google Meet", or the site; null when its domain is no longer allowed */
    service: string | null;
    /** false when the room is closed or the domain is no longer allowed */
    usable: boolean;
    /** Only for people the meeting is for */
    url: string | null;
    /** The jadwal's own link, for the form; only for people who set jadwal */
    own_url: string | null;
    /** When Masuk shows */
    opens_at: string;
    closes_at: string;
}

/** One jadwal as the server presents it (SchedulePresenter). Dates are studio dates, `*_at` are UTC ISO strings. */
export interface Schedule {
    kind: 'schedule';
    key: string;
    id: number;
    title: string;
    type: ScheduleType | null;
    starts_on: string;
    ends_on: string;
    starts_at: string | null;
    ends_at: string | null;
    /** Studio wall-clock times (HH:MM) for the form */
    start_time: string | null;
    end_time: string | null;
    project: ProjectRef | null;
    people: Person[];
    /** No PIC: the jadwal is for everyone */
    everyone: boolean;
    note: string | null;
    href: string | null;
    /** null without a room or link */
    meeting: Meeting | null;
}

interface BoardBase {
    key: string;
    id: number;
    title: string;
    /** Studio date the item falls on; null only for tasks without a due date */
    date: string | null;
    project: ProjectRef | null;
    people: Person[];
    href: string | null;
}

export type BoardItem =
    | (BoardBase & { kind: 'task'; status: TaskStatus; priority: TaskPriority; sub_project: { id: number; name: string } | null })
    | (BoardBase & { kind: 'milestone'; milestone_kind: string })
    | (BoardBase & { kind: 'sub_project' })
    | (Schedule & { date: string; ongoing: boolean });

export type Scope = 'mine' | 'all';

export interface WeekBoardData {
    scope: Scope;
    /** The project view covers every open project (people who oversee projects) */
    studio: boolean;
    today: string;
    until: string;
    overdue: { items: BoardItem[]; total: number };
    days: { date: string; items: BoardItem[]; total: number }[];
    undated: { items: BoardItem[]; total: number } | null;
    capped: boolean;
    can_manage: boolean;
}

export interface ScheduleOptions {
    types: ScheduleType[];
    projects: ProjectRef[];
    people: AssigneeOption[];
    rooms: { id: number; name: string; service: string }[];
    /** Where a meeting link may lead */
    domains: string[];
}

export const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
