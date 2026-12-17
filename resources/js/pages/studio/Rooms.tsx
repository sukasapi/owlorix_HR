import { useT } from '@/lib/i18n';
import { JoinLink } from '@/pages/schedules/Join';
import { WarningCircle } from '@phosphor-icons/react';
import { useId } from 'react';
import type { StudioPerson, StudioRoom } from './types';
import { useSend } from './useSend';

/**
 * The rooms people walk into without a jadwal. Who is inside is who pressed Masuk here and still has that status; the
 * app does not read the call itself.
 */
export function Rooms({ rooms, people, me }: { rooms: StudioRoom[]; people: StudioPerson[]; me: StudioPerson | null }) {
    const t = useT();
    const headingId = useId();

    if (rooms.length === 0) return null;

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="h2">
                {t('rooms.list.heading')}
            </h2>
            <ul className="rows m-0 mt-1 list-none p-0">
                {rooms.map((room) => (
                    <Room key={room.id} room={room} inside={people.filter((person) => person.status?.room?.id === room.id)} myId={me?.id ?? null} />
                ))}
            </ul>
            <p className="help m-0 mt-1">{t(me?.group === 'in' ? 'rooms.list.hint_in' : 'rooms.list.hint_out')}</p>
        </section>
    );
}

function Room({ room, inside, myId }: { room: StudioRoom; inside: StudioPerson[]; myId: number | null }) {
    const t = useT();
    const leaving = useSend();
    const names = inside.map((person) => (person.id === myId ? `${person.name} (${t('rooms.list.you')})` : person.name)).join(', ');
    const here = inside.some((person) => person.id === myId);

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-2.5">
            <div className="min-w-[8rem] flex-1">
                <p className="m-0 font-semibold break-words">{room.name}</p>
                <p className="m-0 text-sm break-words text-muted">{room.service}</p>
                {inside.length > 0 && <p className="m-0 text-sm break-words">{t('rooms.list.inside', { names })}</p>}
            </div>
            <div className="flex flex-wrap items-start gap-2">
                {here && (
                    <button
                        type="button"
                        className="btn btn-secondary px-4"
                        disabled={leaving.busy}
                        aria-label={t('rooms.list.leave_label', { name: room.name })}
                        onClick={() => leaving.send('put', route('studio.status'), { status: 'available' })}
                    >
                        {t('rooms.list.leave')}
                    </button>
                )}
                <JoinLink href={room.url} reportTo={route('studio.rooms.enter', room.id)} name={room.name} service={room.service} />
            </div>
            {leaving.error && (
                <p className="error-text m-0 flex w-full items-start gap-1.5" role="alert">
                    <WarningCircle weight="bold" size={15} aria-hidden className="mt-0.5 flex-none" />
                    {leaving.error}
                </p>
            )}
        </li>
    );
}
