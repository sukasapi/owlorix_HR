import { OwlEyes } from '@/components/owl/OwlEyes';
import { Avatar } from '@/components/ui/Avatar';
import { Card, CardBand } from '@/components/ui/Card';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Buildings, DoorOpen, HouseLine, Timer } from '@phosphor-icons/react';
import { StatusLabel } from './StatusLabel';
import type { StudioGroup, StudioPerson } from './types';

const QUIET_GROUPS: StudioGroup[] = ['out', 'not_in', 'away', 'off'];

/** Person, status, and place each take a column on a wide screen; on a phone the status sits under the name. */
const ROW_GRID = 'lg:grid lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)_9rem] lg:items-center lg:gap-x-4';

/**
 * The focal card of Digital Studio: who is at work, with what a colleague needs before walking over or calling. Below,
 * on grey bands, everyone else by group as faces and names only.
 */
export function People({ people, myId }: { people: StudioPerson[]; myId: number | null }) {
    const t = useT();
    const atWork = people.filter((person) => person.group === 'in');
    const quiet = QUIET_GROUPS.map((group) => ({ group, members: people.filter((person) => person.group === group) })).filter(({ members }) => members.length > 0);

    return (
        <Card title={t('studio.people.at_work')} count={atWork.length}>
            {atWork.length === 0 ? (
                <div className="card-body flex flex-col items-center gap-2 py-10 text-center">
                    <OwlEyes state="closed" size={88} />
                    <p className="m-0 mt-2 font-semibold">{t('studio.people.nobody_title')}</p>
                    <p className="m-0 max-w-[48ch] text-sm text-muted">{t('studio.people.nobody_body')}</p>
                </div>
            ) : (
                <>
                    <div className={`hidden border-b border-line px-5 py-2 text-[13px] font-semibold text-muted ${ROW_GRID}`} aria-hidden>
                        <span>{t('studio.people.columns.person')}</span>
                        <span>{t('studio.people.columns.status')}</span>
                        <span>{t('studio.people.columns.place')}</span>
                    </div>
                    <ul className="card-rows">
                        {atWork.map((person) => (
                            <AtWork key={person.id} person={person} isMe={person.id === myId} />
                        ))}
                    </ul>
                </>
            )}

            {quiet.map(({ group, members }) => (
                <div key={group}>
                    <CardBand title={t(`studio.people.${group}`)} count={members.length} />
                    <ul className="card-row m-0 flex list-none flex-wrap gap-x-5 gap-y-2.5">
                        {members.map((person) => (
                            <li key={person.id} className="flex min-w-0 items-center gap-2">
                                <Avatar initials={person.initials} photoUrl={person.photo_url} className="h-7 w-7 text-[11px]" />
                                <span className="min-w-0 break-words" title={person.full_name}>
                                    {person.name}
                                    {person.id === myId && <span className="text-muted"> ({t('studio.people.you')})</span>}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </Card>
    );
}

function AtWork({ person, isMe }: { person: StudioPerson; isMe: boolean }) {
    const t = useT();
    const role = person.job_title ?? (person.teams.length > 0 ? person.teams.join(', ') : null);
    const place =
        person.location === 'studio' ? (
            <span className="chip font-medium">
                <Buildings weight="bold" size={16} aria-hidden className="text-muted" />
                {t('studio.people.in_studio')}
            </span>
        ) : person.location === 'remote' ? (
            <span className="chip font-medium">
                <HouseLine weight="bold" size={16} aria-hidden className="text-muted" />
                {t('studio.people.remote')}
            </span>
        ) : null;

    return (
        <li className={`card-row flex flex-col gap-2 ${ROW_GRID}`}>
            <div className="flex min-w-0 items-center gap-3">
                <Avatar initials={person.initials} photoUrl={person.photo_url} className="h-9 w-9" />
                <div className="min-w-0">
                    <p className="m-0 font-semibold break-words" title={person.full_name}>
                        {person.name}
                        {isMe && <span className="font-normal text-muted"> ({t('studio.people.you')})</span>}
                    </p>
                    {role && <p className="m-0 text-sm break-words text-muted">{role}</p>}
                </div>
            </div>
            <div className="flex min-w-0 flex-col items-start gap-1 pl-12 lg:pl-0">
                {person.status && <StatusLabel status={person.status} />}
                {person.status?.room && (
                    <span className="chip min-w-0 font-medium whitespace-normal">
                        <DoorOpen weight="bold" size={16} aria-hidden className="flex-none text-muted" />
                        <span className="min-w-0 break-words">{person.status.room.name}</span>
                    </span>
                )}
                {person.status?.note && <p className="m-0 text-sm break-words">{person.status.note}</p>}
                {person.task && (
                    <Link
                        href={route('tasks.show', person.task.id)}
                        aria-label={t('studio.people.task', { task: person.task.title })}
                        className="flex min-w-0 items-start gap-1.5 text-sm text-muted hover:text-ink hover:underline"
                    >
                        <Timer weight="bold" size={16} aria-hidden className="mt-0.5 flex-none" />
                        <span className="min-w-0 break-words">{person.task.title}</span>
                    </Link>
                )}
                {place && <span className="lg:hidden">{place}</span>}
            </div>
            <div className="hidden lg:block">{place}</div>
        </li>
    );
}
