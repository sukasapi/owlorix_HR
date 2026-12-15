import { Dialog } from '@/components/ui/Dialog';
import { TextField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import type { ScheduleType } from '@/pages/schedules/types';
import type { SharedProps } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { CalendarBlank, Clock, Plus, Trash, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';

interface TypeRow extends ScheduleType {
    schedules_count: number;
}

interface PageProps {
    types: TypeRow[];
}

const failOptions = (setFailed: (value: boolean) => void) => ({
    onHttpException: () => {
        setFailed(true);
        return false;
    },
    onNetworkError: () => {
        setFailed(true);
        return false;
    },
});

/**
 * Jenis jadwal (docs/21): the kinds Project Managers and Directors pick from, and for each whether it has a time and
 * whether it may span days. Calm list rows like Pipeline produksi (DESIGN.md: data screens stay ENERGY 1).
 */
export default function ScheduleTypesIndex() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const [adding, setAdding] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    // The dialog reads the kind from fresh props, so a save shows the server's result at once
    const editing = props.types.find((type) => type.id === editingId) ?? null;

    return (
        <AppShell title={t('schedules.types.title')}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="h1">{t('schedules.types.title')}</h1>
                    <p className="m-0 mt-1 max-w-[70ch] text-muted">{t('schedules.types.lead')}</p>
                </div>
                <button type="button" className="btn btn-primary" onClick={() => setAdding(true)}>
                    <Plus weight="bold" size={18} aria-hidden />
                    {t('schedules.types.add')}
                </button>
            </div>

            {props.types.length === 0 ? (
                <p className="card m-0 mt-6 px-5 py-4 text-sm text-muted">{t('schedules.types.empty')}</p>
            ) : (
                <ul className="card m-0 mt-6 list-none divide-y divide-line p-0">
                    {props.types.map((type) => (
                        <li key={type.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                            <div className="min-w-[10rem] flex-1">
                                <p className="m-0 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                    <span className={`font-semibold break-words ${type.is_active ? '' : 'text-muted'}`}>{type.name}</span>
                                    {!type.is_active && <span className="chip">{t('schedules.types.inactive')}</span>}
                                </p>
                                <p className="num m-0 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-sm text-muted">
                                    <span className="inline-flex items-center gap-1">
                                        <Clock weight="bold" size={14} aria-hidden />
                                        {type.uses_time ? t('schedules.types.uses_time') : t('schedules.types.no_time')}
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <CalendarBlank weight="bold" size={14} aria-hidden />
                                        {type.multi_day ? t('schedules.types.multi_day') : t('schedules.types.one_day')}
                                    </span>
                                    <span>{type.schedules_count > 0 ? t('schedules.types.used_by', { count: type.schedules_count }) : t('schedules.types.unused')}</span>
                                </p>
                            </div>
                            <button type="button" className="btn btn-secondary ml-auto px-3.5" onClick={() => setEditingId(type.id)} aria-label={t('schedules.types.edit_label', { name: type.name })}>
                                {t('schedules.types.edit')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <CreateTypeDialog open={adding} onClose={() => setAdding(false)} />
            <EditTypeDialog type={editing} onClose={() => setEditingId(null)} />
        </AppShell>
    );
}

function ShapeFields({
    usesTime,
    multiDay,
    onUsesTime,
    onMultiDay,
}: {
    usesTime: boolean;
    multiDay: boolean;
    onUsesTime: (value: boolean) => void;
    onMultiDay: (value: boolean) => void;
}) {
    const t = useT();

    return (
        <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
            <Check checked={usesTime} onChange={onUsesTime} label={t('schedules.types.form.uses_time')} help={t('schedules.types.form.uses_time_help')} />
            <Check checked={multiDay} onChange={onMultiDay} label={t('schedules.types.form.multi_day')} help={t('schedules.types.form.multi_day_help')} />
        </fieldset>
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

function CreateTypeDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={open} onClose={onClose} labelledBy={titleId} width="max-w-[480px]" closeOnBackdrop={false}>
            {open && <CreateTypeForm titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function CreateTypeForm({ titleId, onClose }: { titleId: string; onClose: () => void }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    const form = useForm({ name: '', uses_time: true, multi_day: false });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        form.post(route('admin.schedule-types.store'), { preserveScroll: true, onSuccess: onClose, ...failOptions(setFailed) });
    };

    return (
        <form onSubmit={submit} noValidate>
            <header className="flex items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                <h2 id={titleId} className="h2">
                    {t('schedules.types.form.create_title')}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="flex flex-col gap-4 px-5 py-5 sm:px-6">
                {failed && <Notice tone="danger">{t('schedules.types.failed')}</Notice>}
                <TextField
                    data-autofocus
                    label={t('schedules.types.form.name')}
                    help={t('schedules.types.form.name_help')}
                    autoComplete="off"
                    required
                    maxLength={60}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    error={form.errors.name}
                />
                <ShapeFields usesTime={form.data.uses_time} multiDay={form.data.multi_day} onUsesTime={(v) => form.setData('uses_time', v)} onMultiDay={(v) => form.setData('multi_day', v)} />
            </div>
            <footer className="flex flex-wrap justify-end gap-2.5 border-t border-line px-5 py-3.5 sm:px-6">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.cancel')}
                </button>
                <button type="submit" className="btn btn-primary" disabled={form.processing}>
                    {form.processing ? t('common.actions.saving') : t('schedules.types.form.submit_create')}
                </button>
            </footer>
        </form>
    );
}

function EditTypeDialog({ type, onClose }: { type: TypeRow | null; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={type !== null} onClose={onClose} labelledBy={titleId} width="max-w-[520px]" closeOnBackdrop={false}>
            {type && <EditTypePanel key={type.id} type={type} titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

/** Rename and reshape, offer or stop offering, and delete. A kind in use cannot be deleted; the panel offers switching it off. */
function EditTypePanel({ type, titleId, onClose }: { type: TypeRow; titleId: string; onClose: () => void }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const form = useForm({ name: type.name, uses_time: type.uses_time, multi_day: type.multi_day });
    const used = type.schedules_count > 0;
    const unchanged = form.data.name.trim() === type.name && form.data.uses_time === type.uses_time && form.data.multi_day === type.multi_day;

    const save = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        form.transform((data) => ({ ...data, is_active: type.is_active }));
        form.put(route('admin.schedule-types.update', type.id), { preserveScroll: true, preserveState: true, ...failOptions(setFailed) });
    };

    const toggle = () => {
        setFailed(false);
        router.put(
            route('admin.schedule-types.update', type.id),
            { name: type.name, uses_time: type.uses_time, multi_day: type.multi_day, is_active: !type.is_active },
            { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), ...failOptions(setFailed) },
        );
    };

    const remove = () => {
        if (!window.confirm(t('schedules.types.delete.confirm', { name: type.name }))) return;
        setFailed(false);
        setDeleteError(null);
        router.delete(route('admin.schedule-types.destroy', type.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: onClose,
            onError: (errors) => setDeleteError(errors.type ?? null),
            ...failOptions(setFailed),
        });
    };

    return (
        <div className="flex flex-col">
            <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                <div className="min-w-0">
                    <h2 id={titleId} className="h2 break-words">
                        {t('schedules.types.form.edit_title')}
                    </h2>
                    <p className="num m-0 mt-1 text-sm break-words text-muted">
                        {type.name} · {used ? t('schedules.types.used_by', { count: type.schedules_count }) : t('schedules.types.unused')}
                    </p>
                </div>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>

            <div className="flex flex-col gap-6 px-5 py-5 sm:px-7">
                {failed && <Notice tone="danger">{t('schedules.types.failed')}</Notice>}

                <form onSubmit={save} className="flex flex-col gap-4" noValidate>
                    <TextField
                        data-autofocus
                        label={t('schedules.types.form.name')}
                        autoComplete="off"
                        required
                        maxLength={60}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        error={form.errors.name}
                    />
                    <ShapeFields usesTime={form.data.uses_time} multiDay={form.data.multi_day} onUsesTime={(v) => form.setData('uses_time', v)} onMultiDay={(v) => form.setData('multi_day', v)} />
                    {used && <p className="help m-0">{t('schedules.types.form.shape_note')}</p>}
                    <div>
                        <button type="submit" className="btn btn-primary" disabled={form.processing || unchanged}>
                            {form.processing ? t('common.actions.saving') : t('schedules.types.form.submit_edit')}
                        </button>
                    </div>
                </form>

                <section className="border-t border-line pt-5" aria-labelledby={`${titleId}-status`}>
                    <h3 id={`${titleId}-status`} className="m-0 text-base font-semibold">
                        {t('schedules.types.status.heading')}
                    </h3>
                    <p className="m-0 mt-1 text-sm">{type.is_active ? t('schedules.types.status.active_body') : t('schedules.types.status.inactive_body')}</p>
                    <button type="button" className="btn btn-secondary mt-3" onClick={toggle} disabled={busy}>
                        {type.is_active ? t('schedules.types.status.deactivate') : t('schedules.types.status.activate')}
                    </button>
                </section>

                <section className="border-t border-line pt-5" aria-labelledby={`${titleId}-delete`}>
                    <h3 id={`${titleId}-delete`} className="m-0 text-base font-semibold">
                        {t('schedules.types.delete.heading')}
                    </h3>
                    <p className="m-0 mt-1 text-sm">{used ? t('schedules.types.delete.used_body', { count: type.schedules_count }) : t('schedules.types.delete.body')}</p>
                    {deleteError && (
                        <Notice tone="danger" className="mt-3">
                            {deleteError}
                        </Notice>
                    )}
                    {!used && (
                        <button type="button" className="btn btn-danger mt-3" onClick={remove} disabled={busy}>
                            <Trash weight="bold" size={18} aria-hidden />
                            {t('schedules.types.delete.button')}
                        </button>
                    )}
                </section>
            </div>

            <footer className="flex justify-end border-t border-line px-5 py-3.5 sm:px-7">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.close')}
                </button>
            </footer>
        </div>
    );
}
