import { formatMinutes, formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { WarningCircle } from '@phosphor-icons/react';
import { type FormEvent, useEffect, useId, useState } from 'react';
import { STATUS_ICON } from './StatusLabel';
import type { StatusKey, StudioPerson } from './types';
import { useSend } from './useSend';

const KEYS: StatusKey[] = ['available', 'focus', 'meeting', 'break'];
const NOTE_MAX = 80;

/** The person's own status, on the one brow-cut panel of this page: it is the part they act on. */
export function OwnStatus({ me, focusMinutes }: { me: StudioPerson; focusMinutes: number[] }) {
    const t = useT();
    const headingId = useId();
    const status = me.status;

    return (
        <section className="brow px-5 pt-6 pb-5" aria-labelledby={headingId}>
            <h2 id={headingId} className="h2">
                {me.group === 'in' ? t('studio.mine.heading') : t(`studio.mine.out_heading.${me.group}`)}
            </h2>
            {status ? <Choices status={status} focusMinutes={focusMinutes} /> : <NotIn />}
        </section>
    );
}

function NotIn() {
    const t = useT();
    const canClockIn = (usePage<SharedProps>().props.auth?.permissions ?? []).includes('attendance.clock_in');

    return (
        <>
            <p className="m-0 mt-1.5 text-sm">{t('studio.mine.out_body')}</p>
            {canClockIn && (
                <Link href={route('my-day')} className="btn btn-secondary mt-4">
                    {t('studio.mine.open_my_day')}
                </Link>
            )}
        </>
    );
}

function Choices({ status, focusMinutes }: { status: NonNullable<StudioPerson['status']>; focusMinutes: number[] }) {
    const t = useT();
    const locale = useLocale();
    const lengthId = useId();
    const choice = useSend();
    const choose = (key: StatusKey, minutes?: number) => choice.send('put', route('studio.status'), minutes ? { status: key, minutes } : { status: key });

    return (
        <>
            <div className="mt-3.5 grid grid-cols-2 gap-2" role="group" aria-label={t('studio.mine.heading')}>
                {KEYS.map((key) => {
                    const StatusIcon = STATUS_ICON[key];
                    const chosen = status.key === key;
                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={chosen}
                            disabled={choice.busy}
                            onClick={() => !chosen && choose(key)}
                            className={`flex min-h-12 cursor-pointer items-center gap-2 rounded-sm border bg-surface px-3 text-left font-semibold disabled:cursor-wait disabled:opacity-60 ${chosen ? 'border-[var(--primary-bg)] ring-1 ring-[var(--primary-bg)]' : 'border-line-strong hover:border-muted'}`}
                        >
                            <StatusIcon weight={chosen ? 'fill' : 'bold'} size={18} aria-hidden className={chosen ? 'flex-none text-teal-text' : 'flex-none text-muted'} />
                            {t(`studio.status.${key}`)}
                        </button>
                    );
                })}
            </div>
            <p className="num m-0 mt-2.5 text-sm">
                {t(`studio.mine.hint.${status.key}`)}
                {status.until_at && ` ${t('studio.mine.until', { time: formatTime(status.until_at, locale) })}`}
            </p>
            {choice.error && <ErrorText>{choice.error}</ErrorText>}

            {status.key === 'focus' && (
                <div className="field mt-3">
                    <label htmlFor={lengthId} className="label">
                        {t('studio.mine.focus_length')}
                    </label>
                    {/* Always back on the first option: choosing counts from this moment, so no option stays chosen */}
                    <select id={lengthId} className="input" value="" disabled={choice.busy} onChange={(e) => choose('focus', Number(e.target.value))}>
                        <option value="" disabled>
                            {t('studio.mine.focus_change')}
                        </option>
                        {focusMinutes.map((minutes) => (
                            <option key={minutes} value={minutes}>
                                {t('studio.mine.focus_option', { length: formatMinutes(minutes, locale) })}
                            </option>
                        ))}
                    </select>
                </div>
            )}

            <NoteForm saved={status.note ?? ''} />
        </>
    );
}

function NoteForm({ saved }: { saved: string }) {
    const t = useT();
    const id = useId();
    const note = useSend();
    const [value, setValue] = useState(saved);
    const [done, setDone] = useState(false);

    // A new status clears the note on the server; the poll must not overwrite what is being typed
    useEffect(() => setValue(saved), [saved]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        note.send('put', route('studio.note'), { note: value }, () => setDone(true));
    };

    return (
        <form onSubmit={submit} className="field mt-4">
            <label htmlFor={id} className="label">
                {t('studio.mine.note')}
            </label>
            <div className="flex gap-2">
                <input
                    id={id}
                    className="input min-w-0"
                    maxLength={NOTE_MAX}
                    autoComplete="off"
                    placeholder={t('studio.mine.note_placeholder')}
                    aria-describedby={`${id}-help`}
                    value={value}
                    onChange={(e) => {
                        setValue(e.target.value);
                        setDone(false);
                    }}
                />
                <button type="submit" className="btn btn-secondary flex-none" disabled={note.busy || value.trim() === saved}>
                    {note.busy ? t('common.actions.saving') : t('studio.mine.note_save')}
                </button>
            </div>
            <p id={`${id}-help`} className="m-0 text-[13px]" aria-live="polite">
                {done && value.trim() === saved ? `${t('studio.mine.note_saved')} ` : ''}
                {t('studio.mine.note_help')}
            </p>
            {note.error && <ErrorText>{note.error}</ErrorText>}
        </form>
    );
}

function ErrorText({ children }: { children: string }) {
    return (
        <p className="error-text m-0 mt-1.5 flex items-start gap-1.5" role="alert">
            <WarningCircle weight="bold" size={15} aria-hidden className="mt-0.5 flex-none" />
            {children}
        </p>
    );
}
