import { useT } from '@/lib/i18n';
import { useNow } from '@/pages/my-day/hooks';
import { router } from '@inertiajs/react';
import { ArrowSquareOut, WarningCircle } from '@phosphor-icons/react';
import { useState } from 'react';
import type { Meeting, Schedule } from './types';

/** Whether Masuk shows now, on this device's clock. The server only sends the address to people the meeting is for. */
export function useMeetingMoment(meeting: Meeting | null): 'early' | 'open' | 'over' {
    const now = useNow(15_000, meeting?.url != null);

    if (meeting === null || now >= Date.parse(meeting.closes_at)) return 'over';
    return now < Date.parse(meeting.opens_at) ? 'early' : 'open';
}

export function usePlaceName() {
    const t = useT();

    return (meeting: Meeting) => meeting.room?.name ?? meeting.service ?? t('rooms.join.link');
}

interface LinkProps {
    href: string;
    /** Where the press is reported, so the person's status follows them into the room */
    reportTo: string;
    name: string;
    service: string | null;
    look?: 'primary' | 'secondary';
}

/**
 * Masuk: a real link, so the call opens even when the app does not answer. The arrow says it opens a new tab. Only the
 * studio data is loaded again, and quietly, because the person is already looking at the other tab.
 */
export function JoinLink({ href, reportTo, name, service, look = 'secondary' }: LinkProps) {
    const t = useT();
    const [failed, setFailed] = useState(false);

    const report = () => {
        const fail = () => {
            setFailed(true);
            return false;
        };

        setFailed(false);
        router.post(reportTo, {}, { only: ['studio'], preserveScroll: true, preserveState: true, async: true, showProgress: false, onHttpException: fail, onNetworkError: fail });
    };

    return (
        <span className="inline-flex max-w-full flex-col items-start gap-1">
            <a
                href={href}
                target="_blank"
                rel="noopener noreferrer"
                onClick={report}
                className={`btn btn-${look} px-4`}
                aria-label={service ? t('rooms.join.label', { name, service }) : t('rooms.join.label_plain', { name })}
            >
                {t('rooms.join.button')}
                <ArrowSquareOut weight="bold" size={16} aria-hidden />
            </a>
            {failed && (
                <span className="error-text flex items-start gap-1.5" role="alert">
                    <WarningCircle weight="bold" size={15} aria-hidden className="mt-0.5 flex-none" />
                    {t('rooms.join.failed')}
                </span>
            )}
        </span>
    );
}

/** Masuk for one jadwal, only around the time of the meeting and only for whoever got the address. */
export function JoinMeeting({ schedule, look = 'primary' }: { schedule: Schedule; look?: LinkProps['look'] }) {
    const moment = useMeetingMoment(schedule.meeting);

    if (!schedule.meeting?.url || moment !== 'open') return null;

    return <JoinLink href={schedule.meeting.url} reportTo={route('studio.meetings.enter', schedule.id)} name={schedule.title} service={schedule.meeting.service} look={look} />;
}
