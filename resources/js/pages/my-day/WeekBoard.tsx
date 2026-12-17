import { Avatar } from '@/components/ui/Avatar';
import { Card, CardBand } from '@/components/ui/Card';
import { Notice } from '@/components/ui/Notice';
import { formatShortDate } from '@/lib/format';
import { type Translate, useLocale, useT } from '@/lib/i18n';
import { PriorityMark, StatusChip } from '@/pages/projects/TaskBits';
import { JoinMeeting, usePlaceName } from '@/pages/schedules/Join';
import { ScheduleDialog } from '@/pages/schedules/ScheduleDialog';
import { type BoardItem, JSON_HEADERS, type Schedule, type Scope, type WeekBoardData } from '@/pages/schedules/types';
import { timeColumn } from '@/pages/schedules/when';
import type { Locale, Person } from '@/types';
import { Link } from '@inertiajs/react';
import { Plus } from '@phosphor-icons/react';
import { type ReactNode, createContext, useCallback, useContext, useEffect, useId, useState } from 'react';

/** A day shows this many rows before "Tampilkan lagi", so one busy day does not push the rest of the week away. */
const COLLAPSE_AT = 8;

const SCOPE_KEY = 'owlorix.week-board.scope';

/** Makes a row's title cover the whole row (the row is `relative`). */
const STRETCH = "after:absolute after:inset-0 after:content-['']";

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
 * Agenda on Hari ini (docs/21, docs/desainUI_v3): what is late, then today and the six days after it, as one card.
 * Each day is a grey band; each row keeps one fact per column (when, what, where, who, state). What the two views
 * cover is explained in Panduan, not on the card. Loaded after the page, so clocking in never waits for it.
 */
/** How Masuk looks in a row: primary only while the clock card above has no primary button of its own (DESIGN.md). */
const JoinLook = createContext<'primary' | 'secondary'>('primary');

export function WeekBoard({ joinLook = 'primary' }: { joinLook?: 'primary' | 'secondary' }) {
    const t = useT();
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

    return (
        <JoinLook.Provider value={joinLook}>
            <Card
                title={t('schedules.board.heading')}
                titleId={headingId}
                aside={
                    <>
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
                    </>
                }
            >
                {load.state === 'loading' && (
                    <p className="card-body m-0 text-muted" role="status">
                        {t('schedules.board.loading')}
                    </p>
                )}

                {load.state === 'failed' && (
                    <div className="card-body flex flex-col items-start gap-3">
                        <Notice tone="danger">{t('schedules.board.failed')}</Notice>
                        <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={retry}>
                            {t('common.actions.retry')}
                        </button>
                    </div>
                )}

                {data && <BoardBody data={data} onOpenSchedule={setDialog} />}

                {dialog !== null && (
                    <ScheduleDialog
                        schedule={dialog === 'new' ? undefined : dialog}
                        canManage={canManage}
                        onClose={() => setDialog(null)}
                        onSaved={refresh}
                    />
                )}
            </Card>
        </JoinLook.Provider>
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
            <div className="card-body flex flex-col gap-1">
                <p className="m-0 font-semibold">{t('schedules.board.empty_title')}</p>
                <p className="m-0 max-w-[60ch] text-sm text-muted">
                    {t(data.scope === 'mine' ? 'schedules.board.empty_mine' : 'schedules.board.empty_all', {
                        until: formatShortDate(data.until, locale),
                    })}
                </p>
            </div>
        );
    }

    const dayLabel = (date: string) => (date === data.today ? t('schedules.board.today') : date === tomorrow ? t('schedules.board.tomorrow') : null);

    return (
        <>
            {data.overdue.total > 0 && (
                <DayBlock
                    title={t('schedules.board.overdue')}
                    tone="danger"
                    items={data.overdue.items}
                    total={data.overdue.total}
                    moreText={t('schedules.board.overdue_more', {
                        count: data.overdue.total,
                        shown: data.overdue.items.length,
                    })}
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
                        moreText={t('schedules.board.more_than_shown', {
                            count: day.total,
                            shown: day.items.length,
                        })}
                        emptyText={t('schedules.board.nothing_today')}
                        today={data.today}
                        onOpenSchedule={onOpenSchedule}
                    />
                );
            })}

            {undated && (
                <DayBlock
                    title={t('schedules.board.undated')}
                    tone="plain"
                    items={undated.items}
                    total={undated.items.length}
                    today={data.today}
                    onOpenSchedule={onOpenSchedule}
                >
                    {undated.total > undated.items.length && (
                        <Link href={route('projects.mine')} className="link inline-flex min-h-11 items-center text-sm">
                            {t('schedules.board.undated_more', {
                                count: undated.total,
                            })}
                        </Link>
                    )}
                </DayBlock>
            )}

            {data.capped && (
                <div className="card-body border-t border-line">
                    <Notice tone="info">{t('schedules.board.capped')}</Notice>
                </div>
            )}
        </>
    );
}

