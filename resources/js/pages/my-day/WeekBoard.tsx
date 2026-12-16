import { Avatar } from '@/components/ui/Avatar';
import { Notice } from '@/components/ui/Notice';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { PriorityMark, StatusChip } from '@/pages/projects/TaskBits';
import { JoinMeeting, usePlaceName } from '@/pages/schedules/Join';
import { ScheduleDialog } from '@/pages/schedules/ScheduleDialog';
import { type BoardItem, JSON_HEADERS, type Schedule, type Scope, type WeekBoardData } from '@/pages/schedules/types';
import { describeOnDay } from '@/pages/schedules/when';
import type { Person } from '@/types';
import { Link } from '@inertiajs/react';
import { CheckSquareOffset, Clock, Flag, FolderSimple, type Icon, Plus } from '@phosphor-icons/react';
import { type ReactNode, useCallback, useEffect, useId, useState } from 'react';

/** A day shows this many rows before "Tampilkan lagi", so one busy day does not push the rest of the week away. */
const COLLAPSE_AT = 8;

const SCOPE_KEY = 'owlorix.week-board.scope';

/** Makes a row's title cover the whole row (the row is `relative`). */
const STRETCH = "after:absolute after:inset-0 after:content-['']";

/**
 * Icons only tell the four kinds apart while scanning a mixed day; the kind is also written in the line under the
 * title, so nothing depends on the icon alone.
 */
const KIND_ICON: Record<BoardItem['kind'], Icon> = {
    schedule: Clock,
    milestone: Flag,
    sub_project: FolderSimple,
    task: CheckSquareOffset,
};

type Load = { state: 'loading' } | { state: 'failed' } | { state: 'ready'; data: WeekBoardData };

function readScope(): Scope {
    try {
        return window.localStorage.getItem(SCOPE_KEY) === 'all' ? 'all' : 'mine';
    } catch {
        return 'mine';
    }
}

function useWeekBoard(scope: Scope) {
    const [load, setLoad] = useState<Load>({ state: 'loading' });

    const fetchBoard = useCallback(
        async (signal?: AbortSignal) => {
            try {
                const response = await fetch(route('agenda.week', { cakupan: scope }), { headers: JSON_HEADERS, credentials: 'same-origin', signal });
                if (!response.ok) throw new Error(String(response.status));
                setLoad({ state: 'ready', data: (await response.json()) as WeekBoardData });
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setLoad((prev) => (prev.state === 'ready' && prev.data.scope === scope ? prev : { state: 'failed' }));
            }
        },
        [scope],
    );

    useEffect(() => {
        const controller = new AbortController();
        setLoad({ state: 'loading' });
        void fetchBoard(controller.signal);
        return () => controller.abort();
    }, [fetchBoard]);

    return {
        load,
        refresh: () => void fetchBoard(),
        retry: () => {
            setLoad({ state: 'loading' });
            void fetchBoard();
        },
    };
}

/**
 * Agenda on Hari ini (docs/21): what is late, then today and the six days after it, as an agenda. Each day is one
 * ruled block with the day on the left and its items on the right, so the week reads top to bottom. Loaded after the
 * page, so clocking in never waits for it.
 */
