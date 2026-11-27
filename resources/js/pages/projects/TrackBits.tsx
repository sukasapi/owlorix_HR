import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Locale } from '@/types';
import { ArrowCounterClockwise, ChatCircleDots, CheckCircle, CircleDashed, CircleHalf, Clock, HourglassMedium, UserCircleCheck, WarningCircle } from '@phosphor-icons/react';
import type { CellState, ProjectCondition, ProjectSummary } from './taskTypes';

const CONDITION_ICON = { late: WarningCircle, attention: Clock, on_track: CheckCircle, empty: CircleDashed, done: CheckCircle } as const;

/** Red for late, the gold tint for "someone should look now", green when fine; always icon plus text. */
const CONDITION_TONE: Record<ProjectCondition, string> = { late: 'chip-bad', attention: 'chip-pending', on_track: 'chip-ok', empty: 'text-muted', done: 'chip-ok' };

export function ConditionChip({ condition }: { condition: ProjectCondition }) {
    const t = useT();
    const Icon = CONDITION_ICON[condition];

    return (
        <span className={`chip ${CONDITION_TONE[condition]}`}>
            <Icon weight="bold" size={14} aria-hidden className="flex-none" />
            {t(`projects.condition.${condition}`)}
        </span>
    );
}

/** One short line on why the condition is what it is, from the same numbers the server used. */
export function conditionReason(summary: ProjectSummary, t: ReturnType<typeof useT>, locale: Locale): string | null {
    const next = summary.next_milestone;

    switch (summary.condition) {
        case 'late': {
            const parts: string[] = [];
            if (summary.overdue > 0) parts.push(t('projects.condition.reason_tasks', { count: summary.overdue }));
            if (summary.milestones_overdue > 0) parts.push(t('projects.condition.reason_milestones', { count: summary.milestones_overdue }));
            return parts.join(', ');
        }
        case 'attention':
            return next ? t('projects.condition.reason_soon', { name: next.name, date: formatShortDate(next.due_date, locale) }) : null;
        case 'empty':
            return t('projects.condition.reason_empty');
        default:
            return null;
    }
}

export function ConditionLine({ summary }: { summary: ProjectSummary }) {
    const t = useT();
    const locale = useLocale();
    const reason = conditionReason(summary, t, locale);

    return (
        <span className="flex flex-col items-start gap-0.5">
            <ConditionChip condition={summary.condition} />
            {reason && <span className="text-sm break-words text-muted">{reason}</span>}
        </span>
    );
}

const CELL_ICON = { client: UserCircleCheck, proposed: ChatCircleDots, todo: CircleDashed, in_progress: CircleHalf, in_review: HourglassMedium, changes_requested: ArrowCounterClockwise, done: CheckCircle } as const;

/**
 * The state of one stage of one sub project. Color only for done (green) and revision (red); gold only when one of
 * its tasks waits for the viewer, the one accent of the grid. An optional stage without a task is not used here.
 */
export function CellChip({ state, mine = false, compact = false, optional = false }: { state: CellState; mine?: boolean; compact?: boolean; optional?: boolean }) {
    const t = useT();

    if (state === 'none') {
        return (
            <span className="text-sm text-muted">
                <span aria-hidden>{optional ? '–' : '·'}</span>
                <span className="sr-only">{t(optional ? 'projects.cell.skipped' : 'projects.cell.none')}</span>
            </span>
        );
    }

    const Icon = CELL_ICON[state];
    const tone = mine ? 'chip-pending' : state === 'done' ? 'chip-ok' : state === 'changes_requested' ? 'chip-bad' : state === 'todo' ? 'text-muted' : '';

    return (
        <span className={`chip ${tone}`}>
            <Icon weight="bold" size={14} aria-hidden className="flex-none" />
            <span className={compact ? 'sr-only sm:not-sr-only' : ''}>{t(`projects.cell.${state}`)}</span>
        </span>
    );
}
