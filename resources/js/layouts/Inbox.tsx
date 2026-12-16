import { Avatar } from '@/components/ui/Avatar';
import { Notice } from '@/components/ui/Notice';
import { formatMinutes, formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { PriorityMark } from '@/pages/projects/TaskBits';
import { studioToday, type TaskRow } from '@/pages/projects/taskTypes';
import type { Locale, Person, SharedProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell, Timer, WarningCircle, X } from '@phosphor-icons/react';
import { type KeyboardEvent, type ReactNode, useCallback, useEffect, useId, useRef, useState } from 'react';
import { CountBadge } from './CountBadge';

type Variant = 'sidebar' | 'rail' | 'top';
type Tab = 'notifications' | 'mine' | 'team';
type Reason = 'overdue' | 'decision' | 'urgent' | 'due_soon' | 'unassigned' | 'quiet';

interface Named {
    id: number;
    name: string;
}

interface NotificationData {
    task?: { id: number; title: string } | null;
    project?: Named | null;
    sub_project?: Named | null;
    by?: Named | null;
    applied_by?: Named | null;
    note?: string | null;
    announcement?: { id: number; title: string };
    leave?: { id: number; type: string; start_date: string; end_date: string };
    /** What someone needs help with, in their own words */
    body?: string;
    count?: number;
    field?: string;
    work_date?: string;
}

interface InboxNotification {
    id: string;
    kind: string;
    data: NotificationData;
    read: boolean;
    at: string | null;
}

interface MyWork {
    week: { start: string; end: string };
    open: number;
    overdue: number;
    due_week: number;
    due_week_done: number;
    done_week: number;
    logged_minutes: number;
    next: TaskRow[];
    to_do: number;
    decisions: number;
}

interface PersonProgress {
    person: Person;
    open: number;
    overdue: number;
    done_week: number;
    working: boolean;
}

interface TeamFocus {
    studio: boolean;
    empty_reason: string | null;
    priorities: (TaskRow & { reason: Reason })[];
    reason_counts: Record<Reason, number>;
    flagged: number;
    people: PersonProgress[];
    people_total: number;
    totals: { open: number; overdue: number; done_week: number };
}

interface Payload {
    unread: number;
    notifications: InboxNotification[];
    mine: MyWork | null;
    team: TeamFocus | null;
}

type Load = { state: 'loading' } | { state: 'failed' } | { state: 'ready'; data: Payload };

const POLL_MS = 120_000;
const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

/**
 * The number on the bell: from the page on every visit, and asked again every two minutes while the tab is in front,
 * so a lead's review shows up without a reload. Called once in AppShell; the sidebar and phone bells share it.
 */
export function useInboxUnread(): [number, (count: number) => void] {
    const props = usePage<SharedProps>().props;
    const [unread, setUnread] = useState(props.inbox_unread ?? 0);

    // Every response from the server wins over a poll, even when its number is the same as the last page's
    useEffect(() => setUnread(props.inbox_unread ?? 0), [props]);

    useEffect(() => {
        const ask = async () => {
            if (document.visibilityState !== 'visible') return;
            try {
                const response = await fetch(route('inbox.count'), { headers: JSON_HEADERS, credentials: 'same-origin' });
                if (response.ok) setUnread(((await response.json()) as { unread: number }).unread);
            } catch {
                // Offline for a moment: the next visit or poll brings the number back
            }
        };
        const id = window.setInterval(ask, POLL_MS);
        document.addEventListener('visibilitychange', ask);
        return () => {
            window.clearInterval(id);
            document.removeEventListener('visibilitychange', ask);
        };
    }, []);

    return [unread, setUnread];
}

/**
 * The bell (docs/19): notifications, the person's next tasks and week, and for Team Lead and up what the team should
 * do first. On a wide screen a panel next to the menu, closed with Escape or a click outside; on a phone a sheet.
 * The content loads when it opens, so pages do not pay for it.
 */
export function InboxButton({ variant, unread, onUnread }: { variant: Variant; unread: number; onUnread: (count: number) => void }) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const panelId = useId();
    const wrapper = useRef<HTMLDivElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const sheet = useRef<HTMLDialogElement>(null);

    useEffect(() => router.on('navigate', () => setOpen(false)), []);

    useEffect(() => {
        if (!open) return;

        if (variant === 'top') {
            sheet.current?.showModal();
            return;
        }

        const onKey = (e: globalThis.KeyboardEvent) => {
            if (e.key === 'Escape') {
                setOpen(false);
                trigger.current?.focus();
            }
        };
        const onClick = (e: MouseEvent) => {
            if (!wrapper.current?.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener('keydown', onKey);
        document.addEventListener('mousedown', onClick);
        wrapper.current?.querySelector<HTMLElement>(`#${CSS.escape(panelId)} button`)?.focus();
        return () => {
            document.removeEventListener('keydown', onKey);
            document.removeEventListener('mousedown', onClick);
        };
    }, [open, panelId, variant]);

    const close = () => {
        setOpen(false);
        trigger.current?.focus();
    };
    const label = unread > 0 ? t('inbox.button_unread', { count: unread }) : t('inbox.button');

    return (
        <div ref={wrapper} className={variant === 'top' ? '' : 'relative'}>
            <button
                ref={trigger}
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                aria-controls={variant === 'top' ? undefined : panelId}
                aria-haspopup={variant === 'top' ? 'dialog' : undefined}
                aria-label={label}
                title={t('inbox.button')}
                className={`relative inline-flex flex-none cursor-pointer items-center justify-center rounded-sm text-muted hover:bg-paper hover:text-ink ${variant === 'top' ? 'size-11' : 'size-10'} ${open ? 'bg-paper text-ink' : ''}`}
            >
                <Bell weight={open ? 'fill' : 'bold'} size={20} aria-hidden />
                <CountBadge count={unread} label="" className="absolute -top-1 -right-1" />
            </button>

            {open && variant !== 'top' && (
                <div
                    id={panelId}
                    role="region"
                    aria-label={t('inbox.title')}
                    className={`floating fixed top-3 z-40 flex max-h-[calc(100dvh-24px)] w-[420px] max-w-[calc(100vw-24px)] flex-col rounded-md border border-line bg-surface ${variant === 'rail' ? 'left-[88px]' : 'left-[260px]'}`}
                >
                    <InboxPanel onUnread={onUnread} onClose={close} />
                </div>
            )}

            {open && variant === 'top' && (
                <dialog
                    ref={sheet}
                    aria-label={t('inbox.title')}
                    onClose={() => {
                        setOpen(false);
                        trigger.current?.focus();
                    }}
                    className="m-0 mt-auto h-auto max-h-[88dvh] w-full max-w-none overflow-hidden rounded-t-2xl border-0 bg-surface p-0 text-ink backdrop:bg-[rgb(16_18_31/0.55)]"
                >
                    <div className="flex max-h-[88dvh] flex-col pb-[env(safe-area-inset-bottom)]">
                        <InboxPanel onUnread={onUnread} onClose={() => sheet.current?.close()} />
                    </div>
                </dialog>
            )}
        </div>
    );
}

function usePanelData(onUnread: (count: number) => void) {
    const [load, setLoad] = useState<Load>({ state: 'loading' });

    const fetchData = useCallback(
        async (signal?: AbortSignal) => {
            try {
                const response = await fetch(route('inbox.show'), { headers: JSON_HEADERS, credentials: 'same-origin', signal });
                if (!response.ok) throw new Error(String(response.status));
                const data = (await response.json()) as Payload;
                setLoad({ state: 'ready', data });
                onUnread(data.unread);
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setLoad((prev) => (prev.state === 'ready' ? prev : { state: 'failed' }));
            }
        },
        [onUnread],
    );

    useEffect(() => {
        const controller = new AbortController();
        void fetchData(controller.signal);
        return () => controller.abort();
    }, [fetchData]);

    const retry = () => {
        setLoad({ state: 'loading' });
        void fetchData();
    };

    return { load, refresh: () => void fetchData(), retry };
}

function InboxPanel({ onUnread, onClose }: { onUnread: (count: number) => void; onClose: () => void }) {
    const t = useT();
    const headingId = useId();
    const { load, refresh, retry } = usePanelData(onUnread);
    const [tab, setTab] = useState<Tab | null>(null);

    // Unread news first; otherwise the person's own tasks
    useEffect(() => {
        if (load.state === 'ready' && tab === null) setTab(load.data.unread > 0 || !load.data.mine ? 'notifications' : 'mine');
    }, [load, tab]);

    const tabs: Tab[] = load.state === 'ready' ? (['notifications', load.data.mine && 'mine', load.data.team && 'team'].filter(Boolean) as Tab[]) : [];

    return (
        <>
            <div className="flex flex-none items-center justify-between gap-3 px-4 pt-3.5">
                <h2 id={headingId} className="m-0 font-display text-[19px] font-bold text-heading">
                    {t('inbox.title')}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('inbox.close')}>
                    <X weight="bold" size={16} aria-hidden />
                </button>
            </div>

            {load.state === 'loading' && (
                <p className="m-0 px-4 py-6 text-muted" role="status">
                    {t('inbox.loading')}
                </p>
            )}

            {load.state === 'failed' && (
                <div className="flex flex-col items-start gap-3 px-4 py-5">
                    <Notice tone="danger">{t('inbox.failed')}</Notice>
                    <button type="button" className="btn btn-secondary btn-sm" onClick={retry}>
                        {t('inbox.retry')}
                    </button>
                </div>
            )}

            {load.state === 'ready' && tab !== null && (
                <>
                    <PanelTabs tabs={tabs} tab={tab} onChoose={setTab} unread={load.data.unread} />
                    <div role="tabpanel" id={`inbox-panel-${tab}`} aria-labelledby={`inbox-tab-${tab}`} className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pt-1 pb-4">
                        {tab === 'notifications' && <NotificationList items={load.data.notifications} unread={load.data.unread} onChanged={refresh} />}
                        {tab === 'mine' && load.data.mine && <MineTab mine={load.data.mine} />}
                        {tab === 'team' && load.data.team && <TeamTab team={load.data.team} />}
                    </div>
                </>
            )}
        </>
    );
}

/** WAI-ARIA tabs, like the project page: arrow keys, Home, and End move between tabs. */
function PanelTabs({ tabs, tab, onChoose, unread }: { tabs: Tab[]; tab: Tab; onChoose: (tab: Tab) => void; unread: number }) {
    const t = useT();
    const refs = useRef<Partial<Record<Tab, HTMLButtonElement | null>>>({});

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        const index = tabs.indexOf(tab);
        const next =
            event.key === 'ArrowRight' ? tabs[(index + 1) % tabs.length] : event.key === 'ArrowLeft' ? tabs[(index - 1 + tabs.length) % tabs.length] : event.key === 'Home' ? tabs[0] : event.key === 'End' ? tabs[tabs.length - 1] : null;
        if (!next) return;
        event.preventDefault();
        onChoose(next);
        refs.current[next]?.focus();
    };

    return (
        <div role="tablist" aria-label={t('inbox.tabs.label')} className="tabbar mx-4 mt-1 flex-none" onKeyDown={onKeyDown}>
            {tabs.map((key) => (
                <button
                    key={key}
                    ref={(node) => {
                        refs.current[key] = node;
                    }}
                    type="button"
                    role="tab"
                    id={`inbox-tab-${key}`}
                    aria-selected={tab === key}
                    aria-controls={tab === key ? `inbox-panel-${key}` : undefined}
                    tabIndex={tab === key ? 0 : -1}
                    onClick={() => onChoose(key)}
                >
                    {t(`inbox.tabs.${key}`)}
                    {key === 'notifications' && unread > 0 && <span className="num font-medium text-muted">{unread}</span>}
                </button>
            ))}
        </div>
    );
}