/**
 * One day of the agenda: a grey band, then its rows. Today's name is teal, the day the page is about; late work uses the
 * danger color. Both also say so in words.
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
    const color = tone === 'danger' ? 'text-danger' : tone === 'today' ? 'text-teal-text' : '';
    const footer = items.length > COLLAPSE_AT || (total > items.length && moreText) || children;

    return (
        <div role="group" aria-labelledby={headingId}>
            <CardBand id={headingId} title={<span className={color}>{title}</span>} detail={subtitle} count={total > 0 ? total : undefined} />

            {items.length === 0 ? (
                <p className="card-row m-0 text-sm text-muted">{emptyText}</p>
            ) : (
                <ul className="card-rows">
                    {shown.map((item) => (
                        <BoardRow key={item.key} item={item} today={today} onOpenSchedule={onOpenSchedule} />
                    ))}
                </ul>
            )}

            {footer && (
                <div className="border-t border-line px-4 pb-2 sm:px-5">
                    {items.length > COLLAPSE_AT && (
                        <button
                            type="button"
                            className="btn btn-quiet btn-sm -ml-1.5 min-h-11"
                            aria-expanded={expanded}
                            onClick={() => setExpanded((v) => !v)}
                        >
                            {expanded
                                ? t('schedules.board.show_less')
                                : t('schedules.board.show_more', {
                                      count: hidden,
                                  })}
                        </button>
                    )}
                    {total > items.length && moreText && <p className="help m-0 pt-2">{moreText}</p>}
                    {children}
                </div>
            )}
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

/**
 * The first column: the time of a jadwal ("16.00", then "s.d. 17.40" under it), or what kind of date the row is
 * ("Tenggat" for tasks and sub projects, "Milestone").
 */
function whenOf(item: BoardItem, locale: Locale, t: Translate): { main: string; sub?: string } {
    if (item.kind === 'schedule') return timeColumn(item, locale, t);
    if (item.kind === 'milestone')
        return {
            main: t('schedules.item.kind.milestone'),
            sub: t(`projects.milestones.kind.${item.milestone_kind}`),
        };
    if (item.date === null) return { main: t(`schedules.item.kind.${item.kind}`) };
    return {
        main: t('schedules.item.due'),
        sub: t(`schedules.item.kind.${item.kind}`),
    };
}

/**
 * One row, one fact per column: when, then the title with its project under it, where (the meeting place, or the sub
 * project of a task), who, and the task state or Masuk. On a phone the place and the state move under the title and
 * the faces drop out; the people stay in the jadwal and task the row opens.
 */
function BoardRow({ item, today, onOpenSchedule }: { item: BoardItem; today: string; onOpenSchedule: (schedule: Schedule) => void }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();
    const late = item.kind !== 'schedule' && item.date !== null && item.date < today ? daysBetween(item.date, today) : 0;
    const when = whenOf(item, locale, t);
    const joinLook = useContext(JoinLook);

    const where =
        item.kind === 'schedule'
            ? item.meeting
                ? placeName(item.meeting)
                : (item.type?.name ?? null)
            : item.kind === 'task'
              ? (item.sub_project?.name ?? null)
              : null;
    const project = item.project?.name ?? (item.kind === 'schedule' ? t('schedules.item.no_project') : null);
    const state =
        item.kind === 'task' && item.status !== 'todo' ? (
            <StatusChip status={item.status} />
        ) : item.kind === 'schedule' ? (
            // Above the title that stretches over the row
            <span className="relative z-10 empty:hidden">
                <JoinMeeting schedule={item} look={joinLook} />
            </span>
        ) : null;

    return (
        // The title stretches over the whole row, so the row is the tap target on a phone (44px and more)
        <li className="card-row relative grid grid-cols-[64px_minmax(0,1fr)] items-center gap-x-3 gap-y-1.5 sm:grid-cols-[84px_minmax(0,1fr)_auto_auto] sm:gap-x-4 2xl:grid-cols-[84px_minmax(0,1fr)_minmax(0,9rem)_auto_auto]">
            <p className="num m-0 self-start leading-tight sm:self-center">
                {item.kind === 'schedule' && <span className="sr-only">{t('schedules.item.kind.schedule')}, </span>}
                <span className="block font-semibold">{when.main}</span>
                {when.sub && <span className="mt-0.5 block text-[13px] text-muted">{when.sub}</span>}
            </p>

            <div className="min-w-0">
                <p className="m-0 flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                    {item.kind === 'schedule' ? (
                        <button
                            type="button"
                            className={`cursor-pointer text-left font-semibold break-words text-ink hover:underline ${STRETCH}`}
                            onClick={() => onOpenSchedule(item)}
                            aria-label={t('schedules.item.open_schedule', {
                                name: item.title,
                            })}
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
                {project && <p className="m-0 text-sm break-words text-muted">{project}</p>}
                {where && <p className="m-0 text-sm break-words text-muted 2xl:hidden">{where}</p>}
                {state && <div className="mt-1.5 sm:hidden">{state}</div>}
            </div>

            <p className="m-0 hidden min-w-0 text-sm break-words text-muted 2xl:block">{where}</p>
            <div className="hidden sm:block">
                <PeopleLine item={item} />
            </div>
            <div className="hidden justify-self-end sm:block">{state}</div>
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

/** Up to three faces; the full list is read out and shown on hover. */
function PeopleStack({ people, label }: { people: Person[]; label: string }) {
    const shown = people.slice(0, 3);
    const more = people.length - shown.length;

    return (
        <span className="inline-flex items-center gap-1.5" title={label}>
            <span className="sr-only">{label}</span>
            <span className="inline-flex items-center" aria-hidden>
                {shown.map((person, i) => (
                    <Avatar
                        key={person.id}
                        initials={person.initials}
                        photoUrl={person.photo_url}
                        className={`h-7 w-7 text-[11px] ring-2 ring-surface ${i > 0 ? '-ml-2' : ''}`}
                    />
                ))}
            </span>
            {more > 0 && (
                <span className="num text-sm text-muted" aria-hidden>
                    +{more}
                </span>
            )}
        </span>
    );
}
