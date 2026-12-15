import { useLocale, useT } from '@/lib/i18n';
import { useThemeSync } from '@/lib/theme';
import type { SharedProps } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { CheckCircle, Prohibit, Question } from '@phosphor-icons/react';
import { formatDocDate, formatDocMoment, type DocumentStatus } from './shared';

interface PageProps {
    studio: string;
    document: {
        title: string;
        number: string;
        recipient: string | null;
        /** A letter for many people: every name it lists, and where they came from */
        people: string[];
        sender: string | null;
        period: string;
        issued_on: string;
        status: DocumentStatus;
        revoked_at: string | null;
    } | null;
}

/**
 * The public page behind the QR code (docs/20 section 7). No menu and no sign-in: a university checks one document
 * and leaves. The answer comes first, in words and with an icon, then what the document says.
 */
export default function VerifyDocument() {
    useThemeSync();
    const { props } = usePage<SharedProps & PageProps>();
    const { document: doc, studio } = props;
    const brand = props.app.brand;
    const t = useT();
    const locale = useLocale();
    const valid = doc?.status === 'issued';

    const verdict = !doc
        ? { icon: Question, tone: 'text-heading', title: t('documents.verify.missing_title'), body: t('documents.verify.missing_body', { studio }) }
        : valid
          ? { icon: CheckCircle, tone: 'text-success', title: t('documents.verify.valid_title'), body: null }
          : {
                icon: Prohibit,
                tone: 'text-danger',
                title: t('documents.verify.revoked_title'),
                body: doc.revoked_at ? t('documents.verify.revoked_body', { date: formatDocMoment(doc.revoked_at, locale) }) : null,
            };
    const Icon = verdict.icon;

    const group = (doc?.people.length ?? 0) > 1;
    const rows: [string, string | string[]][] = doc
        ? ([
              [t('documents.verify.document'), doc.title],
              [t('documents.verify.number'), doc.number],
              group ? [t('documents.verify.sender'), doc.sender ?? ''] : null,
              group ? [t('documents.verify.people', { count: doc.people.length }), doc.people] : [t('documents.verify.recipient'), doc.recipient ?? ''],
              [t('documents.verify.period'), doc.period],
              [t('documents.verify.issued_on'), formatDocDate(doc.issued_on, locale)],
              [t('documents.verify.issuer'), studio],
          ].filter((row): row is [string, string | string[]] => row !== null && row[1].length > 0))
        : [];

    return (
        <>
            <Head title={t('documents.verify.title')}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <main className="mx-auto flex min-h-dvh w-full max-w-[640px] flex-col px-4 py-8 sm:px-6 sm:py-12">
                <div className="flex items-center gap-3">
                    {/* The logo file has black lettering on white, so it keeps its white ground in both themes. */}
                    <img src={brand.logo_url} alt="" width={48} height={48} className="size-12 flex-none rounded-md bg-white object-contain" />
                    <p className="m-0 font-semibold">{studio}</p>
                </div>

                <h1 className="h1 mt-8">{t('documents.verify.title')}</h1>

                <section className="brow mt-5 px-5 py-6 sm:px-7" aria-live="polite">
                    <p className={`m-0 flex items-start gap-3 text-[20px] leading-snug font-bold ${verdict.tone}`}>
                        <Icon weight="bold" size={28} className="mt-px flex-none" aria-hidden />
                        {verdict.title}
                    </p>
                    {verdict.body && <p className="m-0 mt-2 pl-10 text-ink">{verdict.body}</p>}

                    {rows.length > 0 && (
                        <dl className="m-0 mt-6 grid gap-x-6 gap-y-3 sm:grid-cols-[auto_minmax(0,1fr)]">
                            {rows.map(([label, value]) => (
                                <div key={label} className="contents">
                                    <dt className="text-sm text-muted sm:pt-px">{label}</dt>
                                    <dd className="m-0 -mt-2 font-semibold break-words sm:mt-0">
                                        {Array.isArray(value) ? (
                                            <ol className="m-0 flex list-decimal flex-col gap-0.5 pl-5">
                                                {value.map((name, i) => (
                                                    <li key={i}>{name}</li>
                                                ))}
                                            </ol>
                                        ) : (
                                            value
                                        )}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </section>

                {doc && <p className="m-0 mt-4 text-sm text-muted">{t('documents.verify.note')}</p>}
            </main>
        </>
    );
}
