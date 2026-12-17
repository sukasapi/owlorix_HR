import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { CaretLeft, CaretRight, CheckCircle, PencilSimple, Plus } from '@phosphor-icons/react';
import { useState } from 'react';
import { AnnouncementDialog } from './AnnouncementDialog';
import { Body, ImportantChip, Meta, ReadButton, focusFirst, usePublished } from './Parts';
import { ReadersDialog } from './ReadersDialog';
import type { Announcement, PastPage } from './types';

interface PageProps {
    current: Announcement[];
    past: PastPage;
    can_manage: boolean;
    /** Studio date (Y-m-d) */
    today: string;
    body_max: number;
}

const WAITING_ID = 'pengumuman-perlu-dibaca';
const CURRENT_ID = 'pengumuman-berlaku';
const PAST_ID = 'pengumuman-lewat';

/**
 * Pengumuman (docs/23). Focal point: the important ones this person still has to read, in the gold frame that means
 * "needs you" (DESIGN.md). The rest are plain rows, and the ones that are over stay folded at the bottom.
 */
export default function AnnouncementsIndex() {
    const t = useT();
    const { current, past, can_manage, today, body_max } = usePage<SharedProps & PageProps>().props;
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [readersOf, setReadersOf] = useState<number | null>(null);

    // The dialogs read from fresh props, so a save or a delete shows the server's result at once
    const find = (id: number | null) => [...current, ...past.data].find((item) => item.id === id) ?? null;
    const waiting = current.filter((item) => item.waiting);
    const others = current.filter((item) => !item.waiting);
    const tools = { canManage: can_manage, onEdit: setEditing, onReaders: setReadersOf };
    const emptyText = waiting.length > 0 ? 'none_left' : can_manage ? 'empty_writer' : 'empty';

    return (
        <AppShell title={t('announcements.title')}>
            <div className="flex flex-col gap-8">
                <header className="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
                    <div className="min-w-0">
                        <h1 className="h1">{t('announcements.title')}</h1>
                        <p className="m-0 mt-1 text-muted">{t('announcements.lead')}</p>
                    </div>
                    {can_manage && (
                        <button type="button" className="btn btn-primary w-full sm:w-auto" onClick={() => setEditing('new')}>
                            <Plus weight="bold" size={18} aria-hidden />
                            {t('announcements.write')}
                        </button>
                    )}
                </header>

                {waiting.length > 0 && (
                    <section aria-labelledby={WAITING_ID}>
                        <h2 id={WAITING_ID} tabIndex={-1} className="h2 flex items-center gap-2.5">
                            {t('announcements.waiting_heading')}
                            <span className="chip chip-pending num">{waiting.length}</span>
                        </h2>
                        <ul className="m-0 mt-3 flex list-none flex-col gap-4 p-0">
                            {waiting.map((item) => (
                                <li key={item.id} id={`pengumuman-${item.id}`} className="scroll-mt-20 rounded-md border-2 border-gold bg-surface px-4 py-4 sm:px-5">
                                    <Head item={item} />
                                    <div className="mt-2.5 mb-4">
                                        <Body text={item.body} />
                                    </div>
                                    <div className="flex flex-wrap items-start gap-2.5">
                                        <ReadButton item={item} onRead={() => focusFirst(WAITING_ID, CURRENT_ID)} />
                                        <Tools item={item} {...tools} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby={CURRENT_ID}>
                    <h2 id={CURRENT_ID} tabIndex={-1} className="h2">
                        {t('announcements.current_heading')}
                    </h2>
                    {others.length === 0 ? (
                        <p className="m-0 mt-1.5 max-w-[60ch] text-muted">{t(`announcements.${emptyText}`)}</p>
                    ) : (
                        <ul className="rows m-0 mt-1 list-none p-0">
                            {others.map((item) => (
                                <li key={item.id} id={`pengumuman-${item.id}`} className="scroll-mt-20 py-4">
                                    <Head item={item} />
                                    <div className="mt-2.5">
                                        <Details item={item} tools={tools} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {past.data.length > 0 && <Past page={past} tools={tools} />}
            </div>

            <AnnouncementDialog editing={editing === 'new' ? 'new' : find(editing)} today={today} bodyMax={body_max} onClose={() => setEditing(null)} />
            <ReadersDialog item={find(readersOf)} onClose={() => setReadersOf(null)} />
        </AppShell>
    );
}

function Head({ item }: { item: Announcement }) {
    return (
        <>
            <h3 className="m-0 flex flex-wrap items-baseline gap-x-2.5 gap-y-1 text-[17px] leading-snug font-bold text-heading">
                <span className="min-w-0 break-words">{item.title}</span>
                {item.important && <ImportantChip />}
            </h3>
            <Meta item={item} />
        </>
    );
}

/** The text, when this person marked it, and the buttons for who writes announcements. */
function Details({ item, tools }: { item: Announcement; tools: ToolsProps }) {
    const t = useT();
    const published = usePublished();

    return (
        <>
            <Body text={item.body} />
            {item.read_at && (
                <p className="chip chip-ok num m-0 mt-2.5 whitespace-normal">
                    <CheckCircle weight="bold" size={15} aria-hidden className="flex-none" />
                    {t('announcements.read_at', { time: published(item.read_at) })}
                </p>
            )}
            {tools.canManage && (
                <div className="mt-3 flex flex-wrap gap-2.5">
                    <Tools item={item} {...tools} />
                </div>
            )}
        </>
    );
}

interface ToolsProps {
    canManage: boolean;
    onEdit: (id: number) => void;
    onReaders: (id: number) => void;
}

/** For who writes announcements: who has read an important one, and changing or deleting it. */
function Tools({ item, canManage, onEdit, onReaders }: ToolsProps & { item: Announcement }) {
    const t = useT();

    if (!canManage) return null;

    const counts = item.readers ? { read: item.readers.read.length, total: item.readers.read.length + item.readers.unread.length } : null;

    return (
        <>
            {counts && (
                <button type="button" className="btn btn-secondary num" onClick={() => onReaders(item.id)} aria-label={t('announcements.readers_label', { ...counts, title: item.title })}>
                    {t('announcements.readers', counts)}
                </button>
            )}
            <button type="button" className="btn btn-secondary" onClick={() => onEdit(item.id)} aria-label={t('announcements.edit_label', { title: item.title })}>
                <PencilSimple weight="bold" size={18} aria-hidden />
                {t('announcements.edit')}
            </button>
        </>
    );
}

function Past({ page, tools }: { page: PastPage; tools: ToolsProps }) {
    const t = useT();

    return (
        <section aria-labelledby={PAST_ID}>
            <h2 id={PAST_ID} className="h2">
                {t('announcements.past_heading')}
            </h2>
            <ul className="rows m-0 mt-1 list-none p-0">
                {page.data.map((item) => (
                    <li key={item.id}>
                        <details className="group">
                            <summary className="flex min-h-11 cursor-pointer list-none items-start gap-2.5 py-3 [&::-webkit-details-marker]:hidden">
                                <CaretRight weight="bold" size={16} aria-hidden className="mt-1 flex-none text-muted group-open:rotate-90" />
                                <span className="min-w-0">
                                    <span className="flex flex-wrap items-baseline gap-x-2.5">
                                        <span className="min-w-0 font-semibold break-words">{item.title}</span>
                                        {item.important && <ImportantChip />}
                                    </span>
                                    <Meta item={item} showUntil={false} />
                                </span>
                            </summary>
                            <div className="pb-4 pl-[26px]">
                                <Details item={item} tools={tools} />
                            </div>
                        </details>
                    </li>
                ))}
            </ul>
            {page.last_page > 1 && (
                <nav aria-label={t('announcements.pagination.label')} className="mt-3 flex items-center justify-between gap-3">
                    <PageLink href={page.prev_page_url} direction="previous" />
                    <span className="num text-sm text-muted">{t('announcements.pagination.page', { current: page.current_page, last: page.last_page })}</span>
                    <PageLink href={page.next_page_url} direction="next" />
                </nav>
            )}
        </section>
    );
}

function PageLink({ href, direction }: { href: string | null; direction: 'previous' | 'next' }) {
    const t = useT();

    // A missing neighbour keeps its slot so the page number stays centered
    if (!href) return <span aria-hidden className="invisible min-w-11 sm:min-w-[140px]" />;

    return (
        <Link href={href} only={['past']} preserveScroll preserveState className="btn btn-secondary min-w-11 px-3 sm:min-w-[140px]" rel={direction === 'previous' ? 'prev' : 'next'}>
            {direction === 'previous' && <CaretLeft weight="bold" size={16} aria-hidden />}
            <span className="sr-only sm:not-sr-only">{t(`announcements.pagination.${direction}`)}</span>
            {direction === 'next' && <CaretRight weight="bold" size={16} aria-hidden />}
        </Link>
    );
}
