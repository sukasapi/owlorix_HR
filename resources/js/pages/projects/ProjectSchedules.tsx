import { Notice } from '@/components/ui/Notice';
import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { JoinMeeting, usePlaceName } from '@/pages/schedules/Join';
import { ScheduleDialog } from '@/pages/schedules/ScheduleDialog';
import { JSON_HEADERS, type ProjectRef, type Schedule } from '@/pages/schedules/types';
import { describeWhen } from '@/pages/schedules/when';
import { Plus } from '@phosphor-icons/react';
import { useCallback, useEffect, useState } from 'react';

interface Payload {
    upcoming: Schedule[];
    past: Schedule[];
    today: string;
    can_manage: boolean;
}

type Load = { state: 'loading' } | { state: 'failed' } | { state: 'ready'; data: Payload };

/**
 * The Jadwal tab of a project (docs/21). The list comes from the Schedules module as JSON, so the project page does
 * not load it until the tab is opened. Project Managers, Project Directors, and Superadmin add and edit here.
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
        <section aria-labelledby="schedules-heading">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="min-w-0">
                    <h2 id="schedules-heading" className="sr-only">
                        {t('schedules.project_tab.heading')}
                    </h2>
                    <p className="m-0 max-w-[70ch] text-sm text-muted">{t('schedules.project_tab.lead')}</p>
                </div>
                {canManage && !empty && (
                    <button type="button" className="btn btn-secondary" onClick={() => setDialog('new')}>
                        <Plus weight="bold" size={18} aria-hidden />
                        {t('schedules.board.add')}
                    </button>
                )}
            </div>

            {load.state === 'loading' && (
                <p className="m-0 mt-4 text-muted" role="status">
                    {t('schedules.project_tab.loading')}
                </p>
            )}

            {load.state === 'failed' && (
                <div className="mt-4 flex flex-col items-start gap-3">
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
                <div className="card mt-4 flex flex-col items-start gap-1 px-5 py-5">
                    <p className="m-0 font-semibold">{t('schedules.project_tab.empty_title')}</p>
                    <p className="m-0 max-w-[60ch] text-sm text-muted">{canManage ? t('schedules.project_tab.empty_manage') : t('schedules.project_tab.empty_view')}</p>
                    {canManage && (
                        <button type="button" className="btn btn-primary mt-3" onClick={() => setDialog('new')}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {t('schedules.board.add')}
                        </button>
                    )}
                </div>
            )}

            {data && data.upcoming.length > 0 && <ScheduleList heading={t('schedules.project_tab.upcoming')} items={data.upcoming} today={data.today} onOpen={setDialog} />}
            {data && data.past.length > 0 && <ScheduleList heading={t('schedules.project_tab.past')} items={data.past} today={data.today} onOpen={setDialog} muted />}

            {dialog !== null && (
                <ScheduleDialog
                    schedule={dialog === 'new' ? undefined : dialog}
                    fixedProject={dialog === 'new' || dialog.project?.id === project.id ? project : undefined}
                    canManage={canManage}
                    onClose={() => setDialog(null)}
                    onSaved={() => void fetchList()}
                />
            )}
        </section>
    );
}

function ScheduleList({ heading, items, today, onOpen, muted = false }: { heading: string; items: Schedule[]; today: string; onOpen: (schedule: Schedule) => void; muted?: boolean }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();

    return (
        <div className="mt-6">
            <h3 className="m-0 text-[15px] font-semibold">{heading}</h3>
            <ul className="card m-0 mt-2 list-none divide-y divide-line p-0">
                {items.map((schedule) => {
                    const running = schedule.starts_on <= today && schedule.ends_on >= today;
                    return (
                        <li key={schedule.id} className="relative flex flex-col gap-2 px-4 py-3.5 sm:flex-row sm:items-start sm:gap-5">
                            <div className="flex items-baseline gap-2 sm:w-[140px] sm:flex-none sm:flex-col sm:gap-0">
                                <span className={`num font-semibold ${muted ? 'text-muted' : ''}`}>{formatShortDate(schedule.starts_on, locale)}</span>
                                {running && !muted && <span className="text-sm font-semibold text-teal-text">{t('schedules.board.today')}</span>}
                            </div>
                            <div className="min-w-0 flex-1">
                                <button
                                    type="button"
                                    className="cursor-pointer text-left font-semibold break-words text-ink hover:underline after:absolute after:inset-0 after:content-['']"
                                    onClick={() => onOpen(schedule)}
                                    aria-label={t('schedules.item.open_schedule', { name: schedule.title })}
                                >
                                    {schedule.title}
                                </button>
                                <p className="num m-0 text-sm break-words text-muted">
                                    {[schedule.type?.name, describeWhen(schedule, locale, t), schedule.meeting && placeName(schedule.meeting)].filter(Boolean).join(' · ')}
                                </p>
                            </div>
                            <p className="m-0 text-sm sm:max-w-[16rem] sm:flex-none sm:text-right">
                                {schedule.everyone ? <span className="text-muted">{t('schedules.item.everyone')}</span> : t('schedules.item.pic_label', { names: schedule.people.map((p) => p.name).join(', ') })}
                            </p>
                            {/* Above the title that stretches over the row */}
                            <span className="relative z-10 empty:hidden">
                                <JoinMeeting schedule={schedule} />
                            </span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
