import { Card, CardBody } from '@/components/ui/Card';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { CaretLeft, CaretRight, CheckCircle, PencilSimple, Plus } from '@phosphor-icons/react';
import { type ReactNode, useState } from 'react';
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
 * Pengumuman (docs/23, docs/desainUI_v3). Focal point: the important ones this person still has to read, in the gold
 * card that means "needs you" (DESIGN.md). The rest sit in a plain card, and the ones that are over stay folded in the
 * last card. Who wrote one and when sits in its own column on a wide screen, under the title on a phone.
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
        <AppShell
            title={t('announcements.title')}
            header={{
                title: t('announcements.title'),
                line: (
                    <p className="num m-0">
                        {waiting.length > 0 && <strong>{t('announcements.line.waiting', { count: waiting.length })} </strong>}
                        {t('announcements.line.current', { count: others.length })}
                    </p>
                ),
                // Secondary: on this page the one primary button is Sudah saya baca
                actions: can_manage && (
                    <button type="button" className="btn btn-secondary w-full sm:w-auto" onClick={() => setEditing('new')}>
                        <Plus weight="bold" size={18} aria-hidden />
                        {t('announcements.write')}
                    </button>
                ),
            }}
        >
            <div className="flex flex-col gap-3 sm:gap-4">
                {waiting.length > 0 && (
                    <Card title={t('announcements.waiting_heading')} titleId={WAITING_ID} titleFocusable count={waiting.length} tone="need">
                        <ul className="card-rows">
                            {waiting.map((item, index) => (
                                <Item key={item.id} item={item}>
                                    <div className="mt-2.5 mb-4">
                                        <Body text={item.body} />
                                    </div>
                                    <div className="flex flex-wrap items-start gap-2.5">
                                        <ReadButton item={item} look={index === 0 ? 'primary' : 'secondary'} onRead={() => focusFirst(WAITING_ID, CURRENT_ID)} />
                                        <Tools item={item} {...tools} />
                                    </div>
                                </Item>
                            ))}
                        </ul>
                    </Card>
                )}

                <Card title={t('announcements.current_heading')} titleId={CURRENT_ID} titleFocusable count={others.length}>
                    {others.length === 0 ? (
                        <CardBody>
                            <p className="m-0 max-w-[60ch] text-muted">{t(`announcements.${emptyText}`)}</p>
                        </CardBody>
                    ) : (
                        <ul className="card-rows">
                            {others.map((item) => (
                                <Item key={item.id} item={item}>
                                    <div className="mt-2.5">
                                        <Details item={item} tools={tools} />
                                    </div>
                                </Item>
                            ))}
                        </ul>
                    )}
                </Card>

                {past.data.length > 0 && <Past page={past} tools={tools} />}
            </div>

            <AnnouncementDialog editing={editing === 'new' ? 'new' : find(editing)} today={today} bodyMax={body_max} onClose={() => setEditing(null)} />
            <ReadersDialog item={find(readersOf)} onClose={() => setReadersOf(null)} />
        </AppShell>
    );
}

/**
 * One announcement row: the title, then its text and buttons below it. The facts (who, when, until when) go under the
 * title on a phone and into a right-hand column from a medium screen up.
 */
function Item({ item, children }: { item: Announcement; children: ReactNode }) {
    return (
        <li id={`pengumuman-${item.id}`} className="card-row grid scroll-mt-20 md:grid-cols-[minmax(0,1fr)_200px] md:gap-x-8">
            <h3 className="m-0 flex flex-wrap items-baseline gap-x-2.5 gap-y-1 text-[17px] leading-snug font-bold text-heading md:col-start-1 md:row-start-1">
                <span className="min-w-0 break-words">{item.title}</span>
                {item.important && <ImportantChip />}
            </h3>
            <div className="md:col-start-2 md:row-span-2 md:row-start-1 md:pt-0.5">
                <Meta item={item} stacked />
            </div>
            <div className="min-w-0 md:col-start-1 md:row-start-2">{children}</div>
        </li>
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
        <Card title={t('announcements.past_heading')} titleId={PAST_ID}>
            <ul className="card-rows">
                {page.data.map((item) => (
                    <li key={item.id}>
                        <details className="group">
                            <summary className="card-row flex min-h-11 cursor-pointer list-none items-start gap-2.5 hover:bg-band focus-visible:outline-offset-[-2px] [&::-webkit-details-marker]:hidden">
                                <CaretRight weight="bold" size={16} aria-hidden className="mt-1 flex-none text-muted group-open:rotate-90" />
                                <span className="min-w-0">
                                    <span className="flex flex-wrap items-baseline gap-x-2.5">
                                        <span className="min-w-0 font-semibold break-words">{item.title}</span>
                                        {item.important && <ImportantChip />}
                                    </span>
                                    <Meta item={item} showUntil={false} />
                                </span>
                            </summary>
                            <div className="px-4 pb-4 pl-[42px] sm:px-5 sm:pl-[46px]">
                                <Details item={item} tools={tools} />
                            </div>
                        </details>
                    </li>
                ))}
            </ul>
            {page.last_page > 1 && (
                <nav aria-label={t('announcements.pagination.label')} className="card-foot flex items-center justify-between gap-3">
                    <PageLink href={page.prev_page_url} direction="previous" />
                    <span className="num text-sm text-muted">{t('announcements.pagination.page', { current: page.current_page, last: page.last_page })}</span>
                    <PageLink href={page.next_page_url} direction="next" />
                </nav>
            )}
        </Card>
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
