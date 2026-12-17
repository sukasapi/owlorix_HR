import { Avatar } from '@/components/ui/Avatar';
import { Card, CardBody } from '@/components/ui/Card';
import { Notice } from '@/components/ui/Notice';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { JoinMeeting, usePlaceName } from '@/pages/schedules/Join';
import { ScheduleDialog } from '@/pages/schedules/ScheduleDialog';
import { JSON_HEADERS, type ProjectRef, type Schedule } from '@/pages/schedules/types';
import { describeOnDay } from '@/pages/schedules/when';
import { Plus } from '@phosphor-icons/react';
import { useCallback, useEffect, useState } from 'react';
import { TabTools } from './TabTools';

interface Payload {
    upcoming: Schedule[];
    past: Schedule[];
    today: string;
    can_manage: boolean;
}

type Load = { state: 'loading' } | { state: 'failed' } | { state: 'ready'; data: Payload };

/**
 * The Jadwal tab of a project (docs/21, docs/desainUI_v3 picture 13). The list comes from the Schedules module as
 * JSON, so the project page does not load it until the tab is opened. Project Managers, Project Directors, and
 * Superadmin add and edit here.
 */
export function ProjectSchedules({ project }: { project: ProjectRef }) {
    const t = useT();
    const [load, setLoad] = useState<Load>({ state: 'loading' });
    const [dialog, setDialog] = useState<Schedule | 'new' | null>(null);

    const fetchList = useCallback(
        async (signal?: AbortSignal) => {
            try {
                const response = await fetch(route('schedules.project', project.id), { headers: JSON_HEADERS, credentials: 'same-origin', signal });
                if (!response.ok) throw new Error(String(response.status));
                setLoad({ state: 'ready', data: (await response.json()) as Payload });
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setLoad((prev) => (prev.state === 'ready' ? prev : { state: 'failed' }));
            }
        },
        [project.id],
    );

    useEffect(() => {
        const controller = new AbortController();
        void fetchList(controller.signal);
        return () => controller.abort();
    }, [fetchList]);

    const data = load.state === 'ready' ? load.data : null;
    const canManage = data?.can_manage ?? false;
    const empty = data !== null && data.upcoming.length === 0 && data.past.length === 0;

    return (
        <>
            {canManage && !empty && (
                <TabTools>
                    <button type="button" className="btn btn-primary" onClick={() => setDialog('new')}>
                        <Plus weight="bold" size={18} aria-hidden />
                        {t('schedules.board.add')}
                    </button>
                </TabTools>
            )}

            {load.state === 'loading' && (
                <p className="card card-body m-0 text-muted" role="status">
                    {t('schedules.project_tab.loading')}
                </p>
            )}

            {load.state === 'failed' && (
                <div className="flex flex-col items-start gap-3">
                    <Notice tone="danger">{t('schedules.project_tab.failed')}</Notice>
                    <button
                        type="button"
                        className="btn btn-secondary btn-sm min-h-11"
                        onClick={() => {
                            setLoad({ state: 'loading' });
                            void fetchList();
                        }}
                    >
                        {t('common.actions.retry')}
                    </button>
                </div>
            )}

            {empty && (
                <Card title={t('schedules.project_tab.heading')}>
                    <CardBody className="flex flex-col items-start gap-1">
                        <p className="m-0 font-semibold">{t('schedules.project_tab.empty_title')}</p>
                        <p className="m-0 max-w-[60ch] text-sm text-muted">{canManage ? t('schedules.project_tab.empty_manage') : t('schedules.project_tab.empty_view')}</p>
                        {canManage && (
                            <button type="button" className="btn btn-primary mt-3" onClick={() => setDialog('new')}>
                                <Plus weight="bold" size={18} aria-hidden />
                                {t('schedules.board.add')}
                            </button>
                        )}
                    </CardBody>
                </Card>
            )}

            {data && !empty && (
                <div className="flex flex-col gap-4">
                    {data.upcoming.length > 0 && <ScheduleList heading={t('schedules.project_tab.upcoming')} items={data.upcoming} today={data.today} onOpen={setDialog} />}
                    {data.past.length > 0 && <ScheduleList heading={t('schedules.project_tab.past')} items={data.past} today={data.today} onOpen={setDialog} past />}
                </div>
            )}

            {dialog !== null && (
                <ScheduleDialog
                    schedule={dialog === 'new' ? undefined : dialog}
                    fixedProject={dialog === 'new' || dialog.project?.id === project.id ? project : undefined}
                    canManage={canManage}
                    onClose={() => setDialog(null)}
                    onSaved={() => void fetchList()}
                />
            )}
        </>
    );
}