export function WeekBoard() {
    const t = useT();
    const locale = useLocale();
    const headingId = useId();
    const [scope, setScope] = useState<Scope>(readScope);
    const { load, refresh, retry } = useWeekBoard(scope);
    const [dialog, setDialog] = useState<Schedule | 'new' | null>(null);

    const choose = (next: Scope) => {
        setScope(next);
        try {
            window.localStorage.setItem(SCOPE_KEY, next);
        } catch {
            // Private mode: the choice lasts for this visit only
        }
    };

    const data = load.state === 'ready' ? load.data : null;
    const studio = data?.studio ?? false;
    const canManage = data?.can_manage ?? false;
    const helpKey = scope === 'mine' ? 'mine' : studio ? 'studio' : 'all';

    return (
        <section className="mt-10" aria-labelledby={headingId}>
            <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                <div className="min-w-0 max-w-[70ch]">
                    <h2 id={headingId} className="h2">
                        {t('schedules.board.heading')}
                    </h2>
                    <p className="m-0 mt-1 text-sm text-muted">
                        {data && `${t('schedules.board.lead', { until: formatShortDate(data.until, locale) })} `}
                        {t(`schedules.board.scope_help.${helpKey}`)}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2.5">
                    <div className="seg" role="group" aria-label={t('schedules.board.scope_label')}>
                        {(['mine', 'all'] as Scope[]).map((key) => (
                            <button key={key} type="button" className="min-h-11" aria-pressed={scope === key} onClick={() => choose(key)}>
                                {key === 'all' && studio ? t('schedules.board.scope.studio') : t(`schedules.board.scope.${key}`)}
                            </button>
                        ))}
                    </div>
                    {canManage && (
                        <button type="button" className="btn btn-secondary" onClick={() => setDialog('new')}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {t('schedules.board.add')}
                        </button>
                    )}
                </div>
            </div>

            {load.state === 'loading' && (
                <p className="m-0 mt-5 text-muted" role="status">
                    {t('schedules.board.loading')}
                </p>
            )}

            {load.state === 'failed' && (
                <div className="mt-5 flex flex-col items-start gap-3">
                    <Notice tone="danger">{t('schedules.board.failed')}</Notice>
                    <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={retry}>
                        {t('common.actions.retry')}
                    </button>
                </div>
            )}

            {data && <BoardBody data={data} onOpenSchedule={setDialog} />}

            {dialog !== null && (
                <ScheduleDialog schedule={dialog === 'new' ? undefined : dialog} canManage={canManage} onClose={() => setDialog(null)} onSaved={refresh} />
            )}
        </section>
    );
}

function BoardBody({ data, onOpenSchedule }: { data: WeekBoardData; onOpenSchedule: (schedule: Schedule) => void }) {
    const t = useT();
    const locale = useLocale();
    const tomorrow = data.days[1]?.date;

    const weekEmpty = data.overdue.total === 0 && data.days.every((day) => day.total === 0);
    const undated = data.undated && data.undated.total > 0 ? data.undated : null;

    if (weekEmpty && !undated) {
        return (
            <div className="card mt-5 flex flex-col gap-1 px-5 py-5">
                <p className="m-0 font-semibold">{t('schedules.board.empty_title')}</p>
                <p className="m-0 max-w-[60ch] text-sm text-muted">
                    {t(data.scope === 'mine' ? 'schedules.board.empty_mine' : 'schedules.board.empty_all', { until: formatShortDate(data.until, locale) })}
                </p>
            </div>
        );
    }

    const dayLabel = (date: string) => (date === data.today ? t('schedules.board.today') : date === tomorrow ? t('schedules.board.tomorrow') : null);

    return (
        <div className="mt-5 border-b border-line">
            {data.overdue.total > 0 && (
                <DayBlock
                    title={t('schedules.board.overdue')}
                    tone="danger"
                    items={data.overdue.items}
                    total={data.overdue.total}
                    moreText={t('schedules.board.overdue_more', { count: data.overdue.total, shown: data.overdue.items.length })}
                    today={data.today}
                    onOpenSchedule={onOpenSchedule}
                />
            )}

            {data.days.map((day) => {
                const isToday = day.date === data.today;
                if (day.total === 0 && !isToday) return null;
                const named = dayLabel(day.date);

                return (
                    <DayBlock
                        key={day.date}
                        title={named ?? formatShortDate(day.date, locale)}
                        subtitle={named ? formatShortDate(day.date, locale) : undefined}
                        tone={isToday ? 'today' : 'plain'}
                        items={day.items}
                        total={day.total}
                        moreText={t('schedules.board.more_than_shown', { count: day.total, shown: day.items.length })}
                        emptyText={t('schedules.board.nothing_today')}
                        today={data.today}
                        onOpenSchedule={onOpenSchedule}
                    />
                );
            })}

            {undated && (
                <DayBlock title={t('schedules.board.undated')} tone="plain" items={undated.items} total={undated.items.length} today={data.today} onOpenSchedule={onOpenSchedule}>
                    {undated.total > undated.items.length && (
                        <Link href={route('projects.mine')} className="link mt-1 inline-flex min-h-11 items-center text-sm">
                            {t('schedules.board.undated_more', { count: undated.total })}
                        </Link>
                    )}
                </DayBlock>
            )}

            {data.capped && (
                <Notice tone="info" className="my-4">
                    {t('schedules.board.capped')}
                </Notice>
            )}
        </div>
    );
}

