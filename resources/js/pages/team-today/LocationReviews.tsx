import { TextAreaField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import { formatShortDate, formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { CheckCircle } from '@phosphor-icons/react';
import { type FormEvent, useRef, useState } from 'react';
import type { LocationReview } from './types';

const FIRST = 6;

/**
 * Browser shifts marked for where they were worked that nobody has looked at yet (docs/02 3.13). "Sudah ditinjau"
 * is one press; a note is optional, and the person reads it in their Riwayat.
 */
export function LocationReviews({ items }: { items: LocationReview[] }) {
    const t = useT();
    const [all, setAll] = useState(false);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const shown = all ? items : items.slice(0, FIRST);

    return (
        <section id="tempat-kerja" aria-labelledby="location-reviews-title" className="flex scroll-mt-24 flex-col gap-3">
            <div>
                <h2 id="location-reviews-title" ref={headingRef} tabIndex={-1} className="m-0 flex items-center gap-2.5 font-display text-lg font-[650] text-heading">
                    {t('team-today.location.title')}
                    <span className="chip chip-info num">{items.length}</span>
                </h2>
                <p className="m-0 mt-1 max-w-[72ch] text-sm text-muted">{t('team-today.location.lead')}</p>
            </div>
            <ul className="card rows m-0 list-none p-0">
                {shown.map((item) => (
                    // The row leaves the list once it is reviewed, so focus goes to the heading instead of the page top
                    <ReviewRow key={item.id} item={item} onDone={() => headingRef.current?.focus()} />
                ))}
            </ul>
            {items.length > FIRST && !all && (
                <button type="button" className="btn btn-secondary self-start" onClick={() => setAll(true)}>
                    {t('team-today.location.show_all', { count: items.length })}
                </button>
            )}
        </section>
    );
}

function ReviewRow({ item, onDone }: { item: LocationReview; onDone: () => void }) {
    const t = useT();
    const locale = useLocale();
    const [noting, setNoting] = useState(false);
    const [failed, setFailed] = useState(false);
    const form = useForm({ note: '' });
    const refusal = (form.errors as Record<string, string | undefined>).review;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        const fail = () => {
            setFailed(true);
            return false;
        };
        form.transform((data) => ({ note: data.note.trim() === '' ? null : data.note }));
        form.post(route('team.location-review', item.id), { preserveScroll: true, onSuccess: onDone, onHttpException: fail, onNetworkError: fail });
    };

    return (
        <li className="px-4 py-4 sm:px-5">
            <form onSubmit={submit} noValidate className="grid gap-x-6 gap-y-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                <div className="min-w-0">
                    <p className="m-0 font-semibold break-words">{item.name}</p>
                    <p className="num m-0 text-sm text-muted">
                        {formatShortDate(item.work_date, locale)},{' '}
                        {item.clock_out_at
                            ? t('team-today.location.range', { start: formatTime(item.clock_in_at, locale), end: formatTime(item.clock_out_at, locale) })
                            : t('team-today.location.running', { start: formatTime(item.clock_in_at, locale) })}
                    </p>
                    <p className="m-0 mt-1.5 text-sm font-semibold">{t(`common.place.flags.${item.flag}`)}</p>
                    <p className="m-0 max-w-[64ch] text-sm">{t(`team-today.location.explain.${item.flag}`)}</p>
                </div>
                <div className="flex flex-wrap items-start gap-2 sm:flex-col sm:items-stretch">
                    <button type="submit" className="btn btn-secondary btn-sm min-h-11" disabled={form.processing} aria-label={t('team-today.location.check_label', { name: item.name ?? '' })}>
                        <CheckCircle weight="bold" size={16} aria-hidden />
                        {form.processing ? t('common.actions.saving') : t('team-today.location.check')}
                    </button>
                    {!noting && (
                        <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => setNoting(true)} aria-label={t('team-today.location.add_note_label', { name: item.name ?? '' })}>
                            {t('team-today.location.add_note')}
                        </button>
                    )}
                </div>
                {noting && (
                    <TextAreaField
                        autoFocus
                        className="sm:col-span-2"
                        label={t('team-today.location.note')}
                        help={t('team-today.location.note_help', { name: item.name ?? '' })}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                        error={form.errors.note}
                        maxLength={500}
                        rows={2}
                    />
                )}
                {(refusal || failed) && (
                    <Notice tone="danger" className="sm:col-span-2">
                        {refusal ?? t('team-today.location.failed')}
                    </Notice>
                )}
            </form>
        </li>
    );
}
