import { Notice } from '@/components/ui/Notice';
import AppShell from '@/layouts/AppShell';
import { formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { router, usePage, usePoll } from '@inertiajs/react';
import { ArrowsClockwise, Lifebuoy } from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import { Agenda } from './Agenda';
import { LatestAnnouncements, WaitingAnnouncement } from './Announcements';
import { AskDialog, AskingList, MyHelp } from './Help';
import { OwnStatus } from './OwnStatus';
import { People } from './People';
import { Rooms } from './Rooms';
import type { StudioData, StudioPageProps } from './types';

const POLL_MS = 30_000;

/**
 * Digital Studio (docs/desainUI_v3): who is at work now, what is on today, and who needs help. Focal point: the card
 * of people at work on the left; the viewer's status, rooms, and announcements sit in the right column. Requests for
 * help and an unread important announcement go above both as gold cards. The name comes from Pengaturan aplikasi. What changes is reloaded every 30 seconds while the tab is visible;
 * Inertia only slows polling in a background tab, so the page stops it and refreshes on return.
 */
export default function Studio({ studio, announcements, task_choices, focus_minutes }: StudioPageProps) {
    const t = useT();
    const locale = useLocale();
    const name = usePage<SharedProps>().props.app.brand.hub_name;
    const [asking, setAsking] = useState(false);
    const [failedAt, setFailedAt] = useState<string | null>(null);
    const [retrying, setRetrying] = useState(false);

    const fail = () => {
        setFailedAt(new Date().toISOString());
        return false;
    };
    const reloadOptions = { only: ['studio', 'announcements'], onSuccess: () => setFailedAt(null), onHttpException: fail, onNetworkError: fail };
    const { start, stop } = usePoll(POLL_MS, reloadOptions);

    useEffect(() => {
        const onVisibility = () => {
            if (document.hidden) {
                stop();
            } else {
                router.reload(reloadOptions);
                start();
            }
        };
        document.addEventListener('visibilitychange', onVisibility);
        return () => document.removeEventListener('visibilitychange', onVisibility);
    }, []); // start and stop are stable; reloadOptions only calls state setters

    const retry = () => router.reload({ ...reloadOptions, onStart: () => setRetrying(true), onFinish: () => setRetrying(false) });

    return (
        <AppShell
            title={name}
            header={{
                title: name,
                line: (
                    <p className="num m-0">
                        <Summary people={studio.people} /> {t('studio.updated', { time: formatTime(studio.generated_at, locale) })}
                    </p>
                ),
                actions: !studio.help.own && (
                    <button type="button" className="btn btn-primary" onClick={() => setAsking(true)}>
                        <Lifebuoy weight="bold" size={18} aria-hidden />
                        {t('studio.help.ask')}
                    </button>
                ),
            }}
        >
            <div className="flex flex-col gap-3 sm:gap-4">
                {failedAt && (
                    <Notice tone="danger">
                        <p className="m-0">{t('studio.errors.poll_failed', { time: formatTime(failedAt, locale), shown: formatTime(studio.generated_at, locale) })}</p>
                        <button type="button" className="btn btn-secondary btn-sm mt-2 min-h-11 bg-surface" onClick={retry} disabled={retrying}>
                            <ArrowsClockwise weight="bold" size={16} aria-hidden />
                            {retrying ? t('studio.updating') : t('studio.errors.retry')}
                        </button>
                    </Notice>
                )}

                {studio.help.asking.length > 0 && <AskingList rows={studio.help.asking} />}

                <WaitingAnnouncement data={announcements} />

                <div className="grid items-start gap-3 sm:gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="flex min-w-0 flex-col gap-3 sm:gap-4">
                        <People people={studio.people} myId={studio.me?.id ?? null} />
                        <Agenda rows={studio.agenda} date={studio.date} />
                    </div>
                    <div className="flex min-w-0 flex-col gap-3 sm:gap-4">
                        {studio.me && <OwnStatus me={studio.me} focusMinutes={focus_minutes} />}
                        <MyHelp own={studio.help.own} helping={studio.help.helping} />
                        <Rooms rooms={studio.rooms} people={studio.people} me={studio.me} />
                        <LatestAnnouncements data={announcements} />
                    </div>
                </div>
            </div>

            <AskDialog open={asking} onClose={() => setAsking(false)} tasks={task_choices} currentTaskId={studio.me?.task?.id ?? null} />
        </AppShell>
    );
}

function Summary({ people }: { people: StudioData['people'] }) {
    const t = useT();
    const atWork = people.filter((person) => person.group === 'in');
    const inStudio = atWork.filter((person) => person.location === 'studio').length;
    const remote = atWork.filter((person) => person.location === 'remote').length;
    const key = atWork.length === 0 ? 'none' : atWork.length === 1 ? 'one' : 'many';

    return (
        <strong>
            {t(`studio.summary.${key}`, { count: atWork.length })}
            {inStudio > 0 && t('studio.summary.in_studio', { count: inStudio })}
            {remote > 0 && t('studio.summary.remote', { count: remote })}.
        </strong>
    );
}