/**
 * One day of the agenda. Today's heading is teal, the one accent of the board (the day the page is about); late work
 * uses the danger color. Both also say so in words.
 */
function DayBlock({
    title,
    subtitle,
    tone,
    items,
    total,
    moreText,
    emptyText,
    today,
    onOpenSchedule,
    children,
}: {
    title: string;
    subtitle?: string;
    tone: 'danger' | 'today' | 'plain';
    items: BoardItem[];
    total: number;
    moreText?: string;
    emptyText?: string;
    today: string;
    onOpenSchedule: (schedule: Schedule) => void;
    children?: ReactNode;
}) {
    const t = useT();
    const headingId = useId();
    const [expanded, setExpanded] = useState(false);
    const shown = expanded ? items : items.slice(0, COLLAPSE_AT);
    const hidden = items.length - shown.length;
    const color = tone === 'danger' ? 'text-danger' : tone === 'today' ? 'text-teal-text' : 'text-heading';

    return (
        <div className="grid gap-x-6 gap-y-1 border-t border-line py-3 sm:grid-cols-[148px_minmax(0,1fr)] sm:py-4" role="group" aria-labelledby={headingId}>
            <h3 id={headingId} className="m-0 flex items-baseline gap-2 pt-0.5 sm:flex-col sm:gap-0">
                <span className={`text-[15px] font-bold ${color}`}>{title}</span>
                {subtitle && <span className="num text-sm font-normal text-muted">{subtitle}</span>}
                {total > 0 && <span className="num text-sm font-normal text-muted sm:mt-0.5">{total}</span>}
            </h3>

            <div className="min-w-0">
                {items.length === 0 ? (
                    <p className="m-0 py-1.5 text-sm text-muted">{emptyText}</p>
                ) : (
                    <ul className="rows m-0 list-none p-0">
                        {shown.map((item) => (
                            <BoardRow key={item.key} item={item} today={today} onOpenSchedule={onOpenSchedule} />
                        ))}
                    </ul>
                )}

                {items.length > COLLAPSE_AT && (
                    <button type="button" className="btn btn-quiet btn-sm mt-1 min-h-11" aria-expanded={expanded} onClick={() => setExpanded((v) => !v)}>
                        {expanded ? t('schedules.board.show_less') : t('schedules.board.show_more', { count: hidden })}
                    </button>
                )}
                {total > items.length && moreText && <p className="help m-0 mt-1">{moreText}</p>}
                {children}
            </div>
        </div>
    );
}

function daysBetween(from: string, to: string): number {
    const [a, b] = [from, to].map((value) => {
        const [y, m, d] = value.split('-').map(Number);
        return Date.UTC(y, m - 1, d);
    });
    return Math.round((b - a) / 86_400_000);
}

