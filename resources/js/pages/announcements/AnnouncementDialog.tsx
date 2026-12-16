import { Dialog } from '@/components/ui/Dialog';
import { TextAreaField, TextField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import { useT } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { Trash, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';
import type { Announcement } from './types';

/** A new one leaves the current list by itself after two weeks, unless the writer picks another day or none. */
const DEFAULT_DAYS = 14;

interface Props {
    /** `new` writes one, an announcement changes it, null keeps the dialog closed */
    editing: Announcement | 'new' | null;
    today: string;
    bodyMax: number;
    onClose: () => void;
}

export function AnnouncementDialog({ editing, today, bodyMax, onClose }: Props) {
    const titleId = useId();

    return (
        <Dialog open={editing !== null} onClose={onClose} labelledBy={titleId} closeOnBackdrop={false}>
            {editing !== null && <Form item={editing === 'new' ? null : editing} today={today} bodyMax={bodyMax} titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function addDays(date: string, days: number): string {
    const [y, m, d] = date.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10);
}

function Form({ item, today, bodyMax, titleId, onClose }: { item: Announcement | null; today: string; bodyMax: number; titleId: string; onClose: () => void }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const form = useForm({
        title: item?.title ?? '',
        body: item?.body ?? '',
        important: item?.important ?? false,
        expires_on: item ? (item.expires_on ?? '') : addDays(today, DEFAULT_DAYS),
        ask_again: false,
    });
    const fail = () => {
        setFailed(true);
        return false;
    };
    const visit = { preserveScroll: true, preserveState: true, onSuccess: onClose, onHttpException: fail, onNetworkError: fail };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        if (item) form.put(route('announcements.update', item.id), visit);
        else form.post(route('announcements.store'), visit);
    };

    const remove = () => {
        if (!item || !window.confirm(t('announcements.form.delete_confirm', { title: item.title }))) return;
        setFailed(false);
        router.delete(route('announcements.destroy', item.id), { ...visit, onStart: () => setDeleting(true), onFinish: () => setDeleting(false) });
    };

    return (
        <form onSubmit={submit} noValidate>
            <header className="flex items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                <h2 id={titleId} className="h2">
                    {t(item ? 'announcements.form.edit_title' : 'announcements.form.create_title')}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('announcements.form.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>

            <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                {failed && <Notice tone="danger">{t('announcements.form.failed')}</Notice>}
                <TextField
                    data-autofocus
                    label={t('announcements.form.title')}
                    placeholder={t('announcements.form.title_placeholder')}
                    required
                    maxLength={120}
                    autoComplete="off"
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                    error={form.errors.title}
                />
                <TextAreaField
                    label={t('announcements.form.body')}
                    help={t('announcements.form.body_help', { max: bodyMax })}
                    required
                    rows={7}
                    maxLength={bodyMax}
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                    error={form.errors.body}
                />
                <TextField
                    label={t('announcements.form.expires_on')}
                    help={t('announcements.form.expires_on_help')}
                    type="date"
                    min={today}
                    value={form.data.expires_on}
                    onChange={(e) => form.setData('expires_on', e.target.value)}
                    error={form.errors.expires_on}
                />
                <Check checked={form.data.important} onChange={(value) => form.setData('important', value)} label={t('announcements.form.important')} help={t('announcements.form.important_help')} />
                {item?.important && form.data.important && (
                    <Check checked={form.data.ask_again} onChange={(value) => form.setData('ask_again', value)} label={t('announcements.form.ask_again')} help={t('announcements.form.ask_again_help')} />
                )}
            </div>

            <footer className="flex flex-wrap items-center justify-between gap-2.5 border-t border-line px-5 py-3.5 sm:px-7">
                {item ? (
                    <button type="button" className="btn btn-quiet" onClick={remove} disabled={deleting || form.processing}>
                        <Trash weight="bold" size={18} aria-hidden />
                        {t('announcements.form.delete')}
                    </button>
                ) : (
                    <span />
                )}
                <div className="flex flex-wrap justify-end gap-2.5">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>
                        {t('common.actions.cancel')}
                    </button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || deleting}>
                        {form.processing ? t(item ? 'common.actions.saving' : 'announcements.form.publishing') : t(item ? 'announcements.form.submit_edit' : 'announcements.form.submit_create')}
                    </button>
                </div>
            </footer>
        </form>
    );
}

function Check({ checked, onChange, label, help }: { checked: boolean; onChange: (value: boolean) => void; label: string; help: string }) {
    const id = useId();

    return (
        <label htmlFor={id} className="flex min-h-11 cursor-pointer items-start gap-3 py-1">
            <input id={id} type="checkbox" className="mt-0.5 size-5 flex-none accent-[var(--primary-bg)]" checked={checked} onChange={(e) => onChange(e.target.checked)} aria-describedby={`${id}-help`} />
            <span className="min-w-0">
                <span className="block font-semibold">{label}</span>
                <span id={`${id}-help`} className="help block">
                    {help}
                </span>
            </span>
        </label>
    );
}
