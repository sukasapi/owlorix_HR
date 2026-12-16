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
 * Digital Studio: who is at work now, what is on today, and who needs help. Focal point: the people at work. The
 * name comes from Pengaturan aplikasi. What changes is reloaded every 30 seconds while the tab is visible;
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
        <AppShell title={name}>
            <div className="flex flex-col gap-7 sm:gap-8">
                <header className="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
                    <div className="min-w-0">
                        <h1 className="h1 break-words">{name}</h1>
                        <Summary people={studio.people} />
                        <p className="num m-0 mt-0.5 text-sm text-muted">{t('studio.updated', { time: formatTime(studio.generated_at, locale) })}</p>
                    </div>
                    {!studio.help.own && (
                        <button type="button" className="btn btn-primary w-full sm:w-auto" onClick={() => setAsking(true)}>
                            <Lifebuoy weight="bold" size={18} aria-hidden />
                            {t('studio.help.ask')}
                        </button>
                    )}
                </header>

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

                <div className="grid items-start gap-x-10 gap-y-8 lg:grid-cols-[320px_minmax(0,1fr)]">
                    <div className="flex min-w-0 flex-col gap-8">
                        {studio.me && <OwnStatus me={studio.me} focusMinutes={focus_minutes} />}
                        <MyHelp own={studio.help.own} helping={studio.help.helping} />
                        <Rooms rooms={studio.rooms} people={studio.people} me={studio.me} />
                        <Agenda rows={studio.agenda} date={studio.date} />
                        <LatestAnnouncements data={announcements} />
                    </div>
                    <People people={studio.people} myId={studio.me?.id ?? null} />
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
        <p className="num m-0 mt-1">
            {t(`studio.summary.${key}`, { count: atWork.length })}
            {inStudio > 0 && t('studio.summary.in_studio', { count: inStudio })}
            {remote > 0 && t('studio.summary.remote', { count: remote })}.
        </p>
    );
}