/** Title first (what it is), then kind, time, and place in one muted line, then who is in charge. */
function BoardRow({ item, today, onOpenSchedule }: { item: BoardItem; today: string; onOpenSchedule: (schedule: Schedule) => void }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();
    const KindIcon = KIND_ICON[item.kind];
    const late = item.kind !== 'schedule' && item.date !== null && item.date < today ? daysBetween(item.date, today) : 0;

    const meta: string[] = [t(`schedules.item.kind.${item.kind}`)];
    if (item.kind === 'schedule') {
        if (item.type) meta.push(item.type.name);
        meta.push(describeOnDay(item, locale, t));
        if (item.meeting) meta.push(placeName(item.meeting));
    }
    if (item.kind === 'milestone') meta.push(t(`projects.milestones.kind.${item.milestone_kind}`));
    if (item.project) meta.push(item.project.name);
    else if (item.kind === 'schedule') meta.push(t('schedules.item.no_project'));
    if (item.kind === 'task' && item.sub_project) meta.push(item.sub_project.name);

    return (
        // The title stretches over the whole row, so the row is the tap target on a phone (44px and more)
        <li className="relative flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:gap-4">
            <div className="flex min-w-0 flex-1 gap-3">
                <KindIcon weight="bold" size={18} aria-hidden className="mt-0.5 flex-none text-muted" />
                <div className="min-w-0 flex-1">
                    <p className="m-0 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        {item.kind === 'schedule' ? (
                            <button
                                type="button"
                                className={`cursor-pointer text-left font-semibold break-words text-ink hover:underline ${STRETCH}`}
                                onClick={() => onOpenSchedule(item)}
                                aria-label={t('schedules.item.open_schedule', { name: item.title })}
                            >
                                {item.title}
                            </button>
                        ) : item.href ? (
                            <Link href={item.href} className={`font-semibold break-words text-ink hover:underline ${STRETCH}`}>
                                {item.title}
                            </Link>
                        ) : (
                            <span className="font-semibold break-words">{item.title}</span>
                        )}
                        {item.kind === 'task' && <PriorityMark priority={item.priority} />}
                        {late > 0 && <span className="num text-sm font-semibold text-danger">{t('schedules.item.late_days', { count: late })}</span>}
                    </p>
                    <p className="num m-0 text-sm break-words text-muted">{meta.join(' · ')}</p>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-3 pl-[30px] sm:flex-none sm:justify-end sm:pl-0">
                <PeopleLine item={item} />
                {item.kind === 'task' && item.status !== 'todo' && <StatusChip status={item.status} />}
                {item.kind === 'schedule' && (
                    // Above the title that stretches over the row
                    <span className="relative z-10 empty:hidden">
                        <JoinMeeting schedule={item} />
                    </span>
                )}
            </div>
        </li>
    );
}

/** PIC of a row: the people on a task, the lead of a sub project, the PIC of a jadwal. Milestones have none. */
function PeopleLine({ item }: { item: BoardItem }) {
    const t = useT();

    if (item.kind === 'milestone') return null;
    if (item.kind === 'schedule' && item.everyone) return <span className="text-sm text-muted">{t('schedules.item.everyone')}</span>;
    if (item.people.length === 0) return <span className="text-sm text-muted">{t('schedules.item.no_pic')}</span>;

    const names = item.people.map((p) => p.name).join(', ');
    const labelKey = item.kind === 'task' ? 'workers_label' : item.kind === 'sub_project' ? 'lead_label' : 'pic_label';

    return <PeopleStack people={item.people} label={t(`schedules.item.${labelKey}`, { names })} />;
}

/** Up to three faces and the first name; the full list is read out and shown on hover. */
function PeopleStack({ people, label }: { people: Person[]; label: string }) {
    const shown = people.slice(0, 3);
    const more = people.length - 1;

    return (
        <span className="inline-flex min-w-0 items-center gap-2" title={label}>
            <span className="sr-only">{label}</span>
            <span className="inline-flex items-center" aria-hidden>
                {shown.map((person, i) => (
                    <Avatar key={person.id} initials={person.initials} photoUrl={person.photo_url} className={`h-7 w-7 text-[11px] ring-2 ring-surface ${i > 0 ? '-ml-2' : ''}`} />
                ))}
            </span>
            <span className="max-w-[14rem] truncate text-sm" aria-hidden>
                {people[0].name}
                {more > 0 && <span className="num text-muted"> +{more}</span>}
            </span>
        </span>
    );
}