/** One fact per column once the card is wide enough; below that the facts stack under the title. */
const ROW = 'grid grid-cols-[92px_minmax(0,1fr)] gap-x-3 gap-y-1 @3xl:grid-cols-[110px_minmax(0,1fr)_9.5rem_minmax(0,8rem)_7.5rem_6.5rem] @3xl:items-center @3xl:gap-x-4';

function ScheduleList({ heading, items, today, onOpen, past = false }: { heading: string; items: Schedule[]; today: string; onOpen: (schedule: Schedule) => void; past?: boolean }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();

    return (
        <Card title={heading} count={items.length}>
            <div className="@container">
                <div className={`card-row hidden border-b border-line py-2 text-[13px] font-semibold text-muted @3xl:grid ${ROW}`} aria-hidden>
                    <span>{t('schedules.project_tab.columns.date')}</span>
                    <span>{t('schedules.project_tab.columns.schedule')}</span>
                    <span>{t('schedules.project_tab.columns.time')}</span>
                    <span>{t('schedules.project_tab.columns.place')}</span>
                    <span>{t('schedules.project_tab.columns.people')}</span>
                    <span />
                </div>
                <ul className="card-rows">
                    {items.map((schedule) => {
                        const running = !past && schedule.starts_on <= today && schedule.ends_on >= today;
                        const when = describeOnDay(schedule, locale, t);
                        const place = schedule.meeting ? placeName(schedule.meeting) : null;
                        return (
                            <li key={schedule.id} className={`card-row relative ${ROW}`}>
                                <p className="num m-0 self-start leading-tight @3xl:self-center">
                                    <span className={`block font-semibold whitespace-nowrap ${past ? 'text-muted' : ''}`}>{formatShortDate(schedule.starts_on, locale)}</span>
                                    {running && <span className="mt-0.5 block text-sm font-semibold text-teal-text">{t('schedules.board.today')}</span>}
                                </p>
                                <div className="min-w-0">
                                    <button
                                        type="button"
                                        className="cursor-pointer text-left font-semibold break-words text-ink hover:underline after:absolute after:inset-0 after:content-['']"
                                        onClick={() => onOpen(schedule)}
                                        aria-label={t('schedules.item.open_schedule', { name: schedule.title })}
                                    >
                                        {schedule.title}
                                    </button>
                                    {schedule.type && <p className="m-0 text-sm break-words text-muted">{schedule.type.name}</p>}
                                    <div className="mt-1 flex flex-col gap-0.5 text-sm @3xl:hidden">
                                        <span className="num">{when}</span>
                                        {place && <span className="break-words text-muted">{place}</span>}
                                        <Pic schedule={schedule} />
                                    </div>
                                    <span className="relative z-10 mt-1.5 block empty:hidden @3xl:hidden">
                                        <JoinMeeting schedule={schedule} look="secondary" />
                                    </span>
                                </div>
                                <span className="num hidden text-sm @3xl:block">{when}</span>
                                <span className="hidden min-w-0 text-sm break-words text-muted @3xl:block">{place ?? t('schedules.project_tab.no_place')}</span>
                                <span className="hidden @3xl:block">
                                    <Pic schedule={schedule} />
                                </span>
                                {/* Above the title that stretches over the row */}
                                <span className="relative z-10 hidden justify-self-end empty:hidden @3xl:block">
                                    <JoinMeeting schedule={schedule} look="secondary" />
                                </span>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </Card>
    );
}

/** Faces of the PIC side by side, or "Untuk semua orang"; the names are read out and shown on hover. */
function Pic({ schedule }: { schedule: Schedule }) {
    const t = useT();

    if (schedule.everyone) return <span className="text-sm">{t('schedules.project_tab.everyone')}</span>;
    if (schedule.people.length === 0) return null;

    const names = schedule.people.map((person) => person.name).join(', ');
    const shown = schedule.people.slice(0, 3);
    const more = schedule.people.length - shown.length;

    return (
        <span className="inline-flex items-center gap-1" title={names}>
            <span className="sr-only">{t('schedules.item.pic_label', { names })}</span>
            {shown.map((person) => (
                <Avatar key={person.id} initials={person.initials} photoUrl={person.photo_url} className="h-7 w-7 text-[11px]" />
            ))}
            {more > 0 && (
                <span className="num text-sm text-muted" aria-hidden>
                    +{more}
                </span>
            )}
        </span>
    );
}
