import { Avatar } from '@/components/ui/Avatar';
import { Card } from '@/components/ui/Card';
import { formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { JoinMeeting, useMeetingMoment, usePlaceName } from '@/pages/schedules/Join';
import { timeColumn } from '@/pages/schedules/when';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { AgendaRow } from './types';

/** Rows before "Tampilkan lagi", so a busy day does not push the people off a phone screen. */
const COLLAPSE_AT = 4;

/**
 * Every jadwal of today as one card, one fact per column: time, title with its project, place, who, and Masuk. The
 * columns follow the width of the card, not the screen, because the card sits in a column on a wide screen. Masuk is a
 * plain button here, because the page's one primary button is Butuh bantuan. Planning ahead stays on Hari ini.
 */
export function Agenda({ rows, date }: { rows: AgendaRow[]; date: string }) {
    const t = useT();
    const [expanded, setExpanded] = useState(false);
    const shown = expanded ? rows : rows.slice(0, COLLAPSE_AT);

    return (
        <Card title={t('studio.agenda.heading')} count={rows.length > 0 ? rows.length : undefined}>
            {rows.length === 0 ? (
                <p className="card-body m-0 text-sm text-muted">{t('studio.agenda.empty')}</p>
            ) : (
                <ul className="card-rows @container">
                    {shown.map((row) => (
                        <Entry key={row.key} row={row} date={date} />
                    ))}
                </ul>
            )}
            {rows.length > COLLAPSE_AT && (
                <div className="border-t border-line px-4 pb-1 sm:px-5">
                    <button type="button" className="btn btn-quiet btn-sm -ml-1.5 min-h-11" aria-expanded={expanded} onClick={() => setExpanded((v) => !v)}>
                        {expanded ? t('studio.agenda.less') : t('studio.agenda.more', { count: rows.length - COLLAPSE_AT })}
                    </button>
                </div>
            )}
        </Card>
    );
}

function Entry({ row, date }: { row: AgendaRow; date: string }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();
    const moment = useMeetingMoment(row.meeting);
    const when = timeColumn({ ...row, ongoing: row.starts_on < date }, locale, t);
    const where = row.meeting ? placeName(row.meeting) : (row.type?.name ?? null);
    const join = (
        <span className="empty:hidden">
            <JoinMeeting schedule={row} look="secondary" />
        </span>
    );

    const notes = (
        <>
            {row.mine && <p className="m-0 text-sm font-semibold">{t('studio.agenda.mine')}</p>}
            {row.meeting?.url && moment === 'early' && <p className="num m-0 text-sm text-muted">{t('rooms.join.opens', { time: formatTime(row.meeting.opens_at, locale) })}</p>}
            {row.meeting && !row.meeting.usable && (row.mine || row.everyone) && (
                <p className="m-0 text-sm text-muted">{t(row.meeting.room ? 'rooms.join.room_closed' : 'rooms.join.link_blocked')}</p>
            )}
        </>
    );

    return (
        <li className="card-row grid grid-cols-[64px_minmax(0,1fr)] items-center gap-x-3 gap-y-1.5 @xl:grid-cols-[84px_minmax(0,1fr)_auto_auto] @xl:gap-x-4 @3xl:grid-cols-[84px_minmax(0,1fr)_minmax(0,8rem)_auto_auto]">
            <p className="num m-0 self-start leading-tight @xl:self-center">
                <span className="block font-semibold">{when.main}</span>
                {when.sub && <span className="mt-0.5 block text-[13px] text-muted">{when.sub}</span>}
            </p>
            <div className="min-w-0">
                <p className="m-0 font-semibold break-words">
                    {row.href ? (
                        <Link href={row.href} className="hover:underline">
                            {row.title}
                        </Link>
                    ) : (
                        row.title
                    )}
                </p>
                <p className="m-0 text-sm break-words text-muted">{row.project?.name ?? t('schedules.item.no_project')}</p>
                {where && <p className="m-0 text-sm break-words text-muted @3xl:hidden">{where}</p>}
                {notes}
                <div className="mt-1.5 @xl:hidden">{join}</div>
            </div>
            <p className="m-0 hidden min-w-0 text-sm break-words text-muted @3xl:block">{where}</p>
            <div className="hidden @xl:block">
                <Who row={row} />
            </div>
            <div className="hidden justify-self-end @xl:block">{join}</div>
        </li>
    );
}

/** Faces of the PIC, or "Semua orang"; the names are read out and shown on hover. */
function Who({ row }: { row: AgendaRow }) {
    const t = useT();

    if (row.everyone) return <span className="text-sm text-muted">{t('studio.agenda.everyone')}</span>;
    if (row.people.length === 0) return null;

    const names = row.people.map((person) => person.name).join(', ');
    const shown = row.people.slice(0, 3);
    const more = row.people.length - shown.length;

    return (
        <span className="inline-flex items-center gap-1.5" title={names}>
            <span className="sr-only">{t('schedules.item.pic_label', { names })}</span>
            <span className="inline-flex items-center" aria-hidden>
                {shown.map((person, i) => (
                    <Avatar key={person.id} initials={person.initials} photoUrl={person.photo_url} className={`h-7 w-7 text-[11px] ring-2 ring-surface ${i > 0 ? '-ml-2' : ''}`} />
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
