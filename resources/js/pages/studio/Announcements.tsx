import { useT } from '@/lib/i18n';
import { Body, ImportantChip, Meta, ReadButton, focusFirst, usePublished } from '@/pages/announcements/Parts';
import type { StudioAnnouncements } from '@/pages/announcements/types';
import { Link } from '@inertiajs/react';

const WAITING_ID = 'studio-pengumuman-penting';
const LATEST_ID = 'studio-pengumuman';

/**
 * The important announcement this person still has to read, in the gold "needs you" frame. One at a time and always in
 * full: a mark under a shortened text would say more than the person saw.
 */
export function WaitingAnnouncement({ data }: { data: StudioAnnouncements }) {
    const t = useT();
    const item = data.waiting;

    if (!item) return null;

    return (
        <section aria-labelledby={WAITING_ID} className="rounded-md border-2 border-gold bg-surface px-4 py-4 sm:px-5">
            <h2 id={WAITING_ID} tabIndex={-1} className="h2 flex flex-wrap items-baseline gap-x-2.5 gap-y-1">
                <span className="min-w-0 break-words">{item.title}</span>
                <ImportantChip />
            </h2>
            <Meta item={item} />
            <div className="mt-2.5 mb-4">
                <Body text={item.body} />
            </div>
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2.5">
                <ReadButton key={item.id} item={item} onRead={() => focusFirst(WAITING_ID, LATEST_ID)} />
                {data.waiting_count > 1 && (
                    <Link href={route('announcements.index')} className="link inline-flex min-h-11 items-center text-sm font-semibold">
                        {t('announcements.studio.more_waiting', { count: data.waiting_count - 1 })}
                    </Link>
                )}
            </div>
        </section>
    );
}

/** The newest titles. Without any the section stays away: the Pengumuman tab above the page says so already. */
export function LatestAnnouncements({ data }: { data: StudioAnnouncements }) {
    const t = useT();
    const published = usePublished();

    if (data.latest.length === 0) return null;

    return (
        <section aria-labelledby={LATEST_ID}>
            <h2 id={LATEST_ID} tabIndex={-1} className="h2">
                {t('announcements.title')}
            </h2>
            <ul className="rows m-0 mt-1 list-none p-0">
                {data.latest.map((item) => (
                    <li key={item.id}>
                        <Link href={`${route('announcements.index')}#pengumuman-${item.id}`} className="block py-2.5 hover:underline">
                            <span className="block font-semibold break-words">{item.title}</span>
                            <span className="num block text-sm text-muted">{published(item.published_at)}</span>
                        </Link>
                    </li>
                ))}
            </ul>
            <Link href={route('announcements.index')} className="link inline-flex min-h-11 items-center text-sm">
                {t('announcements.studio.all')}
            </Link>
        </section>
    );
}
