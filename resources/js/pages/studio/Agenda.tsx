import { formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { JoinMeeting, useMeetingMoment, usePlaceName } from '@/pages/schedules/Join';
import { describeOnDay } from '@/pages/schedules/when';
import { Link } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { AgendaRow } from './types';

/** Rows before "Tampilkan lagi", so a busy day does not push the people off a phone screen. */
const COLLAPSE_AT = 4;

/** Every jadwal of today: what it is, when, and who. Planning ahead stays on Hari ini and the project pages. */
export function Agenda({ rows, date }: { rows: AgendaRow[]; date: string }) {
    const t = useT();
    const headingId = useId();
    const [expanded, setExpanded] = useState(false);
    const shown = expanded ? rows : rows.slice(0, COLLAPSE_AT);

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="h2">
                {t('studio.agenda.heading')}
            </h2>
            {rows.length === 0 ? (
                <p className="m-0 mt-1.5 text-sm text-muted">{t('studio.agenda.empty')}</p>
            ) : (
                <ul className="rows m-0 mt-1 list-none p-0">
                    {shown.map((row) => (
                        <Entry key={row.key} row={row} date={date} />
                    ))}
                </ul>
            )}
            {rows.length > COLLAPSE_AT && (
                <button type="button" className="btn btn-quiet btn-sm -ml-3 min-h-11" aria-expanded={expanded} onClick={() => setExpanded((v) => !v)}>
                    {expanded ? t('studio.agenda.less') : t('studio.agenda.more', { count: rows.length - COLLAPSE_AT })}
                </button>
            )}
        </section>
    );
}

function Entry({ row, date }: { row: AgendaRow; date: string }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();
    const moment = useMeetingMoment(row.meeting);
    const people = row.everyone ? t('studio.agenda.everyone') : row.people.map((person) => person.name).join(', ');

    return (
        <li className="py-2.5">
            <p className="num m-0 text-sm font-semibold text-teal-text">{describeOnDay({ ...row, ongoing: row.starts_on < date }, locale, t)}</p>
            <p className="m-0 font-semibold break-words">
                {row.href ? (
                    <Link href={row.href} className="hover:underline">
                        {row.title}
                    </Link>
                ) : (
                    row.title
                )}
            </p>
            <p className="m-0 text-sm break-words text-muted">{[row.type?.name, row.meeting && placeName(row.meeting), row.project?.name, people].filter(Boolean).join(' · ')}</p>
            {row.mine && <p className="m-0 text-sm font-semibold">{t('studio.agenda.mine')}</p>}
            {row.meeting?.url && moment === 'early' && <p className="num m-0 text-sm text-muted">{t('rooms.join.opens', { time: formatTime(row.meeting.opens_at, locale) })}</p>}
            {row.meeting && !row.meeting.usable && (row.mine || row.everyone) && (
                <p className="m-0 text-sm text-muted">{t(row.meeting.room ? 'rooms.join.room_closed' : 'rooms.join.link_blocked')}</p>
            )}
            <div className="mt-2 empty:hidden">
                <JoinMeeting schedule={row} look={row.mine ? 'primary' : 'secondary'} />
            </div>
        </li>
    );
}
