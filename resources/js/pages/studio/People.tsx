import { OwlEyes } from '@/components/owl/OwlEyes';
import { Avatar } from '@/components/ui/Avatar';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Buildings, DoorOpen, HouseLine, Timer } from '@phosphor-icons/react';
import { useId } from 'react';
import { StatusLabel } from './StatusLabel';
import type { StudioGroup, StudioPerson } from './types';

const QUIET_GROUPS: StudioGroup[] = ['out', 'not_in', 'away', 'off'];

/** Who is at work, with what a colleague needs before walking over or calling; then everyone else as names only. */
export function People({ people, myId }: { people: StudioPerson[]; myId: number | null }) {
    const t = useT();
    const headingId = useId();
    const othersId = useId();
    const atWork = people.filter((person) => person.group === 'in');
    const quiet = QUIET_GROUPS.map((group) => ({ group, members: people.filter((person) => person.group === group) })).filter(({ members }) => members.length > 0);

    return (
        <div className="flex min-w-0 flex-col gap-9">
            <section aria-labelledby={headingId}>
                <h2 id={headingId} className="h2 flex items-center gap-2.5">
                    {t('studio.people.at_work')}
                    {atWork.length > 0 && <span className="chip chip-info num">{atWork.length}</span>}
                </h2>
                {atWork.length === 0 ? (
                    <div className="card mt-3 flex flex-col items-center gap-2 px-6 py-10 text-center">
                        <OwlEyes state="closed" size={88} />
                        <p className="m-0 mt-2 font-semibold">{t('studio.people.nobody_title')}</p>
                        <p className="m-0 max-w-[48ch] text-sm text-muted">{t('studio.people.nobody_body')}</p>
                    </div>
                ) : (
                    <ul className="rows m-0 mt-1.5 list-none p-0">
                        {atWork.map((person) => (
                            <AtWork key={person.id} person={person} isMe={person.id === myId} />
                        ))}
                    </ul>
                )}
            </section>

            {quiet.length > 0 && (
                <section aria-labelledby={othersId}>
                    <h2 id={othersId} className="h2">
                        {t('studio.people.others')}
                    </h2>
                    <dl className="rows m-0 mt-1.5">
                        {quiet.map(({ group, members }) => (
                            <div key={group} className="grid gap-x-6 gap-y-0.5 py-3 sm:grid-cols-[148px_minmax(0,1fr)]">
                                <dt className="font-semibold">
                                    {t(`studio.people.${group}`)} <span className="num font-normal text-muted">{members.length}</span>
                                </dt>
                                <dd className="m-0 break-words">
                                    {members.map((person, i) => (
                                        <span key={person.id}>
                                            {i > 0 && ', '}
                                            {person.name}
                                            {person.id === myId && ` (${t('studio.people.you')})`}
                                        </span>
                                    ))}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}
        </div>
    );
}

function AtWork({ person, isMe }: { person: StudioPerson; isMe: boolean }) {
    const t = useT();
    const role = [person.job_title, ...person.teams].filter(Boolean).join(' · ');

    return (
        <li className="grid grid-cols-[40px_minmax(0,1fr)] gap-x-3 gap-y-1.5 py-3 lg:grid-cols-[40px_minmax(0,1fr)_minmax(0,1.15fr)] lg:gap-x-4">
            <Avatar initials={person.initials} photoUrl={person.photo_url} className="h-10 w-10" />
            <div className="min-w-0">
                <p className="m-0 font-semibold break-words" title={person.full_name}>
                    {person.name}
                    {isMe && <span className="font-normal text-muted"> ({t('studio.people.you')})</span>}
                </p>
                {role && <p className="m-0 text-sm break-words text-muted">{role}</p>}
            </div>
            <div className="col-start-2 flex min-w-0 flex-col items-start gap-1 lg:col-start-3">
                <p className="m-0 flex flex-wrap items-center gap-x-4 gap-y-1">
                    {person.status && <StatusLabel status={person.status} />}
                    {person.status?.room && (
                        <span className="chip min-w-0 font-medium whitespace-normal">
                            <DoorOpen weight="bold" size={16} aria-hidden className="flex-none text-muted" />
                            <span className="min-w-0 break-words">{person.status.room.name}</span>
                        </span>
                    )}
                    {person.location === 'studio' && (
                        <span className="chip font-medium">
                            <Buildings weight="bold" size={16} aria-hidden className="text-muted" />
                            {t('studio.people.in_studio')}
                        </span>
                    )}
                    {person.location === 'remote' && (
                        <span className="chip font-medium">
                            <HouseLine weight="bold" size={16} aria-hidden className="text-muted" />
                            {t('studio.people.remote')}
                        </span>
                    )}
                </p>
                {person.status?.note && <p className="m-0 text-sm break-words">{person.status.note}</p>}
                {person.task && (
                    <Link href={route('tasks.show', person.task.id)} className="flex min-w-0 items-start gap-1.5 text-sm hover:underline">
                        <Timer weight="bold" size={16} aria-hidden className="mt-0.5 flex-none text-muted" />
                        <span className="min-w-0 break-words">{t('studio.people.task', { task: person.task.title })}</span>
                    </Link>
                )}
            </div>
        </li>
    );
}
