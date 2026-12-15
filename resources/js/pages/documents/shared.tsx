import { useT, type Translate } from '@/lib/i18n';
import type { Person, SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export type DocumentKind = 'certificate' | 'letter' | 'form';
export type DocumentStatus = 'issued' | 'revoked';
export type AssessmentMode = 'off' | 'optional' | 'required';

export interface IssuedDocument {
    id: number;
    number: string;
    title: string;
    kind: DocumentKind;
    issued_on: string;
    status: DocumentStatus;
    revoked_at: string | null;
    revoke_reason: string | null;
    recipient: Person | null;
    /** Everyone a letter for many people lists, in order; empty for a document for one person. */
    people: Person[];
    sender_institution: string | null;
    issuer_name: string | null;
    verify_url: string;
    pdf_url: string;
}

export interface Score {
    aspect: string;
    score: number | null;
}

export interface Internship {
    id: number;
    institution: string;
    sender_institution: string | null;
    program: string | null;
    student_number: string | null;
    division: string | null;
    starts_on: string | null;
    ends_on: string | null;
    mentor_id: number | null;
    mentor_name: string | null;
    school_supervisor: string | null;
    request_letter_number: string | null;
    scores: Score[];
    average: number | null;
    grade: string | null;
    assessed_at: string | null;
}

export interface ManualField {
    key: string;
    label: string;
    required: boolean;
}

/** Where a missing piece of data is filled in (VariableCatalog::WHERE on the server). */
export type MissingWhere = 'people' | 'interns' | 'assessment' | 'settings' | 'template' | 'form';

export interface Missing {
    key: string;
    label: string;
    where: MissingWhere;
}

/** Who a document is for: the recipient, or the first name and how many more a letter for many people lists. */
export function recipientLabel(document: Pick<IssuedDocument, 'recipient' | 'people'>, t: Translate): string {
    if (document.people.length > 1) return t('documents.index.people_more', { name: document.people[0].name, count: document.people.length - 1 });
    return document.recipient?.name ?? '';
}

export function hasPermission(props: SharedProps, permission: string) {
    return props.auth?.permissions.includes(permission) ?? false;
}

/** Same bands as App\Modules\Documents\Services\Grades. */
export function gradeKey(average: number): 'excellent' | 'good' | 'fair' | 'poor' {
    if (average >= 85) return 'excellent';
    if (average >= 75) return 'good';
    if (average >= 60) return 'fair';
    return 'poor';
}

export function average(scores: Score[]): number | null {
    const numbers = scores.map((s) => s.score).filter((s): s is number => typeof s === 'number');
    if (numbers.length === 0) return null;
    return Math.round((numbers.reduce((sum, n) => sum + n, 0) / numbers.length) * 10) / 10;
}

/** A calendar date (Y-m-d) as on the documents themselves: 15 Desember 2026. */
export function formatDocDate(value: string, locale: string) {
    const [y, m, d] = value.split('-').map(Number);
    return new Intl.DateTimeFormat(locale === 'id' ? 'id-ID' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, d, 12)));
}

/** A moment (ISO, UTC) as a date in the studio zone. */
export function formatDocMoment(iso: string, locale: string) {
    return new Intl.DateTimeFormat(locale === 'id' ? 'id-ID' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date(iso));
}

export function formatScore(value: number, locale: string) {
    return value.toLocaleString(locale === 'id' ? 'id-ID' : 'en-GB', { maximumFractionDigits: 1 });
}

/** Status in words with the color as a second signal, never the only one. */
export function StatusChip({ status, t }: { status: DocumentStatus; t: Translate }) {
    return <span className={`chip ${status === 'issued' ? 'chip-ok' : 'chip-bad'}`}>{t(`documents.status.${status}`)}</span>;
}

/**
 * Tabs across the Documents pages under Pengaturan > Dokumen. Each tab shows only when the person may open it, so
 * a Project Director sees Terbitan and Pemagang, Superadmin all four.
 */
export function DocumentTabs({ current }: { current: 'issued' | 'interns' | 'templates' | 'settings' }) {
    const t = useT();
    const { props } = usePage<SharedProps>();
    const tabs = [
        { key: 'issued', href: route('documents.index'), allowed: hasPermission(props, 'documents.issue') },
        { key: 'interns', href: route('documents.interns'), allowed: hasPermission(props, 'documents.issue') },
        { key: 'templates', href: route('documents.templates.index'), allowed: hasPermission(props, 'documents.templates') },
        { key: 'settings', href: route('admin.documents.settings.edit'), allowed: hasPermission(props, 'settings.manage') },
    ].filter((tab) => tab.allowed);

    if (tabs.length < 2) return null;

    return (
        <nav aria-label={t('documents.tabs.label')} className="tabbar mb-6">
            {tabs.map((tab) => (
                <Link key={tab.key} href={tab.href} aria-current={tab.key === current ? 'page' : undefined}>
                    {t(`documents.tabs.${tab.key}`)}
                </Link>
            ))}
        </nav>
    );
}
