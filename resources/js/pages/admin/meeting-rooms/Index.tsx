import { Dialog } from '@/components/ui/Dialog';
import { TextAreaField, TextField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import type { StudioRoom } from '@/pages/studio/types';
import type { SharedProps } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus, Trash, WarningCircle, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';

type RoomKind = StudioRoom['kind'];

interface RoomRow {
    id: number;
    name: string;
    kind: RoomKind;
    url: string;
    is_active: boolean;
    service: string | null;
    url_allowed: boolean;
    schedules_count: number;
    /** Not over yet */
    upcoming_count: number;
}

interface PageProps {
    rooms: RoomRow[];
    domains: string[];
}

const KINDS: RoomKind[] = ['meeting', 'social'];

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
 * Ruang rapat (docs/24): the rooms on Digital Studio and in jadwal, and the domains a Masuk button may open. Calm
 * list rows like Jenis jadwal (DESIGN.md: data screens stay ENERGY 1).
 */
export default function MeetingRoomsIndex() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const [adding, setAdding] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    // The dialog reads the room from fresh props, so a save shows the server's result at once
    const editing = props.rooms.find((room) => room.id === editingId) ?? null;

    return (
        <AppShell title={t('rooms.admin.title')}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="h1">{t('rooms.admin.title')}</h1>
                    <p className="m-0 mt-1 max-w-[70ch] text-muted">{t('rooms.admin.lead')}</p>
                </div>
                <button type="button" className="btn btn-primary" onClick={() => setAdding(true)}>
                    <Plus weight="bold" size={18} aria-hidden />
                    {t('rooms.admin.add')}
                </button>
            </div>

            {props.rooms.length === 0 ? (
                <div className="card mt-6 px-5 py-5">
                    <p className="m-0 font-semibold">{t('rooms.admin.empty_title')}</p>
                    <p className="m-0 mt-1 max-w-[64ch] text-sm text-muted">{t('rooms.admin.empty_body')}</p>
                </div>
            ) : (
                <ul className="card m-0 mt-6 list-none divide-y divide-line p-0">
                    {props.rooms.map((room) => (
                        <li key={room.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                            <div className="min-w-[10rem] flex-1">
                                <p className="m-0 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                    <span className={`font-semibold break-words ${room.is_active ? '' : 'text-muted'}`}>{room.name}</span>
                                    {!room.is_active && <span className="chip">{t('rooms.admin.closed')}</span>}
                                </p>
                                <p className="num m-0 text-sm text-muted">
                                    {[t(`rooms.admin.kind.${room.kind}`), room.service, usedBy(room.schedules_count, t)].filter(Boolean).join(' · ')}
                                </p>
                                {!room.url_allowed && (
                                    <p className="error-text m-0 mt-0.5 flex items-start gap-1.5">
                                        <WarningCircle weight="bold" size={15} aria-hidden className="mt-0.5 flex-none" />
                                        {t('rooms.admin.blocked')}
                                    </p>
                                )}
                            </div>
                            <button type="button" className="btn btn-secondary ml-auto px-3.5" onClick={() => setEditingId(room.id)} aria-label={t('rooms.admin.edit_label', { name: room.name })}>
                                {t('rooms.admin.edit')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <DomainsForm domains={props.domains} />

            <CreateRoomDialog open={adding} onClose={() => setAdding(false)} />
            <EditRoomDialog room={editing} onClose={() => setEditingId(null)} />
        </AppShell>
    );
}

function usedBy(count: number, t: ReturnType<typeof useT>): string {
    return count > 0 ? t('rooms.admin.used_by', { count }) : t('rooms.admin.unused');
}

/** Mounted again after a save, so the box shows the domains as the server wrote them down. */
function DomainsForm({ domains }: { domains: string[] }) {
    const t = useT();
    const headingId = useId();
    const saved = domains.join('\n');

    return (
        <section className="mt-10 max-w-[560px]" aria-labelledby={headingId}>
            <h2 id={headingId} className="h2">
                {t('rooms.admin.domains.heading')}
            </h2>
            <p className="m-0 mt-1 text-sm text-muted">{t('rooms.admin.domains.lead')}</p>
            <DomainsBox key={saved} saved={saved} />
        </section>
    );
}

function DomainsBox({ saved }: { saved: string }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    const form = useForm({ domains: saved });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        form.put(route('admin.meeting-rooms.domains'), { preserveScroll: true, preserveState: true, ...failOptions(setFailed) });
    };

    return (
        <form onSubmit={submit} className="mt-4 flex flex-col items-start gap-4" noValidate>
            {failed && <Notice tone="danger">{t('rooms.admin.failed')}</Notice>}
            <TextAreaField
                className="w-full"
                label={t('rooms.admin.domains.label')}
                help={t('rooms.admin.domains.help')}
                rows={4}
                spellCheck={false}
                autoCapitalize="none"
                value={form.data.domains}
                onChange={(e) => form.setData('domains', e.target.value)}
                error={form.errors.domains}
            />
            <button type="submit" className="btn btn-secondary" disabled={form.processing || form.data.domains.trim() === saved}>
                {form.processing ? t('common.actions.saving') : t('rooms.admin.domains.save')}
            </button>
        </form>
    );
}

interface RoomFields {
    name: string;
    kind: RoomKind;
    url: string;
}

function Fields({ data, errors, onChange }: { data: RoomFields; errors: Partial<Record<keyof RoomFields, string>>; onChange: (key: keyof RoomFields, value: string) => void }) {
    const t = useT();
    const groupId = useId();

    return (
        <>
            <TextField
                data-autofocus
                label={t('rooms.admin.form.name')}
                help={t('rooms.admin.form.name_help')}
                autoComplete="off"
                required
                maxLength={60}
                value={data.name}
                onChange={(e) => onChange('name', e.target.value)}
                error={errors.name}
            />
            <fieldset className="m-0 border-0 p-0">
                <legend className="label p-0">{t('rooms.admin.form.kind')}</legend>
                {KINDS.map((kind) => (
                    <label key={kind} className="flex min-h-11 cursor-pointer items-start gap-3 py-1.5">
                        <input
                            type="radio"
                            name={groupId}
                            className="mt-0.5 size-5 flex-none accent-[var(--primary-bg)]"
                            checked={data.kind === kind}
                            onChange={() => onChange('kind', kind)}
                            aria-describedby={`${groupId}-${kind}`}
                        />
                        <span className="min-w-0">
                            <span className="block font-semibold">{t(`rooms.admin.kind.${kind}`)}</span>
                            <span id={`${groupId}-${kind}`} className="help block">
                                {t(`rooms.admin.form.kind_help.${kind}`)}
                            </span>
                        </span>
                    </label>
                ))}
            </fieldset>
            <TextField
                label={t('rooms.admin.form.url')}
                help={t('rooms.admin.form.url_help')}
                type="url"
                inputMode="url"
                autoComplete="off"
                spellCheck={false}
                required
                maxLength={500}
                value={data.url}
                onChange={(e) => onChange('url', e.target.value)}
                error={errors.url}
            />
        </>
    );
}

function CreateRoomDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={open} onClose={onClose} labelledBy={titleId} width="max-w-[520px]" closeOnBackdrop={false}>
            {open && <CreateRoomForm titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function CreateRoomForm({ titleId, onClose }: { titleId: string; onClose: () => void }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    const form = useForm<RoomFields>({ name: '', kind: 'meeting', url: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        form.post(route('admin.meeting-rooms.store'), { preserveScroll: true, onSuccess: onClose, ...failOptions(setFailed) });
    };

    return (
        <form onSubmit={submit} noValidate>
            <header className="flex items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                <h2 id={titleId} className="h2">
                    {t('rooms.admin.form.create_title')}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="flex flex-col gap-4 px-5 py-5 sm:px-6">
                {failed && <Notice tone="danger">{t('rooms.admin.failed')}</Notice>}
                <Fields data={form.data} errors={form.errors} onChange={(key, value) => form.setData({ ...form.data, [key]: value })} />
            </div>
            <footer className="flex flex-wrap justify-end gap-2.5 border-t border-line px-5 py-3.5 sm:px-6">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.cancel')}
                </button>
                <button type="submit" className="btn btn-primary" disabled={form.processing}>
                    {form.processing ? t('common.actions.saving') : t('rooms.admin.form.submit_create')}
                </button>
            </footer>
        </form>
    );
}

function EditRoomDialog({ room, onClose }: { room: RoomRow | null; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={room !== null} onClose={onClose} labelledBy={titleId} width="max-w-[520px]" closeOnBackdrop={false}>
            {room && <EditRoomPanel key={room.id} room={room} titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

/** Change the room, close or open it, and delete it. A room in use cannot be deleted; the panel offers closing it. */
function EditRoomPanel({ room, titleId, onClose }: { room: RoomRow; titleId: string; onClose: () => void }) {
    const t = useT();
    const [failed, setFailed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const form = useForm<RoomFields>({ name: room.name, kind: room.kind, url: room.url });
    const used = room.schedules_count > 0;
    const unchanged = form.data.name.trim() === room.name && form.data.kind === room.kind && form.data.url.trim() === room.url;

    const save = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        form.put(route('admin.meeting-rooms.update', room.id), { preserveScroll: true, preserveState: true, ...failOptions(setFailed) });
    };

    const toggle = () => {
        if (room.is_active && room.upcoming_count > 0 && !window.confirm(t('rooms.admin.status.close_confirm', { count: room.upcoming_count, name: room.name }))) return;
        setFailed(false);
        router.put(
            route('admin.meeting-rooms.update', room.id),
            { name: room.name, kind: room.kind, url: room.url, is_active: !room.is_active },
            { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), ...failOptions(setFailed) },
        );
    };

    const remove = () => {
        if (!window.confirm(t('rooms.admin.delete.confirm', { name: room.name }))) return;
        setFailed(false);
        setDeleteError(null);
        router.delete(route('admin.meeting-rooms.destroy', room.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: onClose,
            onError: (errors) => setDeleteError(errors.room ?? null),
            ...failOptions(setFailed),
        });
    };

    return (
        <div className="flex flex-col">
            <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                <div className="min-w-0">
                    <h2 id={titleId} className="h2 break-words">
                        {t('rooms.admin.form.edit_title')}
                    </h2>
                    <p className="num m-0 mt-1 text-sm break-words text-muted">
                        {room.name} · {usedBy(room.schedules_count, t)}
                    </p>
                </div>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>

            <div className="flex flex-col gap-6 px-5 py-5 sm:px-7">
                {failed && <Notice tone="danger">{t('rooms.admin.failed')}</Notice>}

                <form onSubmit={save} className="flex flex-col gap-4" noValidate>
                    <Fields data={form.data} errors={form.errors} onChange={(key, value) => form.setData({ ...form.data, [key]: value })} />
                    <div>
                        <button type="submit" className="btn btn-primary" disabled={form.processing || unchanged}>
                            {form.processing ? t('common.actions.saving') : t('rooms.admin.form.submit_edit')}
                        </button>
                    </div>
                </form>

                <section className="border-t border-line pt-5" aria-labelledby={`${titleId}-status`}>
                    <h3 id={`${titleId}-status`} className="m-0 text-base font-semibold">
                        {t('rooms.admin.status.heading')}
                    </h3>
                    <p className="m-0 mt-1 text-sm">{t(!room.is_active ? 'rooms.admin.status.closed_body' : room.url_allowed ? 'rooms.admin.status.active_body' : 'rooms.admin.blocked')}</p>
                    <button type="button" className="btn btn-secondary mt-3" onClick={toggle} disabled={busy}>
                        {room.is_active ? t('rooms.admin.status.close') : t('rooms.admin.status.open')}
                    </button>
                </section>

                <section className="border-t border-line pt-5" aria-labelledby={`${titleId}-delete`}>
                    <h3 id={`${titleId}-delete`} className="m-0 text-base font-semibold">
                        {t('rooms.admin.delete.heading')}
                    </h3>
                    <p className="m-0 mt-1 text-sm">{used ? t('rooms.admin.delete.used_body', { count: room.schedules_count }) : t('rooms.admin.delete.body')}</p>
                    {deleteError && (
                        <Notice tone="danger" className="mt-3">
                            {deleteError}
                        </Notice>
                    )}
                    {!used && (
                        <button type="button" className="btn btn-danger mt-3" onClick={remove} disabled={busy}>
                            <Trash weight="bold" size={18} aria-hidden />
                            {t('rooms.admin.delete.button')}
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
