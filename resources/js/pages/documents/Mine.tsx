import AppShell from '@/layouts/AppShell';
import { useLocale, useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';
import { usePage } from '@inertiajs/react';
import { DownloadSimple, FilePdf } from '@phosphor-icons/react';
import { formatDocDate, type IssuedDocument, StatusChip } from './shared';

/** Dokumen saya: what the studio issued to this person, while Pengaturan dokumen lets recipients download. */
export default function MyDocuments() {
    const { documents } = usePage<SharedProps & { documents: IssuedDocument[] }>().props;
    const t = useT();
    const locale = useLocale();

    return (
        <AppShell title={t('documents.mine.title')}>
            <header className="max-w-[68ch]">
                <h1 className="h1">{t('documents.mine.title')}</h1>
                <p className="m-0 mt-1.5 text-muted">{t('documents.mine.lead')}</p>
            </header>

            {documents.length === 0 ? (
                <section className="card mt-6 flex flex-col items-start gap-2 px-5 py-6">
                    <h2 className="h2">{t('documents.mine.empty_title')}</h2>
                    <p className="m-0 text-muted">{t('documents.mine.empty_body')}</p>
                </section>
            ) : (
                <ul className="card rows mt-6 list-none p-0">
                    {documents.map((d) => (
                        <li key={d.id} className="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                            <div className="min-w-0 flex-1">
                                <p className="m-0 font-semibold">{d.title}</p>
                                <p className="num m-0 text-sm break-all text-muted">{t('documents.mine.number', { number: d.number })}</p>
                                <p className="m-0 mt-1 flex flex-wrap items-center gap-2 text-sm">
                                    {formatDocDate(d.issued_on, locale)}
                                    <StatusChip status={d.status} t={t} />
                                </p>
                                {d.status === 'revoked' && <p className="m-0 mt-1 text-sm text-muted">{t('documents.mine.revoked_note')}</p>}
                            </div>
                            {d.status === 'issued' && (
                                <div className="flex flex-wrap gap-2">
                                    <a href={d.pdf_url} target="_blank" rel="noopener" className="btn btn-secondary btn-sm min-h-11" aria-label={t('documents.index.open_pdf_label', { number: d.number })}>
                                        <FilePdf weight="bold" size={16} aria-hidden />
                                        {t('documents.index.open_pdf')}
                                    </a>
                                    <a href={`${d.pdf_url}?unduh=1`} className="btn btn-quiet btn-sm min-h-11" aria-label={t('documents.index.download_label', { number: d.number })}>
                                        <DownloadSimple weight="bold" size={16} aria-hidden />
                                        {t('documents.index.download')}
                                    </a>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </AppShell>
    );
}
