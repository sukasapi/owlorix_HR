import type { EyeState } from '@/components/owl/OwlEyes';
import type { LocationFlag } from '@/components/PlaceChips';
import type { WeekTargetData } from '@/types';

export type BoardGroup = 'attention' | 'overtime' | 'working' | 'idle' | 'out' | 'leave' | 'not_started';
export type BoardStatus = 'prompted' | 'report_due' | 'overtime' | 'open' | 'idle' | 'interrupted' | 'out' | 'leave' | 'not_started';

export interface BoardPerson {
    id: number;
    name: string;
    initials: string;
    team_ids: number[];
    teams: string[];
    group: BoardGroup;
    status: BoardStatus;
    eyes: EyeState;
    since: string | null;
    device: string | null;
    regular_minutes: number;
    overtime_minutes: number;
    idle: {
        started_at: string | null;
        minutes: number;
        tag: 'rendering' | 'meeting' | 'break' | 'other' | null;
    } | null;
    needs_review: boolean;
    /** Approved leave today (docs/14); someone who clocks in anyway shows by their shift */
    leave: { type: string } | null;
    /** Approved permission to work from home today (docs/02 3.13); the person still shows by their shift */
    wfh: boolean;
    /** Mark on one of today's browser shifts, for a lead to look at */
    location_mark: { flag: LocationFlag; reviewed: boolean } | null;
    /** This week against the weekly target (docs/02 3.12); null for a type without one */
    week: WeekTargetData | null;
    /** The task this person's timer runs on now ("sedang mengerjakan"); null when no timer runs */
    task?: { id: number; title: string; project: string | null; started_at: string | null } | null;
}

export interface Board {
    date: string;
    generated_at: string;
    teams: { id: number; name: string }[];
    people: BoardPerson[];
}

export interface LocationReview {
    id: number;
    flag: LocationFlag;
    user_id: number;
    name: string | null;
    initials: string | null;
    work_date: string;
    clock_in_at: string;
    clock_out_at: string | null;
}

export interface TeamTodayProps {
    scope: { everyone: boolean; leads_team: boolean };
    board: Board;
    /** Marks nobody has looked at yet; null for a viewer who does not review them */
    location_reviews: LocationReview[] | null;
}
