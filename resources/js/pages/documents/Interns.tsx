import { Avatar } from '@/components/ui/Avatar';
import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextAreaField, TextField } from '@/components/ui/Field';
import AppShell from '@/layouts/AppShell';
import { useLocale, useT } from '@/lib/i18n';
import type { Person, SharedProps } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChartBar, FilePlus, PencilSimple, WarningCircle, X } from '@phosphor-icons/react';
import { type FormEvent, useId, useState } from 'react';
import { average, DocumentTabs, formatDocDate, formatScore, gradeKey, hasPermission, type AssessmentMode, type Internship, type Score } from './shared';

interface InternRow extends Person {
    status: string;
    is_intern: boolean;
    internship: Internship | null;
    documents: number;
}

interface PageProps {
    interns: InternRow[];
    show_all: boolean;
    mentors: { id: number; name: string }[];
    aspects: string[];
    assessment_mode: AssessmentMode;
}

/** Dokumen > Pemagang (docs/20 section 3): internship data and scores, filled once and used by every document. */
export default function Interns() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const locale = useLocale();
    const [editing, setEditing] = useState<InternRow | null>(null);
    const [scoring, setScoring] = useState<InternRow | null>(null);
    const scoresOn = props.assessment_mode !== 'off';

    const period = (i: Internship) =>
        i.starts_on ? `${formatDocDate(i.starts_on, locale)} - ${i.ends_on ? formatDocDate(i.ends_on, locale) : t('documents.interns.until_now')}` : '';
    const score = (i: Internship | null) =>
        i && i.average !== null ? `${formatScore(i.average, locale)} · ${t(`documents.grade.${gradeKey(i.average)}`)}` : null;

    const actions = (row: InternRow) => (
        <div className="flex flex-wrap gap-2 lg:justify-end">
            <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={() => setEditing(row)} aria-label={t('documents.interns.edit_label', { name: row.name })}>
                <PencilSimple weight="bold" size={16} aria-hidden />
                {t('documents.interns.edit')}
            </button>
            {scoresOn && row.internship && (
                <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => setScoring(row)} aria-label={t('documents.interns.scores_label', { name: row.name })}>
                    <ChartBar weight="bold" size={16} aria-hidden />
                    {t('documents.interns.scores')}
                </button>
            )}
            <Link href={route('documents.create', { people: [row.id] })} className="btn btn-quiet btn-sm min-h-11" aria-label={t('documents.interns.issue_label', { name: row.name })}>
                <FilePlus weight="bold" size={16} aria-hidden />
                {t('documents.interns.issue')}
            </Link>
        </div>
    );

    return (
        <AppShell title={t('documents.interns.title')}>
            <DocumentTabs current="interns" />
            <header className="max-w-[68ch]">
                <h1 className="h1">{t('documents.interns.title')}</h1>
                <p className="m-0 mt-1.5 text-muted">{t('documents.interns.lead')}</p>
            </header>

            <label className="mt-5 mb-3 flex min-h-11 cursor-pointer items-center gap-2.5 self-start">
                <input
                    type="checkbox"
                    className="size-5 flex-none accent-[var(--primary-bg)]"
                    checked={props.show_all}
                    onChange={(e) => router.get(route('documents.interns'), e.target.checked ? { semua: 1 } : {}, { preserveScroll: true, replace: true })}
                />
                {t('documents.interns.show_all')}
            </label>

            {props.interns.length === 0 ? (
                <section className="card flex flex-col items-start gap-3 px-5 py-6">
                    <h2 className="h2">{t('documents.interns.empty_title')}</h2>
                    <p className="m-0 max-w-[60ch] text-muted">{t('documents.interns.empty_body')}</p>
                    {hasPermission(props, 'users.manage') && (
                        <Link href={route('admin.people.index')} className="btn btn-secondary">
                            {t('documents.interns.empty_people')}
                        </Link>
                    )}
                </section>
            ) : (
                <>
                    <div className="table-wrap hidden lg:block">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th scope="col">{t('documents.interns.columns.name')}</th>
                                    <th scope="col">{t('documents.interns.columns.institution')}</th>
                                    <th scope="col">{t('documents.interns.columns.period')}</th>
                                    <th scope="col">{t('documents.interns.columns.mentor')}</th>
                                    {scoresOn && <th scope="col">{t('documents.interns.columns.score')}</th>}
                                    <th scope="col">{t('documents.interns.columns.documents')}</th>
                                    <th scope="col">
                                        <span className="sr-only">{t('documents.interns.columns.actions')}</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.interns.map((row) => (
                                    <tr key={row.id}>
                                        <td>
                                            <span className="flex items-center gap-2.5">
                                                <Avatar initials={row.initials} photoUrl={row.photo_url} />
                                                <span className="flex flex-col">
                                                    <b className="font-semibold">{row.name}</b>
                                                    {!row.is_intern && <span className="text-[13px] text-muted">{t('documents.interns.not_intern')}</span>}
                                                </span>
                                            </span>
                                        </td>
                                        {row.internship ? (
                                            <>
                                                <td>
                                                    {row.internship.institution}
                                                    {row.internship.program && <span className="block text-[13px] text-muted">{row.internship.program}</span>}
                                                </td>
                                                <td>{period(row.internship)}</td>
                                                <td>{row.internship.mentor_name ?? <span className="text-muted">-</span>}</td>
                                            </>
                                        ) : (
                                            <td colSpan={3}>
                                                <span className="chip chip-pending">{t('documents.interns.no_record')}</span>
                                            </td>
                                        )}
                                        {scoresOn && <td>{score(row.internship) ?? <span className="text-muted">{t('documents.interns.not_scored')}</span>}</td>}
                                        <td className="num">{row.documents}</td>
                                        <td>{actions(row)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <ul className="card m-0 list-none divide-y divide-line p-0 lg:hidden">
                        {props.interns.map((row) => (
                            <li key={row.id} className="flex flex-col gap-2 px-4 py-3.5">
                                <div className="flex items-center gap-3">
                                    <Avatar initials={row.initials} photoUrl={row.photo_url} />
                                    <div className="min-w-0">
                                        <p className="m-0 font-semibold break-words">{row.name}</p>
                                        {!row.is_intern && <p className="m-0 text-[13px] text-muted">{t('documents.interns.not_intern')}</p>}
                                    </div>
                                </div>
                                {row.internship ? (
                                    <div className="text-sm">
                                        <p className="m-0">{row.internship.institution}</p>
                                        <p className="m-0 text-muted">{period(row.internship)}</p>
                                        {scoresOn && <p className="m-0">{score(row.internship) ?? <span className="text-muted">{t('documents.interns.not_scored')}</span>}</p>}
                                        <p className="m-0 text-muted">{t('documents.interns.documents_count', { count: row.documents })}</p>
                                    </div>
                                ) : (
                                    <span className="chip chip-pending self-start">{t('documents.interns.no_record')}</span>
                                )}
                                {actions(row)}
                            </li>
                        ))}
                    </ul>
                </>
            )}

            <InternshipDialog row={editing} mentors={props.mentors} onClose={() => setEditing(null)} />
            {scoresOn && <ScoresDialog row={scoring} aspects={props.aspects} onClose={() => setScoring(null)} />}
        </AppShell>
    );
}

type InternshipForm = {
    institution: string;
    sender_institution: string;
    program: string;
    student_number: string;
    division: string;
    starts_on: string;
    ends_on: string;
    mentor_id: string;
    school_supervisor: string;
    request_letter_number: string;
};

function InternshipDialog({ row, mentors, onClose }: { row: InternRow | null; mentors: { id: number; name: string }[]; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={row !== null} onClose={onClose} labelledBy={titleId} width="max-w-[680px]" closeOnBackdrop={false}>
            {row && <InternshipForm key={row.id} row={row} mentors={mentors} titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function InternshipForm({ row, mentors, titleId, onClose }: { row: InternRow; mentors: { id: number; name: string }[]; titleId: string; onClose: () => void }) {
    const t = useT();
    const i = row.internship;
    const form = useForm<InternshipForm>({
        institution: i?.institution ?? '',
        sender_institution: i?.sender_institution ?? '',
        program: i?.program ?? '',
        student_number: i?.student_number ?? '',
        division: i?.division ?? '',
        starts_on: i?.starts_on ?? '',
        ends_on: i?.ends_on ?? '',
        mentor_id: i?.mentor_id ? String(i.mentor_id) : '',
        school_supervisor: i?.school_supervisor ?? '',
        request_letter_number: i?.request_letter_number ?? '',
    });

    const bind = (key: keyof InternshipForm) => ({
        value: form.data[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
        error: form.errors[key],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, mentor_id: data.mentor_id === '' ? null : Number(data.mentor_id) }));
        form.put(route('documents.interns.update', row.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={submit} className="flex flex-col">
            <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                <h2 id={titleId} className="h2">
                    {t('documents.interns.form.title', { name: row.name })}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="grid gap-[18px] px-5 py-5 sm:grid-cols-2 sm:px-7">
                <TextField data-autofocus className="sm:col-span-2" label={t('documents.interns.form.institution')} required maxLength={150} {...bind('institution')} />
                <TextAreaField
                    className="sm:col-span-2"
                    label={t('documents.interns.form.sender_institution')}
                    help={t('documents.interns.form.sender_institution_help')}
                    rows={2}
                    maxLength={300}
                    {...bind('sender_institution')}
                />
                <TextField label={t('documents.interns.form.program')} maxLength={120} {...bind('program')} />
                <TextField label={t('documents.interns.form.student_number')} maxLength={40} {...bind('student_number')} />
                <TextField label={t('documents.interns.form.starts_on')} type="date" required {...bind('starts_on')} />
                <TextField label={t('documents.interns.form.ends_on')} type="date" help={t('documents.interns.form.ends_on_help')} {...bind('ends_on')} />
                <TextField label={t('documents.interns.form.division')} maxLength={120} {...bind('division')} />
                <SelectField label={t('documents.interns.form.mentor')} {...bind('mentor_id')}>
                    <option value="">{t('documents.interns.form.mentor_none')}</option>
                    {mentors.map((m) => (
                        <option key={m.id} value={m.id}>
                            {m.name}
                        </option>
                    ))}
                </SelectField>
                <TextField label={t('documents.interns.form.school_supervisor')} maxLength={120} {...bind('school_supervisor')} />
                <TextField label={t('documents.interns.form.request_letter_number')} help={t('documents.interns.form.request_letter_help')} maxLength={80} {...bind('request_letter_number')} />
            </div>
            <footer className="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-4 sm:px-7">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.cancel')}
                </button>
                <button type="submit" className="btn btn-primary" disabled={form.processing}>
                    {form.processing ? t('common.actions.saving') : t('common.actions.save')}
                </button>
            </footer>
        </form>
    );
}

function ScoresDialog({ row, aspects, onClose }: { row: InternRow | null; aspects: string[]; onClose: () => void }) {
    const titleId = useId();

    return (
        <Dialog open={row !== null} onClose={onClose} labelledBy={titleId} width="max-w-[520px]" closeOnBackdrop={false}>
            {row && <ScoresForm key={row.id} row={row} aspects={aspects} titleId={titleId} onClose={onClose} />}
        </Dialog>
    );
}

function ScoresForm({ row, aspects, titleId, onClose }: { row: InternRow; aspects: string[]; titleId: string; onClose: () => void }) {
    const t = useT();
    const locale = useLocale();
    const saved = new Map((row.internship?.scores ?? []).map((s) => [s.aspect, s.score]));
    const [values, setValues] = useState<Record<string, string>>(Object.fromEntries(aspects.map((a) => [a, saved.get(a) == null ? '' : String(saved.get(a))])));
    const [processing, setProcessing] = useState(false);
    const errors = usePage<SharedProps>().props.errors;

    const scores: Score[] = aspects.map((aspect) => ({ aspect, score: values[aspect] === '' ? null : Number(values[aspect]) }));
    const avg = average(scores.filter((s) => s.score !== null && !Number.isNaN(s.score)));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.put(
            route('documents.interns.scores', row.id),
            { scores: scores.filter((s) => s.score !== null).map((s) => ({ aspect: s.aspect, score: s.score })) },
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose },
        );
    };

    const errorFor = (index: number) => {
        const kept = scores.filter((s) => s.score !== null);
        const position = kept.findIndex((s) => s.aspect === aspects[index]);
        return position < 0 ? undefined : (errors[`scores.${position}.score`] ?? errors[`scores.${position}.aspect`]);
    };

    return (
        <form onSubmit={submit} className="flex flex-col">
            <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                <h2 id={titleId} className="h2">
                    {t('documents.interns.score_form.title', { name: row.name })}
                </h2>
                <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                    <X weight="bold" size={18} aria-hidden />
                </button>
            </header>
            <div className="flex flex-col gap-4 px-5 py-5 sm:px-7">
                <p className="help m-0">{t('documents.interns.score_form.help')}</p>
                <div className="grid gap-3">
                    {aspects.map((aspect, index) => {
                        const id = `score-${row.id}-${index}`;
                        const error = errorFor(index);
                        return (
                            <div key={aspect} className="grid grid-cols-[minmax(0,1fr)_96px] items-center gap-3">
                                <label htmlFor={id} className="font-semibold">
                                    {aspect}
                                </label>
                                <input
                                    id={id}
                                    type="number"
                                    inputMode="numeric"
                                    min={0}
                                    max={100}
                                    step={1}
                                    className="input num text-right"
                                    data-autofocus={index === 0 ? true : undefined}
                                    value={values[aspect]}
                                    aria-invalid={Boolean(error)}
                                    onChange={(e) => setValues((v) => ({ ...v, [aspect]: e.target.value }))}
                                />
                                {error && (
                                    <p className="error-text col-span-2 m-0 flex items-center gap-1.5" role="alert">
                                        <WarningCircle weight="bold" size={15} aria-hidden />
                                        {error}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>
                <p className="m-0 rounded-md bg-panel px-4 py-3" aria-live="polite">
                    {avg === null ? (
                        <span className="text-muted">{t('documents.interns.score_form.none')}</span>
                    ) : (
                        <>
                            {t('documents.interns.score_form.average')}: <b className="num">{formatScore(avg, locale)}</b> · {t('documents.interns.score_form.grade')}:{' '}
                            <b>{t(`documents.grade.${gradeKey(avg)}`)}</b>
                        </>
                    )}
                </p>
            </div>
            <footer className="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-4 sm:px-7">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.cancel')}
                </button>
                <button type="submit" className="btn btn-primary" disabled={processing}>
                    {processing ? t('common.actions.saving') : t('common.actions.save')}
                </button>
            </footer>
        </form>
    );
}
