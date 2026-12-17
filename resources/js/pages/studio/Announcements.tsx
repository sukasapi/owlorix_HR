import { Card, CardBody } from '@/components/ui/Card';
import { useT } from '@/lib/i18n';
import { Body, ImportantChip, Meta, ReadButton, focusFirst, usePublished } from '@/pages/announcements/Parts';
import type { StudioAnnouncements } from '@/pages/announcements/types';
import { Link } from '@inertiajs/react';

const WAITING_ID = 'studio-pengumuman-penting';
const LATEST_ID = 'studio-pengumuman';

/**
 * The important announcement this person still has to read, in the gold "needs you" card. One at a time and always in
 * full: a mark under a shortened text would say more than the person saw.
 */
export function WaitingAnnouncement({ data }: { data: StudioAnnouncements }) {
    const t = useT();
    const item = data.waiting;

    if (!item) return null;

    return (
        <Card title={t('announcements.waiting_heading')} titleId={WAITING_ID} titleFocusable count={data.waiting_count} tone="need">
            <CardBody>
                <h3 className="m-0 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[16.5px] leading-snug font-bold text-heading">
                    <span className="min-w-0 break-words">{item.title}</span>
                    <ImportantChip />
                </h3>
                <Meta item={item} />
                <div className="mt-2.5 mb-4">
                    <Body text={item.body} />
                </div>
                <div className="flex flex-wrap items-center gap-x-5 gap-y-2.5">
                    <ReadButton key={item.id} item={item} look="secondary" onRead={() => focusFirst(WAITING_ID, LATEST_ID)} />
                    {data.waiting_count > 1 && (
                        <Link href={route('announcements.index')} className="link inline-flex min-h-11 items-center text-sm font-semibold">
                            {t('announcements.studio.more_waiting', { count: data.waiting_count - 1 })}
                        </Link>
                    )}
                </div>
            </CardBody>
        </Card>
    );
}

/** The newest titles. Without any the card stays away: the Pengumuman tab at the top of the page says so already. */
export function LatestAnnouncements({ data }: { data: StudioAnnouncements }) {
    const t = useT();
    const published = usePublished();

    if (data.latest.length === 0) return null;

    return (
        <Card
            title={t('announcements.title')}
            titleId={LATEST_ID}
            titleFocusable
            aside={
                <Link href={route('announcements.index')} className="link inline-flex min-h-11 items-center text-sm font-semibold">
                    {t('announcements.studio.all')}
                </Link>
            }
        >
            <ul className="card-rows overflow-hidden">
                {data.latest.map((item) => (
                    <li key={item.id}>
                        <Link href={`${route('announcements.index')}#pengumuman-${item.id}`} className="card-row block hover:bg-band focus-visible:outline-offset-[-2px]">
                            <span className="block font-semibold break-words">{item.title}</span>
                            <span className="num block text-sm text-muted">{published(item.published_at)}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Card>
    );
}
