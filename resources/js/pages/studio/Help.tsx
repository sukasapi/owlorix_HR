import { Avatar } from '@/components/ui/Avatar';
import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextAreaField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import { formatDateTime, formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { HandHeart, HourglassMedium, WarningCircle, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';
import type { HelpRow, TaskRef } from './types';
import { useSend } from './useSend';

const BODY_MAX = 200;

/** A request can wait overnight, so one from yesterday shows its date too. */
function useSince() {
    const locale = useLocale();
    const studioDay = (value: Date) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(value);

    return (iso: string) => (studioDay(new Date(iso)) === studioDay(new Date()) ? formatTime(iso, locale) : formatDateTime(iso, locale));
}

/** Colleagues waiting for someone. Gold frame: the one part of this page that needs the viewer (DESIGN.md). */
export function AskingList({ rows }: { rows: HelpRow[] }) {
    const t = useT();
    const headingId = useId();

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="h2 flex items-center gap-2.5">
                {t('studio.help.asking_heading')}
                <span className="chip chip-pending num">{rows.length}</span>
            </h2>
            <ul className="m-0 mt-3 grid list-none gap-3 p-0 lg:grid-cols-2">
                {rows.map((row) => (
                    <Asking key={row.id} row={row} />
                ))}
            </ul>
        </section>
    );
}

function Asking({ row }: { row: HelpRow }) {
    const t = useT();
    const since = useSince();
    const take = useSend();

    return (
        <li className="flex min-w-0 flex-col gap-3 rounded-md border-2 border-gold bg-surface px-4 py-3.5 sm:flex-row sm:items-center">
            <div className="flex min-w-0 flex-1 items-start gap-3">
                <Avatar initials={row.person.initials} photoUrl={row.person.photo_url} className="h-10 w-10" />
                <div className="min-w-0 flex-1">
                    <p className="m-0 flex flex-wrap items-baseline gap-x-2">
                        <span className="font-semibold break-words">{row.person.name}</span>
                        <span className="num text-[13px] text-muted">{t('studio.help.since', { time: since(row.created_at) })}</span>
                    </p>
                    <p className="m-0 break-words">{row.body}</p>
                    <TaskLine task={row.task} />
                    {take.error && (
                        <p className="error-text m-0 mt-1 flex items-start gap-1.5" role="alert">
                            <WarningCircle weight="bold" size={15} aria-hidden className="mt-0.5 flex-none" />
                            {take.error}
                        </p>
                    )}
                </div>
            </div>
            <button
                type="button"
                className="btn btn-secondary flex-none self-start sm:self-center"
                disabled={take.busy}
                aria-label={t('studio.help.take_label', { name: row.person.name })}
                onClick={() => take.send('post', route('studio.help.take', row.id))}
            >
                <HandHeart weight="bold" size={18} aria-hidden />
                {take.busy ? t('studio.help.taking') : t('studio.help.take')}
            </button>
        </li>
    );
}

/** The person's own request, and the ones they took on. */
export function MyHelp({ own, helping }: { own: HelpRow | null; helping: HelpRow[] }) {
    const t = useT();
    const ownId = useId();
    const helpingId = useId();

    return (
        <>
            {own && (
                <section aria-labelledby={ownId}>
                    <h2 id={ownId} className="h2">
                        {t('studio.help.own_heading')}
                    </h2>
                    <p className={`chip mt-2 mb-0 whitespace-normal ${own.status === 'open' ? 'chip-pending' : 'chip-info'}`}>
                        {own.status === 'open' ? <HourglassMedium weight="bold" size={15} aria-hidden className="flex-none" /> : <HandHeart weight="bold" size={15} aria-hidden className="flex-none" />}
                        {own.status === 'open' ? t('studio.help.own_waiting') : t('studio.help.own_taken', { name: own.taken_by?.name ?? '' })}
                    </p>
                    <p className="m-0 mt-2 break-words">{own.body}</p>
                    <TaskLine task={own.task} />
                    <CloseButton id={own.id} label={t(own.status === 'open' ? 'studio.help.own_close' : 'studio.help.own_done')} />
                </section>
            )}
            {helping.length > 0 && (
                <section aria-labelledby={helpingId}>
                    <h2 id={helpingId} className="h2">
                        {t('studio.help.helping_heading')}
                    </h2>
                    <ul className="rows m-0 list-none p-0">
                        {helping.map((row) => (
                            <li key={row.id} className="py-2.5">
                                <p className="m-0 break-words">
                                    <span className="font-semibold">{row.person.name}</span>: {row.body}
                                </p>
                                <TaskLine task={row.task} />
                                <CloseButton id={row.id} label={t('studio.help.helping_done')} />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}

function CloseButton({ id, label }: { id: number; label: string }) {
    const t = useT();
    const close = useSend();

    return (
        <>
            <button type="button" className="btn btn-secondary btn-sm mt-2.5 min-h-11" disabled={close.busy} onClick={() => close.send('post', route('studio.help.resolve', id))}>
                {close.busy ? t('studio.help.closing') : label}
            </button>
            {close.error && (
                <p className="error-text m-0 mt-1.5" role="alert">
                    {close.error}
                </p>
            )}
        </>
    );
}

function TaskLine({ task }: { task: TaskRef | null }) {
    if (!task) return null;

    return (
        <p className="m-0 mt-0.5 text-sm">
            <Link href={route('tasks.show', task.id)} className="link break-words">
                {task.title}
            </Link>
            {task.project && <span className="text-muted">, {task.project}</span>}
        </p>
    );
}

export function AskDialog({ open, onClose, tasks, currentTaskId }: { open: boolean; onClose: () => void; tasks: TaskRef[]; currentTaskId: number | null }) {
    const titleId = useId();

    return (
        <Dialog open={open} onClose={onClose} labelledBy={titleId} width="max-w-[480px]" closeOnBackdrop={false}>
            <AskForm titleId={titleId} onClose={onClose} tasks={tasks} currentTaskId={currentTaskId} />
        </Dialog>
    );
}

function AskForm({ titleId, onClose, tasks, currentTaskId }: { titleId: string; onClose: () => void; tasks: TaskRef[]; currentTaskId: number | null }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    // The task whose timer runs is most likely what the question is about
    const form = useForm({ body: '', task_id: tasks.some((task) => task.id === currentTaskId) ? String(currentTaskId) : '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        const fail = () => {
            setFailed(true);
            return false;
        };
        form.post(route('studio.help.store'), { preserveScroll: true, preserveState: true, onSuccess: onClose, onHttpException: fail, onNetworkError: fail });
    };

    return (
        <form onSubmit={submit} noValidate>
            <header className="flex items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                <h2 id={titleId} className="h2">
                    {t('studio.help.dialog.title')}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('studio.help.dialog.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="flex flex-col gap-4 px-5 py-5 sm:px-6">
                <p className="m-0 text-sm">{t('studio.help.dialog.lead')}</p>
                {failed && <Notice tone="danger">{t('studio.errors.save_failed')}</Notice>}
                <TextAreaField
                    label={t('studio.help.dialog.body')}
                    help={t('studio.help.dialog.body_help', { max: BODY_MAX })}
                    placeholder={t('studio.help.dialog.body_placeholder')}
                    maxLength={BODY_MAX}
                    rows={3}
                    required
                    data-autofocus
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                    error={form.errors.body}
                />
                {tasks.length > 0 && (
                    <SelectField
                        label={t('studio.help.dialog.task')}
                        help={t('studio.help.dialog.task_help')}
                        value={form.data.task_id}
                        onChange={(e) => form.setData('task_id', e.target.value)}
                        error={form.errors.task_id}
                    >
                        <option value="">{t('studio.help.dialog.task_none')}</option>
                        {tasks.map((task) => (
                            <option key={task.id} value={task.id}>
                                {task.project ? `${task.title} (${task.project})` : task.title}
                            </option>
                        ))}
                    </SelectField>
                )}
            </div>
            <footer className="flex flex-wrap justify-end gap-2.5 border-t border-line px-5 py-3.5 sm:px-6">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('studio.help.dialog.cancel')}
                </button>
                <button type="submit" className="btn btn-primary" disabled={form.processing}>
                    {form.processing ? t('studio.help.dialog.submitting') : t('studio.help.dialog.submit')}
                </button>
            </footer>
        </form>
    );
}
