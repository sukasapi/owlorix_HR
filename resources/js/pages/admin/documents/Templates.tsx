import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextField } from '@/components/ui/Field';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import { DocumentTabs, type DocumentKind } from '@/pages/documents/shared';
import type { SharedProps } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy, FilePdf, PencilSimple, Plus, Power, WarningCircle, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';

interface TemplateRow {
    id: number;
    name: string;
    kind: DocumentKind;
    audience: 'intern' | 'any';
    paper: 'a4' | 'f4' | 'letter';
    orientation: 'portrait' | 'landscape';
    is_active: boolean;
    issued_count: number;
    signer_ready: boolean;
    one_for_all: boolean;
    updated_at: string | null;
}

/** Pengaturan > Dokumen > Template dokumen: the list; each template opens in the editor. */
export default function DocumentTemplates() {
    const { templates } = usePage<SharedProps & { templates: TemplateRow[] }>().props;
    const t = useT();
    const [creating, setCreating] = useState(false);
    const [busy, setBusy] = useState<number | null>(null);

    const post = (name: 'documents.templates.duplicate' | 'documents.templates.toggle', id: number) =>
        router.post(route(name, id), {}, { preserveScroll: true, onStart: () => setBusy(id), onFinish: () => setBusy(null) });

    return (
        <AppShell title={t('documents.templates.title')}>
            <DocumentTabs current="templates" />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <header className="max-w-[68ch]">
                    <h1 className="h1">{t('documents.templates.title')}</h1>
                    <p className="m-0 mt-1.5 text-muted">{t('documents.templates.lead')}</p>
                </header>
                <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}>
                    <Plus weight="bold" size={18} aria-hidden />
                    {t('documents.templates.create')}
                </button>
            </div>

            {templates.length === 0 ? (
                <section className="card mt-6 flex flex-col items-start gap-3 px-5 py-6">
                    <h2 className="h2">{t('documents.templates.empty_title')}</h2>
                    <p className="m-0 max-w-[60ch] text-muted">{t('documents.templates.empty_body')}</p>
                </section>
            ) : (
                <ul className="card rows mt-6 list-none p-0">
                    {templates.map((tpl) => (
                        <li key={tpl.id} className={`flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center ${tpl.is_active ? '' : 'bg-panel'}`}>
                            <div className="min-w-0 flex-1">
                                <p className="m-0 flex flex-wrap items-center gap-2">
                                    <Link href={route('documents.templates.edit', tpl.id)} className="font-semibold break-words text-ink hover:underline">
                                        {tpl.name}
                                    </Link>
                                    <span className={`chip ${tpl.is_active ? 'chip-ok' : 'chip-info'}`}>{tpl.is_active ? t('documents.templates.active') : t('documents.templates.inactive')}</span>
                                </p>
                                <p className="m-0 mt-0.5 text-sm text-muted">
                                    {t(`documents.kind.${tpl.kind}`)} · {t(`documents.audience.${tpl.audience}`)} · {t(`documents.paper.${tpl.paper}`)} {t(`documents.orientation.${tpl.orientation}`).toLowerCase()} ·{' '}
                                    {tpl.one_for_all && <>{t('documents.templates.one_for_all')} · </>}
                                    {t('documents.templates.issued_count', { count: tpl.issued_count })}
                                </p>
                                {!tpl.signer_ready && (
                                    <p className="m-0 mt-1 flex items-center gap-1.5 text-sm font-semibold text-gold-text">
                                        <WarningCircle weight="bold" size={15} aria-hidden />
                                        {t('documents.templates.signer_missing')}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Link href={route('documents.templates.edit', tpl.id)} className="btn btn-secondary btn-sm min-h-11" aria-label={t('documents.templates.edit_label', { name: tpl.name })}>
                                    <PencilSimple weight="bold" size={16} aria-hidden />
                                    {t('documents.templates.edit')}
                                </Link>
                                <a href={route('documents.templates.preview', tpl.id)} target="_blank" rel="noopener" className="btn btn-quiet btn-sm min-h-11" aria-label={t('documents.templates.preview_label', { name: tpl.name })}>
                                    <FilePdf weight="bold" size={16} aria-hidden />
                                    {t('documents.templates.preview')}
                                </a>
                                <button
                                    type="button"
                                    className="btn btn-quiet btn-sm min-h-11"
                                    disabled={busy === tpl.id}
                                    onClick={() => post('documents.templates.duplicate', tpl.id)}
                                    aria-label={t('documents.templates.duplicate_label', { name: tpl.name })}
                                >
                                    <Copy weight="bold" size={16} aria-hidden />
                                    {t('documents.templates.duplicate')}
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-quiet btn-sm min-h-11"
                                    disabled={busy === tpl.id}
                                    onClick={() => post('documents.templates.toggle', tpl.id)}
                                    aria-label={t('documents.templates.toggle_label', { action: tpl.is_active ? t('documents.templates.turn_off') : t('documents.templates.turn_on'), name: tpl.name })}
                                >
                                    <Power weight="bold" size={16} aria-hidden />
                                    {tpl.is_active ? t('documents.templates.turn_off') : t('documents.templates.turn_on')}
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <CreateDialog open={creating} onClose={() => setCreating(false)} />
        </AppShell>
    );
}

function CreateDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={open} onClose={onClose} labelledBy={titleId} closeOnBackdrop={false}>
            {open && <CreateForm titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function CreateForm({ titleId, onClose }: { titleId: string; onClose: () => void }) {
    const t = useT();
    const form = useForm({ name: '', kind: 'letter', audience: 'intern', paper: 'a4', orientation: 'portrait' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('documents.templates.store'));
    };

    return (
        <form onSubmit={submit} className="flex flex-col">
            <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                <h2 id={titleId} className="h2">
                    {t('documents.templates.form.title')}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="grid gap-[18px] px-5 py-5 sm:grid-cols-2 sm:px-7">
                <TextField
                    data-autofocus
                    className="sm:col-span-2"
                    label={t('documents.templates.form.name')}
                    help={t('documents.templates.form.name_help')}
                    required
                    maxLength={120}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    error={form.errors.name}
                />
                <SelectField label={t('documents.templates.form.kind')} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)} error={form.errors.kind}>
                    {(['certificate', 'letter', 'form'] as const).map((kind) => (
                        <option key={kind} value={kind}>
                            {t(`documents.kind.${kind}`)}
                        </option>
                    ))}
                </SelectField>
                <SelectField
                    label={t('documents.templates.form.audience')}
                    help={t('documents.templates.form.audience_help')}
                    value={form.data.audience}
                    onChange={(e) => form.setData('audience', e.target.value)}
                    error={form.errors.audience}
                >
                    {(['intern', 'any'] as const).map((audience) => (
                        <option key={audience} value={audience}>
                            {t(`documents.audience.${audience}`)}
                        </option>
                    ))}
                </SelectField>
                <SelectField label={t('documents.templates.form.paper')} value={form.data.paper} onChange={(e) => form.setData('paper', e.target.value)} error={form.errors.paper}>
                    {(['a4', 'f4', 'letter'] as const).map((paper) => (
                        <option key={paper} value={paper}>
                            {t(`documents.paper.${paper}`)}
                        </option>
                    ))}
                </SelectField>
                <SelectField label={t('documents.templates.form.orientation')} value={form.data.orientation} onChange={(e) => form.setData('orientation', e.target.value)} error={form.errors.orientation}>
                    {(['portrait', 'landscape'] as const).map((o) => (
                        <option key={o} value={o}>
                            {t(`documents.orientation.${o}`)}
                        </option>
                    ))}
                </SelectField>
            </div>
            <footer className="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-4 sm:px-7">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.cancel')}
                </button>
                <button type="submit" className="btn btn-primary" disabled={form.processing}>
                    {form.processing ? t('documents.templates.form.submitting') : t('documents.templates.form.submit')}
                </button>
            </footer>
        </form>
    );
}