function relativeTime(iso: string | null, locale: Locale): string {
    if (!iso) return '';
    const minutes = Math.round((new Date(iso).getTime() - Date.now()) / 60_000);
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    if (Math.abs(minutes) < 60) return format.format(Math.min(0, minutes), 'minute');
    const hours = Math.round(minutes / 60);
    if (Math.abs(hours) < 24) return format.format(hours, 'hour');
    const days = Math.round(hours / 24);
    if (Math.abs(days) < 7) return format.format(days, 'day');
    return formatShortDate(iso.slice(0, 10), locale);
}

/** The sentence for one notification, put together in the person's language from its kind and data. */
function notificationText(n: InboxNotification, t: ReturnType<typeof useT>, locale: Locale): string {
    const d = n.data;
    const key = `inbox.notifications.kinds.${n.kind}`;
    const text = t(key, {
        by: d.by?.name ?? d.applied_by?.name ?? t('inbox.notifications.someone'),
        task: d.task?.title ?? '',
        count: d.count ?? 0,
        body: d.body ?? '',
        title: d.announcement?.title ?? '',
        leave: d.leave?.type ?? '',
        place: d.sub_project?.name ?? d.project?.name ?? '',
        field: d.field ? t(`inbox.notifications.fields.${d.field}`) : '',
        date: d.work_date ? formatShortDate(d.work_date, locale) : '',
    });
    return text === key ? t('inbox.notifications.kinds.other') : text;
}

