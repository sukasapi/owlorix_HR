import type { StudioAnnouncements } from '@/pages/announcements/types';
import type { Schedule } from '@/pages/schedules/types';
import type { Person } from '@/types';

export type StatusKey = 'available' | 'focus' | 'meeting' | 'break';
export type StudioGroup = 'in' | 'out' | 'away' | 'not_in' | 'off';

export interface TaskRef {
    id: number;
    title: string;
    project: string | null;
}

export interface StudioPerson extends Person {
    full_name: string;
    job_title: string | null;
    teams: string[];
    group: StudioGroup;
    /** Only while clocked in */
    status: { key: StatusKey; note: string | null; until_at: string | null } | null;
    /** `studio` when the person clocked in on a PC marked as a studio PC; null means it is not known */
    /** `remote`: working today with permission to work from home, not on a studio PC */
    location: 'studio' | 'remote' | null;
    /** null also when the viewer may not see what this person works on */
    task: TaskRef | null;
}

export interface HelpRow {
    id: number;
    person: Person;
    body: string;
    status: 'open' | 'taken';
    task: TaskRef | null;
    taken_by: Person | null;
    created_at: string;
}

export type AgendaRow = Schedule & { mine: boolean };

export interface StudioData {
    generated_at: string;
    /** Studio date (Y-m-d) */
    date: string;
    me: StudioPerson | null;
    people: StudioPerson[];
    agenda: AgendaRow[];
    help: {
        own: HelpRow | null;
        asking: HelpRow[];
        helping: HelpRow[];
    };
}

export interface StudioPageProps {
    studio: StudioData;
    announcements: StudioAnnouncements;
    task_choices: TaskRef[];
    focus_minutes: number[];
}
