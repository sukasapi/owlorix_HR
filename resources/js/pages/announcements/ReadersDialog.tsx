import { Avatar } from '@/components/ui/Avatar';
import { Dialog } from '@/components/ui/Dialog';
import { useT } from '@/lib/i18n';
import type { Person } from '@/types';
import { CheckCircle, X } from '@phosphor-icons/react';
import { type ReactNode, useId } from 'react';
import { usePublished } from './Parts';
import type { Announcement, Readers } from './types';

/** For who writes announcements: the people still to remind first, then who has read it and when. */
export function ReadersDialog({ item, onClose }: { item: Announcement | null; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={Boolean(item?.readers)} onClose={onClose} labelledBy={titleId} width="max-w-[480px]">
            {item?.readers && <Content title={item.title} readers={item.readers} titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function Content({ title, readers, titleId, onClose }: { title: string; readers: Readers; titleId: string; onClose: () => void }) {
    const t = useT();
    const published = usePublished();

    return (
        <div>
            <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                <div className="min-w-0">
                    <h2 id={titleId} className="h2">
                        {t('announcements.readers_dialog.title')}
                    </h2>
                    <p className="m-0 mt-0.5 text-sm break-words text-muted">{title}</p>
                </div>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('announcements.readers_dialog.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="flex flex-col gap-6 px-5 py-5 sm:px-6">
                {readers.unread.length === 0 ? (
                    <p className="m-0 flex items-start gap-2 font-semibold">
                        <CheckCircle weight="bold" size={18} aria-hidden className="mt-0.5 flex-none text-success" />
                        {t('announcements.readers_dialog.all_read')}
                    </p>
                ) : (
                    <People heading={t('announcements.readers_dialog.unread')} people={readers.unread} />
                )}
                {readers.read.length === 0 ? (
                    <p className="m-0 text-muted">{t('announcements.readers_dialog.nobody')}</p>
                ) : (
                    <People heading={t('announcements.readers_dialog.read')} people={readers.read} detail={(person) => published(person.read_at)} />
                )}
            </div>
        </div>
    );
}

function People<T extends Person>({ heading, people, detail }: { heading: string; people: T[]; detail?: (person: T) => ReactNode }) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId}>
            <h3 id={headingId} className="m-0 flex items-baseline gap-2 text-[15px] font-bold text-heading">
                {heading}
                <span className="num font-medium text-muted">{people.length}</span>
            </h3>
            <ul className="rows m-0 mt-1 list-none p-0">
                {people.map((person) => (
                    <li key={person.id} className="flex items-center gap-3 py-2">
                        <Avatar initials={person.initials} photoUrl={person.photo_url} />
                        <span className="min-w-0 flex-1 font-semibold break-words">{person.name}</span>
                        {detail && <span className="num flex-none text-sm text-muted">{detail(person)}</span>}
                    </li>
                ))}
            </ul>
        </section>
    );
}