/** The line under the sentence: the project of a task, or the dates of a leave request. */
function notificationDetail({ project, sub_project, leave }: NotificationData, t: ReturnType<typeof useT>, locale: Locale): string {
    if (leave) {
        const from = formatShortDate(leave.start_date, locale);
        return leave.start_date === leave.end_date ? from : t('leave.range', { from, until: formatShortDate(leave.end_date, locale) });
    }
    return [project?.name, sub_project?.name].filter(Boolean).join(' · ');
}

function NotificationList({ items, unread, onChanged }: { items: InboxNotification[]; unread: number; onChanged: () => void }) {
    const t = useT();
    const locale = useLocale();
    const [busy, setBusy] = useState(false);

    if (items.length === 0) {
        return <p className="m-0 py-6 text-muted">{t('inbox.notifications.empty')}</p>;
    }

    const readAll = () => {
        setBusy(true);
        router.post(route('inbox.read-all'), {}, { preserveScroll: true, preserveState: true, only: ['inbox_unread'], onSuccess: onChanged, onFinish: () => setBusy(false) });
    };

    return (
        <>
            {unread > 0 && (
                <div className="flex justify-end pt-2">
                    <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={readAll} disabled={busy}>
                        {t('inbox.notifications.read_all')}
                    </button>
                </div>
            )}
            <ul className="rows m-0 list-none p-0">
                {items.map((n) => {
                    const detail = notificationDetail(n.data, t, locale);
                    return (
                        <li key={n.id}>
                            <button
                                type="button"
                                onClick={() => router.post(route('inbox.open', n.id))}
                                className="flex w-full cursor-pointer items-start gap-2.5 rounded-sm px-1.5 py-3 text-left hover:bg-paper"
                            >
                                <span aria-hidden className={`mt-[7px] size-2 flex-none rounded-full ${n.read ? 'bg-transparent' : 'bg-teal'}`} />
                                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className={`line-clamp-2 break-words ${n.read ? '' : 'font-semibold'}`}>
                                        {!n.read && <span className="sr-only">{t('inbox.notifications.unread')}: </span>}
                                        {notificationText(n, t, locale)}
                                    </span>
                                    {detail && <span className="truncate text-sm text-muted">{detail}</span>}
                                    {n.data.note && <span className="line-clamp-2 text-sm break-words text-muted">{t('inbox.notifications.note', { note: n.data.note })}</span>}
                                    <span className="num text-[13px] text-muted">{relativeTime(n.at, locale)}</span>
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
            {items.length >= 30 && <p className="m-0 pt-2 text-[13px] text-muted">{t('inbox.notifications.more', { count: items.length })}</p>}
        </>
    );
}

function SubHeading({ children, count }: { children: ReactNode; count?: number }) {
    return (
        <h3 className="m-0 mt-5 flex items-center gap-2 text-[15px] font-bold text-heading">
            {children}
            {count !== undefined && count > 0 && <span className="num font-medium text-muted">{count}</span>}
        </h3>
    );
}

function Stat({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-[13px] text-muted">{label}</dt>
            <dd className="num m-0 text-[17px] font-semibold">{children}</dd>
        </div>
    );
}

function MineTab({ mine }: { mine: MyWork }) {
    const t = useT();
    const locale = useLocale();
    const share = mine.due_week > 0 ? Math.round((mine.due_week_done / mine.due_week) * 100) : 0;

    return (
        <>
            <p className="m-0 pt-3 text-[13px] text-muted">{t('inbox.mine.week', { start: formatShortDate(mine.week.start, locale), end: formatShortDate(mine.week.end, locale) })}</p>

            <div className="mt-3 flex flex-col gap-2">
                <div className="flex items-baseline justify-between gap-3">
                    <span className="font-semibold">{t('inbox.mine.due_week')}</span>
                    {mine.due_week > 0 && <span className="num text-sm">{t('inbox.mine.due_week_value', { done: mine.due_week_done, total: mine.due_week })}</span>}
                </div>
                {mine.due_week > 0 ? (
                    <div className="meter" role="img" aria-label={t('inbox.mine.due_week_value', { done: mine.due_week_done, total: mine.due_week })}>
                        <span style={{ width: `${share}%` }} />
                    </div>
                ) : (
                    <p className="m-0 text-sm text-muted">{t('inbox.mine.due_week_none')}</p>
                )}
            </div>

            <dl className="m-0 mt-4 grid grid-cols-3 gap-3">
                <Stat label={t('inbox.mine.done_week')}>{mine.done_week}</Stat>
                <Stat label={t('inbox.mine.logged')}>{formatMinutes(mine.logged_minutes, locale)}</Stat>
                <Stat label={t('inbox.mine.open')}>{mine.open}</Stat>
            </dl>
            {mine.overdue > 0 && <p className="m-0 mt-2 text-sm font-semibold text-danger">{t('inbox.mine.overdue', { count: mine.overdue })}</p>}

            {mine.decisions > 0 && (
                <Link href={route('projects.mine')} className="mt-4 flex items-center gap-2.5 rounded-sm bg-gold-tint px-3 py-2.5 font-semibold">
                    <WarningCircle weight="bold" size={18} aria-hidden className="flex-none" />
                    {t('inbox.mine.decisions', { count: mine.decisions })}
                </Link>
            )}

            <SubHeading count={mine.to_do}>{t('inbox.mine.next_heading')}</SubHeading>
            {mine.next.length === 0 ? (
                <p className="m-0 mt-2 text-muted">{t('inbox.mine.next_empty')}</p>
            ) : (
                <ul className="rows m-0 mt-1 list-none p-0">
                    {mine.next.map((task) => (
                        <TaskItem key={task.id} task={task}>
                            {task.my_part === 'changes_requested' && <span className="chip chip-pending">{t('inbox.mine.revision')}</span>}
                        </TaskItem>
                    ))}
                </ul>
            )}
            <Link href={route('projects.mine')} className="btn btn-secondary btn-sm mt-3">
                {t('inbox.mine.all', { count: mine.open })}
            </Link>
        </>
    );
}

/** One task in the panel: title, where it lives, and what decides when it is due. Opens the task. */
function TaskItem({ task, children, people }: { task: TaskRow; children?: ReactNode; people?: ReactNode }) {
    const t = useT();
    const locale = useLocale();
    const timezone = usePage<SharedProps>().props.app.timezone;
    const place = [task.project?.name, task.sub_project?.name].filter(Boolean).join(' · ');
    const late = task.due_date !== null && task.due_date < studioToday(timezone);

    return (
        <li>
            <Link href={route('tasks.show', task.id)} className="flex flex-col gap-1 rounded-sm px-1.5 py-2.5 hover:bg-paper">
                {children && <span className="flex flex-wrap items-center gap-2">{children}</span>}
                <span className="line-clamp-2 font-semibold break-words">{task.title}</span>
                {place && <span className="truncate text-sm text-muted">{place}</span>}
                <span className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    {people}
                    <PriorityMark priority={task.priority} />
                    {task.due_date && (
                        <span className={`num ${late ? 'font-semibold text-danger' : 'text-muted'}`}>
                            {t(late ? 'inbox.mine.late' : 'inbox.mine.due', { date: formatShortDate(task.due_date, locale) })}
                        </span>
                    )}
                </span>
            </Link>
        </li>
    );
}

const REASON_CHIP: Record<Reason, string> = {
    overdue: 'chip chip-bad',
    decision: 'chip chip-pending',
    urgent: 'chip',
    due_soon: 'chip',
    unassigned: 'chip',
    quiet: 'chip',
};

function TeamTab({ team }: { team: TeamFocus }) {
    const t = useT();

    if (team.empty_reason) {
        return <p className="m-0 py-6 text-muted">{t('inbox.team.empty_scope')}</p>;
    }

    const more = team.flagged - team.priorities.length;

    return (
        <>
            <SubHeading count={team.flagged}>{t('inbox.team.focus_heading')}</SubHeading>
            <p className="m-0 mt-1 text-[13px] text-muted">{t('inbox.team.focus_help')}</p>
            {team.priorities.length === 0 ? (
                <p className="m-0 mt-3 text-muted">{t('inbox.team.focus_empty')}</p>
            ) : (
                <ul className="rows m-0 mt-1 list-none p-0">
                    {team.priorities.map((task) => (
                        <TaskItem
                            key={task.id}
                            task={task}
                            people={
                                <span className="min-w-0 truncate text-muted">
                                    {task.assignees.length > 0 ? task.assignees.map((a) => a.name).join(', ') : t('inbox.team.nobody')}
                                </span>
                            }
                        >
                            <span className={REASON_CHIP[task.reason]}>{t(`inbox.team.reasons.${task.reason}`)}</span>
                        </TaskItem>
                    ))}
                </ul>
            )}
            {more > 0 && (
                <Link href={route('monitoring.work')} className="btn btn-secondary btn-sm mt-3">
                    {t('inbox.team.focus_more', { count: more })}
                </Link>
            )}

            <SubHeading>{t(team.studio ? 'inbox.team.people_heading_studio' : 'inbox.team.people_heading')}</SubHeading>
            {team.people.length === 0 ? (
                <p className="m-0 mt-2 text-muted">{t('inbox.team.people_empty')}</p>
            ) : (
                <>
                    <p className="m-0 mt-1 text-sm text-muted">{t('inbox.team.totals', { done: team.totals.done_week, open: team.totals.open, overdue: team.totals.overdue })}</p>
                    <table className="mt-2 w-full border-collapse text-sm">
                        <thead>
                            <tr className="text-left text-[13px] text-muted">
                                <th scope="col" className="py-1.5 font-semibold">
                                    {t('inbox.team.person')}
                                </th>
                                <th scope="col" className="w-16 py-1.5 text-right font-semibold">
                                    {t('inbox.team.open')}
                                </th>
                                <th scope="col" className="w-16 py-1.5 text-right font-semibold">
                                    {t('inbox.team.overdue')}
                                </th>
                                <th scope="col" className="w-16 py-1.5 text-right font-semibold">
                                    {t('inbox.team.done')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {team.people.map((row) => (
                                <tr key={row.person.id} className="border-t border-line">
                                    <th scope="row" className="py-2 text-left font-normal">
                                        <span className="flex min-w-0 items-center gap-2">
                                            <Avatar initials={row.person.initials} photoUrl={row.person.photo_url} className="h-7 w-7 flex-none text-[11px]" />
                                            <span className="min-w-0 truncate">{row.person.name}</span>
                                            {row.working && (
                                                <span className="inline-flex flex-none text-teal-text" title={t('inbox.team.working')}>
                                                    <Timer weight="bold" size={15} aria-hidden />
                                                    <span className="sr-only">{t('inbox.team.working')}</span>
                                                </span>
                                            )}
                                        </span>
                                    </th>
                                    <td className="num py-2 text-right">{row.open}</td>
                                    <td className={`num py-2 text-right ${row.overdue > 0 ? 'font-semibold text-danger' : 'text-muted'}`}>{row.overdue}</td>
                                    <td className="num py-2 text-right">{row.done_week}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <Link href={route('monitoring.workload')} className="btn btn-secondary btn-sm mt-3">
                        {t('inbox.team.people_more', { count: team.people_total })}
                    </Link>
                </>
            )}
        </>
    );
}
