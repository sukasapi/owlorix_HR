import { formatDateTime, formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { useSend } from '@/pages/studio/useSend';
import { CheckCircle, Megaphone, WarningCircle } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import type { Announcement } from './types';

const URL_PATTERN = /https?:\/\/[^\s<>"]+/g;

/** Announcement text with its line breaks. Only http and https addresses become links. */
export function Body({ text }: { text: string }) {
    const parts: ReactNode[] = [];
    let end = 0;

    for (const match of text.matchAll(URL_PATTERN)) {
        // A full stop or bracket after an address belongs to the sentence
        const url = match[0].replace(/[.,;:!?)\]]+$/, '');
        parts.push(
            text.slice(end, match.index),
            <a key={match.index} href={url} target="_blank" rel="noopener noreferrer" className="link">
                {url}
            </a>,
        );
        end = match.index + url.length;
    }
    parts.push(text.slice(end));

    return <p className="m-0 max-w-[72ch] [overflow-wrap:anywhere] whitespace-pre-line">{parts}</p>;
}

export function ImportantChip() {
    const t = useT();

    return (
        <span className="chip chip-info">
            <Megaphone weight="bold" size={14} aria-hidden />
            {t('announcements.important')}
        </span>
    );
}

/** The year shows only when it is not this year, for past announcements. */
export function usePublished() {
    const locale = useLocale();
    const year = (value: Date) => new Intl.DateTimeFormat('en', { year: 'numeric', timeZone: 'Asia/Jakarta' }).format(value);

    return (iso: string) => {
        const at = year(new Date(iso));
        return at === year(new Date()) ? formatDateTime(iso, locale) : `${formatDateTime(iso, locale)} (${at})`;
    };
}

/**
 * Who wrote it and when, with the last day while it is current: each fact on its own, never joined by dots. `stacked`
 * puts them under each other from a medium screen up, for the right-hand column of the Pengumuman page.
 */
export function Meta({ item, showUntil = true, stacked = false }: { item: Announcement; showUntil?: boolean; stacked?: boolean }) {
    const t = useT();
    const locale = useLocale();
    const published = usePublished();
    const parts = [
        item.by && t('announcements.from', { name: item.by }),
        published(item.published_at),
        item.edited_at && t('announcements.edited', { time: published(item.edited_at) }),
        showUntil && item.expires_on && t('announcements.until', { date: formatShortDate(item.expires_on, locale) }),
    ].filter(Boolean);

    return (
        <span className={`num mt-0.5 flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-muted ${stacked ? 'md:mt-0 md:flex-col md:gap-1' : ''}`}>
            {parts.map((part) => (
                <span key={String(part)}>{part}</span>
            ))}
        </span>
    );
}

/** "Sudah saya baca". The button goes away once it worked, so the caller says where focus goes. */
/** `secondary` where the screen already has its one primary button (DESIGN.md), such as a second one waiting. */
export function ReadButton({ item, onRead, look = 'primary' }: { item: Announcement; onRead: () => void; look?: 'primary' | 'secondary' }) {
    const t = useT();
    const mark = useSend();

    return (
        <div className="flex flex-col items-start gap-1.5">
            <button
                type="button"
                className={`btn ${look === 'primary' ? 'btn-primary' : 'btn-secondary'}`}
                disabled={mark.busy}
                aria-label={t('announcements.read_label', { title: item.title })}
                onClick={() => mark.send('post', route('announcements.read', item.id), { revision: item.revision }, onRead)}
            >
                <CheckCircle weight="bold" size={18} aria-hidden />
                {mark.busy ? t('announcements.reading') : t('announcements.read')}
            </button>
            {mark.error && (
                <p className="error-text m-0 flex items-start gap-1.5" role="alert">
                    <WarningCircle weight="bold" size={15} aria-hidden className="mt-0.5 flex-none" />
                    {mark.error}
                </p>
            )}
        </div>
    );
}

/** Moves focus to the first of these headings that is on the page, after the button that had it is gone. */
export function focusFirst(...ids: string[]) {
    requestAnimationFrame(() => {
        ids.map((id) => document.getElementById(id))
            .find((element) => element !== null)
            ?.focus();
    });
}
