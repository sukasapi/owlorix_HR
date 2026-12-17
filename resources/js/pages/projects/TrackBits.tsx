import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Locale } from '@/types';
import { ArrowCounterClockwise, CheckCircle, CircleDashed, Clock, HourglassMedium, PlayCircle, WarningCircle } from '@phosphor-icons/react';
import type { CellState, ProjectCondition, ProjectSummary } from './taskTypes';

const CONDITION_ICON = { late: WarningCircle, attention: Clock, on_track: CheckCircle, empty: CircleDashed, done: CheckCircle } as const;

/** Red for late, gold for "someone should look now", green when fine, grey without tasks; a fill, an icon, and the word. */
const CONDITION_TONE: Record<ProjectCondition, string> = { late: 'is-bad', attention: 'is-need', on_track: 'is-ok', empty: '', done: 'is-ok' };

export function ConditionChip({ condition }: { condition: ProjectCondition }) {
    const t = useT();
    const Icon = CONDITION_ICON[condition];

    return (
        <span className={`chip chip-task ${CONDITION_TONE[condition]}`}>
            <Icon weight="bold" size={14} aria-hidden />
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

/** The condition chip and its reason; `inline` puts the reason beside the chip, for a list row on a phone. */
export function ConditionLine({ summary, inline = false }: { summary: ProjectSummary; inline?: boolean }) {
    const t = useT();
    const locale = useLocale();
    const reason = conditionReason(summary, t, locale);

    return (
        <span className={inline ? 'flex flex-wrap items-center gap-x-2.5 gap-y-1' : 'flex flex-col items-start gap-0.5'}>
            <ConditionChip condition={summary.condition} />
            {reason && <span className="text-sm break-words text-muted">{reason}</span>}
        </span>
    );
}

/** The same icons as the task status chips, so a cell and the task behind it look alike. */
const CELL_ICON = { client: HourglassMedium, proposed: HourglassMedium, todo: CircleDashed, in_progress: PlayCircle, in_review: HourglassMedium, changes_requested: ArrowCounterClockwise, done: CheckCircle } as const;

/**
 * The state of one stage of one sub project, in the look of the task status chips: teal while worked on, red for a
 * revision, green when done, gold only when one of its tasks waits for the viewer. A stage without a task says so in
 * words; an optional stage without a task is not used here.
 */
export function CellChip({ state, mine = false, compact = false, optional = false }: { state: CellState; mine?: boolean; compact?: boolean; optional?: boolean }) {
    const t = useT();

    if (state === 'none') {
        return (
            <span className="text-sm text-muted">{t(optional ? 'projects.cell.skipped' : 'projects.cell.none')}</span>
        );
    }

    const Icon = CELL_ICON[state];
    const tone = mine ? 'is-need' : state === 'done' ? 'is-ok' : state === 'changes_requested' ? 'is-bad' : state === 'in_progress' ? 'is-doing' : '';

    return (
        <span className={`chip chip-task ${tone}`}>
            <Icon weight="bold" size={14} aria-hidden />
            <span className={compact ? 'sr-only sm:not-sr-only' : ''}>{t(`projects.cell.${state}`)}</span>
        </span>
    );
}
