import { Dialog } from '@/components/ui/Dialog';
import { TextAreaField } from '@/components/ui/Field';
import AppShell from '@/layouts/AppShell';
import { useLocale, useT } from '@/lib/i18n';
import { useListVisit } from '@/pages/admin/people/useListVisit';
import type { SharedProps } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowCounterClockwise, CaretLeft, CaretRight, DownloadSimple, FilePdf, MagnifyingGlass, Plus, Prohibit, QrCode, X } from '@phosphor-icons/react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import { DocumentTabs, formatDocDate, formatDocMoment, type IssuedDocument, recipientLabel, StatusChip } from './shared';

interface Filters {
    q: string;
    template: number | null;
    status: '' | 'issued' | 'revoked';
}

interface PageProps {
    documents: {
        data: IssuedDocument[];
        total: number;
        from: number | null;
        to: number | null;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    templates: { id: number; name: string }[];
    filters: Filters;
    /** Documents issued by the last submit, marked New so the issuer finds them. */
    highlight: number[];
}

function toQuery(filters: Filters) {
    const query: Record<string, string | number> = {};
    if (filters.q.trim() !== '') query.q = filters.q.trim();
    if (filters.template !== null) query.template = filters.template;
    if (filters.status !== '') query.status = filters.status;
    return query;
}

/** Dokumen > Terbitan (docs/20 section 2): every issued document, its PDF, its check page, and revoking. */
export default function DocumentsIndex() {
    const { props } = usePage<SharedProps & PageProps>();
    const { documents, templates, filters, highlight } = props;
    const t = useT();
    const locale = useLocale();
    const searchId = useId();
    const templateId = useId();
    const statusId = useId();
    const [query, setQuery] = useState(filters.q);
    const [revoking, setRevoking] = useState<IssuedDocument | null>(null);
    const list = useListVisit(new URL(route('documents.index'), window.location.origin).pathname);
    const debounce = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const apply = (next: Filters) => {
        window.clearTimeout(debounce.current);
        router.get(route('documents.index'), toQuery(next), { preserveState: true, preserveScroll: true, replace: true });
    };

    const onSearch = (value: string) => {
        setQuery(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => apply({ ...filters, q: value }), 350);
    };

    const filtered = filters.q !== '' || filters.template !== null || filters.status !== '';
    const issueButton = (
        <Link href={route('documents.create')} className="btn btn-primary">
            <Plus weight="bold" size={18} aria-hidden />
            {t('documents.index.issue')}
        </Link>
    );

    return (
        <AppShell title={t('documents.index.title')}>
            <DocumentTabs current="issued" />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <header className="max-w-[68ch]">
                    <h1 className="h1">{t('documents.index.title')}</h1>
                    <p className="m-0 mt-1.5 text-muted">{t('documents.index.lead')}</p>
                </header>
                {issueButton}
            </div>

            <form
                role="search"
                className="mt-[18px] mb-3.5 flex flex-col gap-2.5 sm:flex-row sm:flex-wrap"
                onSubmit={(event) => {
                    event.preventDefault();
                    apply({ ...filters, q: query });
                }}
            >
                <div className="relative sm:w-[300px]">
                    <label htmlFor={searchId} className="sr-only">
                        {t('documents.index.search_label')}
                    </label>
                    <MagnifyingGlass weight="bold" size={17} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted" aria-hidden />
                    <input
                        id={searchId}
                        type="search"
                        className="input pl-9"
                        placeholder={t('documents.index.search_placeholder')}
                        autoComplete="off"
                        spellCheck={false}
                        value={query}
                        onChange={(e) => onSearch(e.target.value)}
                    />
                </div>
                <div className="grid gap-2.5 min-[480px]:grid-cols-2 sm:flex">
                    <label htmlFor={templateId} className="sr-only">
                        {t('documents.index.template_label')}
                    </label>
                    <select
                        id={templateId}
                        className="input min-w-0 font-semibold sm:w-auto"
                        value={filters.template ?? ''}
                        onChange={(e) => apply({ ...filters, q: query, template: e.target.value === '' ? null : Number(e.target.value) })}
                    >
                        <option value="">{t('documents.index.template_all')}</option>
                        {templates.map((template) => (
                            <option key={template.id} value={template.id}>
                                {template.name}
                            </option>
                        ))}
                    </select>
                    <label htmlFor={statusId} className="sr-only">
                        {t('documents.index.status_label')}
                    </label>
                    <select id={statusId} className="input min-w-0 font-semibold sm:w-auto" value={filters.status} onChange={(e) => apply({ ...filters, q: query, status: e.target.value as Filters['status'] })}>
                        <option value="">{t('documents.index.status_all')}</option>
                        <option value="issued">{t('documents.status.issued')}</option>
                        <option value="revoked">{t('documents.status.revoked')}</option>
                    </select>
                </div>
            </form>

            <div aria-live="polite" className="mb-2.5 min-h-[22px] text-sm text-muted">
                {list.state === 'loading'
                    ? t('documents.index.loading')
                    : documents.total > 0 && documents.from !== null && documents.to !== null
                      ? t('documents.index.count', { from: documents.from, to: documents.to, total: documents.total })
                      : null}
            </div>

            {list.state === 'error' ? (
                <section className="card flex flex-col items-start gap-3 px-5 py-6" role="alert">
                    <h2 className="h2">{t('documents.index.error_title')}</h2>
                    <p className="m-0 text-muted">{t('documents.index.error_body')}</p>
                    <button type="button" className="btn btn-secondary" onClick={list.retry}>
                        <ArrowCounterClockwise weight="bold" size={18} aria-hidden />
                        {t('common.actions.retry')}
                    </button>
                </section>
            ) : documents.data.length === 0 ? (
                <section className="card flex flex-col items-start gap-3 px-5 py-6">
                    <h2 className="h2">{filtered ? t('documents.index.filtered_title') : t('documents.index.empty_title')}</h2>
                    <p className="m-0 max-w-[60ch] text-muted">{filtered ? t('documents.index.filtered_body') : t('documents.index.empty_body')}</p>
                    {filtered ? (
                        <button
                            type="button"
                            className="btn btn-secondary"
                            onClick={() => {
                                setQuery('');
                                apply({ q: '', template: null, status: '' });
                            }}
                        >
                            {t('documents.index.clear')}
                        </button>
                    ) : (
                        issueButton
                    )}
                </section>
            ) : (
                <div className={list.state === 'loading' ? 'opacity-60 transition-opacity' : 'transition-opacity'} aria-busy={list.state === 'loading'}>
                    <DocumentList documents={documents.data} highlight={highlight} locale={locale} onRevoke={setRevoking} />
                </div>
            )}

            {documents.last_page > 1 && list.state !== 'error' && (
                <nav aria-label={t('documents.index.pagination.label')} className="mt-4 flex items-center justify-between gap-3">
                    <PageLink href={documents.prev_page_url} direction="previous" />
                    <span className="num text-sm text-muted">{t('documents.index.pagination.page', { current: documents.current_page, last: documents.last_page })}</span>
                    <PageLink href={documents.next_page_url} direction="next" />
                </nav>
            )}

            <RevokeDialog document={revoking} onClose={() => setRevoking(null)} />
        </AppShell>
    );
}

function DocumentList({ documents, highlight, locale, onRevoke }: { documents: IssuedDocument[]; highlight: number[]; locale: string; onRevoke: (d: IssuedDocument) => void }) {
    const t = useT();
    const isNew = (d: IssuedDocument) => highlight.includes(d.id);

    const status = (d: IssuedDocument) => (
        <span className="flex flex-col items-start gap-0.5">
            <StatusChip status={d.status} t={t} />
            {d.revoked_at && <span className="text-[13px] text-muted">{t('documents.index.revoked_on', { date: formatDocMoment(d.revoked_at, locale) })}</span>}
        </span>
    );

    return (
        <>
            {/* Wide screens: a calm table. Phones: the same rows as a list, so nothing scrolls sideways. */}
            <div className="table-wrap hidden lg:block">
                <table className="table">
                    <thead>
                        <tr>
                            <th scope="col">{t('documents.index.columns.number')}</th>
                            <th scope="col">{t('documents.index.columns.document')}</th>
                            <th scope="col">{t('documents.index.columns.recipient')}</th>
                            <th scope="col">{t('documents.index.columns.date')}</th>
                            <th scope="col">{t('documents.index.columns.status')}</th>
                            <th scope="col">
                                <span className="sr-only">{t('documents.index.columns.actions')}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {documents.map((d) => (
                            <tr key={d.id} className={isNew(d) ? 'bg-[var(--selected)]' : undefined}>
                                <td>
                                    <span className="num font-semibold break-all">{d.number}</span>
                                    {isNew(d) && <span className="chip chip-info ml-2">{t('documents.index.new_badge')}</span>}
                                </td>
                                <td>{d.title}</td>
                                <td>
                                    <Recipient document={d} showSender />
                                </td>
                                <td className="whitespace-nowrap">
                                    {formatDocDate(d.issued_on, locale)}
                                    {d.issuer_name && <span className="block text-[13px] text-muted">{t('documents.index.issued_by', { name: d.issuer_name })}</span>}
                                </td>
                                <td>{status(d)}</td>
                                <td>
                                    <Actions document={d} onRevoke={onRevoke} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="card m-0 list-none divide-y divide-line p-0 lg:hidden">
                {documents.map((d) => (
                    <li key={d.id} className={`flex flex-col gap-2 px-4 py-3.5 ${isNew(d) ? 'bg-[var(--selected)]' : ''}`}>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="num font-semibold break-all">{d.number}</span>
                            {isNew(d) && <span className="chip chip-info">{t('documents.index.new_badge')}</span>}
                        </div>
                        <p className="m-0">
                            <span className="font-semibold">
                                <Recipient document={d} />
                            </span>
                            <span className="text-muted"> · {d.title}</span>
                        </p>
                        <p className="m-0 text-sm text-muted">{formatDocDate(d.issued_on, locale)}</p>
                        {status(d)}
                        <Actions document={d} onRevoke={onRevoke} />
                    </li>
                ))}
            </ul>
        </>
    );
}

/** The recipient, or for a letter for many people the first name and how many more; every name for screen readers. */
function Recipient({ document: d, showSender = false }: { document: IssuedDocument; showSender?: boolean }) {
    const t = useT();
    if (d.people.length <= 1) return <>{d.recipient?.name}</>;

    return (
        <>
            {recipientLabel(d, t)}
            <span className="sr-only">. {t('documents.index.people_all', { names: d.people.map((p) => p.name).join(', ') })}</span>
            {showSender && d.sender_institution && <span className="block text-[13px] break-words text-muted">{d.sender_institution}</span>}
        </>
    );
}

function Actions({ document: d, onRevoke }: { document: IssuedDocument; onRevoke: (d: IssuedDocument) => void }) {
    const t = useT();

    return (
        <div className="flex flex-wrap gap-2 lg:justify-end">
            <a href={d.pdf_url} target="_blank" rel="noopener" className="btn btn-secondary btn-sm min-h-11" aria-label={t('documents.index.open_pdf_label', { number: d.number })}>
                <FilePdf weight="bold" size={16} aria-hidden />
                {t('documents.index.open_pdf')}
            </a>
            <a href={`${d.pdf_url}?unduh=1`} className="btn btn-quiet btn-sm min-h-11" aria-label={t('documents.index.download_label', { number: d.number })}>
                <DownloadSimple weight="bold" size={16} aria-hidden />
                <span className="lg:sr-only xl:not-sr-only">{t('documents.index.download')}</span>
            </a>
            <a href={d.verify_url} target="_blank" rel="noopener" className="btn btn-quiet btn-sm min-h-11" aria-label={t('documents.index.verify_label', { number: d.number })}>
                <QrCode weight="bold" size={16} aria-hidden />
                <span className="lg:sr-only xl:not-sr-only">{t('documents.index.verify_page')}</span>
            </a>
            {d.status === 'issued' && (
                <button type="button" className="btn btn-quiet btn-sm min-h-11 text-danger" onClick={() => onRevoke(d)} aria-label={t('documents.index.revoke_label', { number: d.number })}>
                    <Prohibit weight="bold" size={16} aria-hidden />
                    {t('documents.index.revoke')}
                </button>
            )}
        </div>
    );
}

function RevokeDialog({ document: d, onClose }: { document: IssuedDocument | null; onClose: () => void }) {
    const t = useT();
    const titleId = useId();
    const form = useForm({ reason: '' });

    useEffect(() => {
        if (d) {
            form.reset();
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [d?.id]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!d) return;
        form.post(route('documents.revoke', d.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open={d !== null} onClose={onClose} labelledBy={titleId} closeOnBackdrop={false}>
            {d && (
                <form onSubmit={submit} className="flex flex-col">
                    <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                        <h2 id={titleId} className="h2 break-all">
                            {t('documents.revoke.title', { number: d.number })}
                        </h2>
                        <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                            <X weight="bold" size={18} aria-hidden />
                        </button>
                    </header>
                    <div className="flex flex-col gap-4 px-5 py-5 sm:px-7">
                        <p className="m-0">{t('documents.revoke.body')}</p>
                        <TextAreaField
                            data-autofocus
                            label={t('documents.revoke.reason')}
                            help={t('documents.revoke.reason_help')}
                            required
                            maxLength={300}
                            rows={3}
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            error={form.errors.reason}
                        />
                    </div>
                    <footer className="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-4 sm:px-7">
                        <button type="button" className="btn btn-secondary" onClick={onClose}>
                            {t('common.actions.cancel')}
                        </button>
                        <button type="submit" className="btn btn-danger" disabled={form.processing}>
                            {form.processing ? t('documents.revoke.confirming') : t('documents.revoke.confirm')}
                        </button>
                    </footer>
                </form>
            )}
        </Dialog>
    );
}

function PageLink({ href, direction }: { href: string | null; direction: 'previous' | 'next' }) {
    const t = useT();
    const label = t(`documents.index.pagination.${direction}`);
    const icon = direction === 'previous' ? <CaretLeft weight="bold" size={16} aria-hidden /> : <CaretRight weight="bold" size={16} aria-hidden />;

    if (!href) return <span aria-hidden className="invisible min-w-11 sm:min-w-[140px]" />;

    return (
        <Link href={href} preserveState className="btn btn-secondary min-w-11 px-3 sm:min-w-[140px]" rel={direction === 'previous' ? 'prev' : 'next'}>
            {direction === 'previous' && icon}
            <span className="sr-only sm:not-sr-only">{label}</span>
            {direction === 'next' && icon}
        </Link>
    );
}
