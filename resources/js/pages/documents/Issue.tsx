import { Avatar } from '@/components/ui/Avatar';
import { Notice } from '@/components/ui/Notice';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import type { Person, SharedProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowCounterClockwise, CaretLeft, CheckCircle, MagnifyingGlass, PencilSimple, WarningCircle, X } from '@phosphor-icons/react';
import { type FormEvent, useCallback, useEffect, useId, useMemo, useState } from 'react';
import { hasPermission, type DocumentKind, type ManualField, type Missing } from './shared';

interface TemplateOption {
    id: number;
    name: string;
    kind: DocumentKind;
    audience: 'intern' | 'any';
    one_for_all: boolean;
    manual_fields: ManualField[];
}

interface PersonOption extends Person {
    status: string;
    is_intern: boolean;
    has_internship: boolean;
}

interface PageProps {
    templates: TemplateOption[];
    people: PersonOption[];
    selected_template: number | null;
    selected_people: number[];
    today: string;
    can_edit_templates: boolean;
}

/** For a letter for many people: the sending institution it starts with and what the recipients must share. */
interface GroupCheck {
    sender: string;
    uses_sender: boolean;
    shared: Missing[];
}

type Check = { state: 'idle' | 'loading' | 'error' } | { state: 'done'; missing: Record<number, Missing[]>; firstNumber: string; group: GroupCheck | null };

/** Key under which the typed fields of a letter for many people are kept: they are filled once, not per person. */
const SHARED = 0;

const MAX_RECIPIENTS = 50;
const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

/** Dokumen > Terbitkan: one template, one or more people, a check of their data, then numbers and PDFs (docs/20 section 2). */
export default function IssueDocument() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const [templateId, setTemplateId] = useState<number | null>(props.templates.some((tpl) => tpl.id === props.selected_template) ? props.selected_template : null);
    const [selected, setSelected] = useState<number[]>(props.selected_people.filter((id) => props.people.some((p) => p.id === id)).slice(0, MAX_RECIPIENTS));
    const [date, setDate] = useState(props.today);
    const [manual, setManual] = useState<Record<number, Record<string, string>>>({});
    const [check, setCheck] = useState<Check>({ state: 'idle' });
    const [attempt, setAttempt] = useState(0);
    const [processing, setProcessing] = useState(false);
    const [sender, setSender] = useState<{ value: string; typed: boolean }>({ value: '', typed: false });

    const template = props.templates.find((tpl) => tpl.id === templateId) ?? null;
    const group = template?.one_for_all ?? false;
    const peopleById = useMemo(() => new Map(props.people.map((p) => [p.id, p])), [props.people]);
    const errors = props.errors;

    useEffect(() => {
        if (!template || selected.length === 0 || !/^\d{4}-\d{2}-\d{2}$/.test(date)) {
            setCheck({ state: 'idle' });
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setCheck({ state: 'loading' });
            try {
                const response = await fetch(route('documents.check', { template: template.id, people: selected, issued_on: date }), {
                    headers: JSON_HEADERS,
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error(String(response.status));
                const body = (await response.json()) as { people: { user_id: number; missing: Missing[] }[]; first_number: string; group: GroupCheck | null };
                setCheck({ state: 'done', missing: Object.fromEntries(body.people.map((row) => [row.user_id, row.missing])), firstNumber: body.first_number, group: body.group });
                // The sending institution follows the chosen people until someone types in it
                if (body.group) setSender((current) => (current.typed ? current : { value: body.group?.sender ?? '', typed: false }));
            } catch (error) {
                if ((error as Error).name !== 'AbortError') setCheck({ state: 'error' });
            }
        }, 300);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [template, selected, date, attempt]);

    const toggle = useCallback((id: number, on: boolean) => {
        setSelected((current) => (on ? (current.includes(id) || current.length >= MAX_RECIPIENTS ? current : [...current, id]) : current.filter((x) => x !== id)));
    }, []);

    const fields = template?.manual_fields ?? [];
    const manualMissing = (id: number) => fields.some((f) => f.required && (manual[id]?.[f.key] ?? '').trim() === '');
    const dataMissing = check.state === 'done' && selected.some((id) => (check.missing[id] ?? []).length > 0);
    const groupCheck = check.state === 'done' ? check.group : null;
    const groupBlocked = group && (manualMissing(SHARED) || (groupCheck !== null && (groupCheck.shared.length > 0 || (groupCheck.uses_sender && sender.value.trim() === ''))));
    const blocked = !template || selected.length === 0 || dataMissing || (group ? groupBlocked : selected.some(manualMissing)) || check.state === 'loading';
    const serverErrors = Object.entries(errors).filter(([key]) => key === 'template_id' || key === 'recipients' || key === 'manual' || key.startsWith('recipients.'));
    const manualFor = (id: number) => Object.fromEntries(fields.map((f) => [f.key, (manual[group ? SHARED : id]?.[f.key] ?? '').trim()]));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!template || blocked) return;
        router.post(
            route('documents.store'),
            {
                template_id: template.id,
                issued_on: date,
                recipients: selected.map((id) => ({ user_id: id, manual: manualFor(id) })),
                ...(group ? { sender_institution: sender.value.trim() } : {}),
            },
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );
    };

    return (
        <AppShell title={t('documents.issue.title')}>
            <p className="m-0 mb-3 text-sm">
                <Link href={route('documents.index')} className="link inline-flex items-center gap-1">
                    <CaretLeft weight="bold" size={14} aria-hidden />
                    {t('documents.issue.back')}
                </Link>
            </p>
            <header className="max-w-[68ch]">
                <h1 className="h1">{t('documents.issue.title')}</h1>
                <p className="m-0 mt-1.5 text-muted">{t('documents.issue.lead')}</p>
            </header>

            <form onSubmit={submit} className="mt-7 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_380px] lg:gap-8">
                <div className="flex min-w-0 flex-col gap-7">
                    <TemplatePicker
                        templates={props.templates}
                        value={templateId}
                        onChange={(id) => {
                            setTemplateId(id);
                            setSender({ value: '', typed: false });
                        }}
                        canEdit={props.can_edit_templates}
                        error={errors.template_id}
                    />
                    <PeoplePicker people={props.people} template={template} selected={selected} onToggle={toggle} />
                </div>

                <aside className="brow flex flex-col gap-5 px-5 py-6 sm:px-6 lg:sticky lg:top-6" aria-labelledby="issue-check-heading">
                    <div className="field">
                        <label htmlFor="issue-date" className="label">
                            {t('documents.issue.date')}
                        </label>
                        <input id="issue-date" type="date" className="input bg-surface" required value={date} onChange={(e) => setDate(e.target.value)} aria-describedby="issue-date-help" />
                        <p id="issue-date-help" className="help m-0">
                            {t('documents.issue.date_help')}
                        </p>
                        {errors.issued_on && (
                            <p className="error-text m-0 flex items-center gap-1.5" role="alert">
                                <WarningCircle weight="bold" size={15} aria-hidden />
                                {errors.issued_on}
                            </p>
                        )}
                    </div>

                    {group && template && (
                        <GroupFields
                            fields={fields}
                            values={manual[SHARED] ?? {}}
                            onValue={(key, value) => setManual((m) => ({ ...m, [SHARED]: { ...m[SHARED], [key]: value } }))}
                            sender={sender.value}
                            onSender={(value) => setSender({ value, typed: true })}
                            senderRequired={groupCheck?.uses_sender ?? true}
                            senderError={errors.sender_institution}
                        />
                    )}

                    <section aria-labelledby="issue-check-heading" className="flex flex-col gap-3">
                        <h2 id="issue-check-heading" className="h2">
                            {t('documents.issue.check_heading')}
                        </h2>
                        <div aria-live="polite" className="flex flex-col gap-3">
                            {!template ? (
                                <p className="m-0 text-muted">{t('documents.issue.pick_template_first')}</p>
                            ) : selected.length === 0 ? (
                                <p className="m-0 text-muted">{t('documents.issue.check_empty')}</p>
                            ) : (
                                <>
                                    {check.state === 'loading' && <p className="m-0 text-sm text-muted">{t('documents.issue.checking')}</p>}
                                    {check.state === 'error' && (
                                        <div className="flex flex-col items-start gap-2">
                                            <Notice tone="danger">{t('documents.issue.check_failed')}</Notice>
                                            <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={() => setAttempt((n) => n + 1)}>
                                                <ArrowCounterClockwise weight="bold" size={16} aria-hidden />
                                                {t('documents.issue.check_retry')}
                                            </button>
                                        </div>
                                    )}
                                    {groupCheck && groupCheck.shared.length > 0 && (
                                        <SharedProblems items={groupCheck.shared} templateId={template.id} canEditTemplate={props.can_edit_templates} />
                                    )}
                                    <ul className="card rows m-0 list-none p-0">
                                        {selected.map((id) => {
                                            const person = peopleById.get(id);
                                            if (!person) return null;
                                            return (
                                                <RecipientRow
                                                    key={id}
                                                    person={person}
                                                    templateId={template.id}
                                                    canEditTemplate={props.can_edit_templates}
                                                    missing={check.state === 'done' ? (check.missing[id] ?? []) : null}
                                                    fields={group ? [] : fields}
                                                    values={manual[id] ?? {}}
                                                    onValue={(key, value) => setManual((m) => ({ ...m, [id]: { ...m[id], [key]: value } }))}
                                                    onRemove={() => toggle(id, false)}
                                                    error={recipientError(errors, selected.indexOf(id))}
                                                />
                                            );
                                        })}
                                    </ul>
                                </>
                            )}
                        </div>
                    </section>

                    {serverErrors.length > 0 && (
                        <Notice tone="danger">
                            <ul className="m-0 list-none p-0">
                                {serverErrors.map(([key, message]) => (
                                    <li key={key}>{message}</li>
                                ))}
                            </ul>
                        </Notice>
                    )}

                    <div className="flex flex-col gap-2">
                        {check.state === 'done' && <p className="num m-0 text-sm break-all">{t(check.group ? 'documents.issue.group_number' : 'documents.issue.first_number', { number: check.firstNumber })}</p>}
                        {template && selected.length > 0 && blocked && check.state !== 'loading' && <p className="help m-0">{t(group ? 'documents.issue.blocked_group' : 'documents.issue.blocked')}</p>}
                        <button type="submit" className="btn btn-primary w-full" disabled={blocked || processing}>
                            {processing
                                ? t('documents.issue.submitting')
                                : group
                                  ? t('documents.issue.submit_group', { count: selected.length })
                                  : selected.length > 1
                                    ? t('documents.issue.submit', { count: selected.length })
                                    : t('documents.issue.submit_one')}
                        </button>
                    </div>
                </aside>
            </form>
        </AppShell>
    );
}

function recipientError(errors: Record<string, string>, index: number): string | undefined {
    if (index < 0) return undefined;
    return Object.entries(errors).find(([key]) => key === `recipients.${index}` || key.startsWith(`recipients.${index}.`))?.[1];
}

function TemplatePicker({ templates, value, onChange, canEdit, error }: { templates: TemplateOption[]; value: number | null; onChange: (id: number) => void; canEdit: boolean; error?: string }) {
    const t = useT();
    const headingId = useId();

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="h2 mb-3">
                {t('documents.issue.template_heading')}
            </h2>
            {templates.length === 0 ? (
                <div className="card flex flex-col items-start gap-3 px-5 py-5">
                    <p className="m-0">{t('documents.issue.no_templates')}</p>
                    {canEdit && (
                        <Link href={route('documents.templates.index')} className="btn btn-secondary">
                            {t('documents.issue.no_templates_edit')}
                        </Link>
                    )}
                </div>
            ) : (
                <div role="radiogroup" aria-labelledby={headingId} className="grid gap-2.5 sm:grid-cols-2">
                    {templates.map((tpl) => {
                        const checked = tpl.id === value;
                        return (
                            <label
                                key={tpl.id}
                                className={`flex min-h-[64px] cursor-pointer items-start gap-3 rounded-md border px-4 py-3 ${checked ? 'border-[var(--primary-bg)] bg-[var(--selected)]' : 'border-line bg-surface hover:border-line-strong'}`}
                            >
                                <input type="radio" name="template" className="mt-1 size-5 flex-none accent-[var(--primary-bg)]" checked={checked} onChange={() => onChange(tpl.id)} />
                                <span className="flex min-w-0 flex-col">
                                    <span className="font-semibold break-words">{tpl.name}</span>
                                    <span className="text-sm text-muted">
                                        {t(`documents.kind.${tpl.kind}`)} · {t(`documents.audience.${tpl.audience}`)}
                                    </span>
                                    {tpl.one_for_all && <span className="text-sm text-muted">{t('documents.issue.one_for_all')}</span>}
                                </span>
                            </label>
                        );
                    })}
                </div>
            )}
            {error && (
                <p className="error-text m-0 mt-2 flex items-center gap-1.5" role="alert">
                    <WarningCircle weight="bold" size={15} aria-hidden />
                    {error}
                </p>
            )}
        </section>
    );
}

function PeoplePicker({ people, template, selected, onToggle }: { people: PersonOption[]; template: TemplateOption | null; selected: number[]; onToggle: (id: number, on: boolean) => void }) {
    const t = useT();
    const headingId = useId();
    const searchId = useId();
    const [query, setQuery] = useState('');
    const [onlyInterns, setOnlyInterns] = useState(true);
    const internTemplate = template?.audience !== 'any';

    const needle = query.trim().toLowerCase();
    const shown = people.filter((p) => (!internTemplate || !onlyInterns || p.is_intern || p.has_internship || selected.includes(p.id)) && (needle === '' || p.name.toLowerCase().includes(needle)));
    const full = selected.length >= MAX_RECIPIENTS;

    return (
        <section aria-labelledby={headingId}>
            <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id={headingId} className="h2">
                    {t('documents.issue.recipients_heading')}
                </h2>
                <span className="text-sm text-muted" aria-live="polite">
                    {t('documents.issue.selected', { count: selected.length })}
                </span>
            </div>
            <div className="mb-2.5 flex flex-col gap-2.5 sm:flex-row sm:items-center">
                <div className="relative sm:w-[300px]">
                    <label htmlFor={searchId} className="sr-only">
                        {t('documents.issue.recipients_search')}
                    </label>
                    <MagnifyingGlass weight="bold" size={17} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted" aria-hidden />
                    <input id={searchId} type="search" className="input pl-9" placeholder={t('documents.issue.recipients_search')} autoComplete="off" value={query} onChange={(e) => setQuery(e.target.value)} />
                </div>
                {internTemplate && (
                    <label className="flex min-h-11 cursor-pointer items-center gap-2.5">
                        <input type="checkbox" className="size-5 flex-none accent-[var(--primary-bg)]" checked={onlyInterns} onChange={(e) => setOnlyInterns(e.target.checked)} />
                        {t('documents.issue.only_interns')}
                    </label>
                )}
            </div>
            {shown.length === 0 ? (
                <p className="card m-0 px-4 py-4 text-muted">{t('documents.issue.no_people')}</p>
            ) : (
                <ul className="card rows m-0 max-h-[420px] list-none overflow-y-auto overscroll-contain p-0">
                    {shown.map((p) => {
                        const checked = selected.includes(p.id);
                        return (
                            <li key={p.id}>
                                <label className={`flex min-h-[52px] cursor-pointer items-center gap-3 px-4 py-2 ${checked ? 'bg-[var(--selected)]' : ''}`}>
                                    <input
                                        type="checkbox"
                                        className="size-5 flex-none accent-[var(--primary-bg)]"
                                        checked={checked}
                                        disabled={!checked && full}
                                        onChange={(e) => onToggle(p.id, e.target.checked)}
                                    />
                                    <Avatar initials={p.initials} photoUrl={p.photo_url} />
                                    <span className="min-w-0 flex-1 break-words">{p.name}</span>
                                    {p.is_intern && <span className="chip chip-info flex-none">{t('common.employment.intern')}</span>}
                                </label>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

/** Where a missing piece is filled in, as a link, when this person may go there. */
function useFixLink(templateId: number, canEditTemplate: boolean, personName?: string) {
    const t = useT();
    const { props: page } = usePage<SharedProps>();

    return (where: Missing['where']): { href: string; label: string } | null => {
        if (where === 'interns' || where === 'assessment') return { href: route('documents.interns'), label: t(`documents.issue.fix.${where}`) };
        if (where === 'settings' && hasPermission(page, 'settings.manage')) return { href: route('admin.documents.settings.edit'), label: t('documents.issue.fix.settings') };
        if (where === 'template' && canEditTemplate) return { href: route('documents.templates.edit', templateId), label: t('documents.issue.fix.template') };
        if (where === 'people' && hasPermission(page, 'users.manage')) return { href: route('admin.people.index', personName ? { q: personName } : {}), label: t('documents.issue.fix.people') };
        return null;
    };
}

/** A letter for many people: the sending institution and the typed fields, filled once for the whole letter. */
function GroupFields(props: {
    fields: ManualField[];
    values: Record<string, string>;
    onValue: (key: string, value: string) => void;
    sender: string;
    onSender: (value: string) => void;
    senderRequired: boolean;
    senderError?: string;
}) {
    const t = useT();
    const senderId = useId();
    const helpId = useId();

    return (
        <section className="flex flex-col gap-3" aria-labelledby={`${senderId}-heading`}>
            <h2 id={`${senderId}-heading`} className="h2">
                {t('documents.issue.manual_heading_group')}
            </h2>
            <p className="m-0 text-sm text-muted">{t('documents.issue.group_note')}</p>
            <div className="field">
                <label htmlFor={senderId} className="label">
                    {t('documents.issue.sender')}
                    {props.senderRequired && <span className="font-normal text-muted"> ({t('documents.issue.required')})</span>}
                </label>
                <textarea
                    id={senderId}
                    className="input min-h-[76px] bg-surface py-2"
                    rows={3}
                    maxLength={300}
                    required={props.senderRequired}
                    value={props.sender}
                    onChange={(e) => props.onSender(e.target.value)}
                    aria-describedby={helpId}
                    aria-invalid={props.senderError ? true : undefined}
                />
                <p id={helpId} className="help m-0">
                    {t('documents.issue.sender_help')}
                </p>
                {props.senderError && (
                    <p className="error-text m-0 flex items-center gap-1.5" role="alert">
                        <WarningCircle weight="bold" size={15} aria-hidden />
                        {props.senderError}
                    </p>
                )}
            </div>
            {props.fields.map((field) => {
                const id = `${senderId}-${field.key}`;
                return (
                    <div key={field.key} className="field">
                        <label htmlFor={id} className="label">
                            {field.label}
                            {field.required && <span className="font-normal text-muted"> ({t('documents.issue.required')})</span>}
                        </label>
                        <input id={id} className="input bg-surface" maxLength={300} required={field.required} value={props.values[field.key] ?? ''} onChange={(e) => props.onValue(field.key, e.target.value)} />
                    </div>
                );
            })}
        </section>
    );
}

/** What the people of a letter for many must share but do not, and a list too long for its box. */
function SharedProblems({ items, templateId, canEditTemplate }: { items: Missing[]; templateId: number; canEditTemplate: boolean }) {
    const t = useT();
    const fixLink = useFixLink(templateId, canEditTemplate);

    return (
        <Notice tone="danger">
            <p className="m-0 font-semibold">{t('documents.issue.shared_heading')}</p>
            <ul className="m-0 mt-1 flex list-none flex-col gap-1 p-0 text-sm">
                {items.map((item) => {
                    const link = fixLink(item.where);
                    return (
                        <li key={item.key}>
                            {item.label}
                            {link && (
                                <>
                                    {' · '}
                                    <Link href={link.href} className="link">
                                        {link.label}
                                    </Link>
                                </>
                            )}
                        </li>
                    );
                })}
            </ul>
        </Notice>
    );
}

function RecipientRow(props: {
    person: PersonOption;
    templateId: number;
    canEditTemplate: boolean;
    missing: Missing[] | null;
    fields: ManualField[];
    values: Record<string, string>;
    onValue: (key: string, value: string) => void;
    onRemove: () => void;
    error?: string;
}) {
    const { person, missing, fields, values } = props;
    const t = useT();
    const fixLink = useFixLink(props.templateId, props.canEditTemplate, person.name);

    const ready = missing !== null && missing.length === 0;

    return (
        <li className="flex flex-col gap-2 px-4 py-3">
            <div className="flex items-start gap-2">
                <div className="min-w-0 flex-1">
                    <p className="m-0 font-semibold break-words">{person.name}</p>
                    {missing !== null && (
                        <p className={`m-0 flex items-center gap-1.5 text-sm font-semibold ${ready ? 'text-success' : 'text-danger'}`}>
                            {ready ? <CheckCircle weight="bold" size={15} aria-hidden /> : <WarningCircle weight="bold" size={15} aria-hidden />}
                            {ready ? t('documents.issue.ready') : t('documents.issue.missing')}
                        </p>
                    )}
                </div>
                <button type="button" className="btn btn-quiet btn-sm min-h-11 min-w-11 flex-none px-0" onClick={props.onRemove} aria-label={t('documents.issue.remove', { name: person.name })}>
                    <X weight="bold" size={16} aria-hidden />
                </button>
            </div>
            {missing !== null && missing.length > 0 && (
                <ul className="m-0 flex list-none flex-col gap-1 p-0 text-sm">
                    {missing.map((item) => {
                        const link = fixLink(item.where);
                        return (
                            <li key={item.key}>
                                {item.label}
                                {link && (
                                    <>
                                        {' · '}
                                        <Link href={link.href} className="link">
                                            {link.label}
                                        </Link>
                                    </>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {fields.length > 0 && (
                <fieldset className="relative m-0 flex flex-col gap-2.5 border-0 p-0">
                    <legend className="sr-only">{t('documents.issue.manual_heading')}</legend>
                    {fields.map((field) => {
                        const id = `manual-${person.id}-${field.key}`;
                        return (
                            <div key={field.key} className="field">
                                <label htmlFor={id} className="label">
                                    {field.label}
                                    {field.required && <span className="font-normal text-muted"> ({t('documents.issue.required')})</span>}
                                </label>
                                <input id={id} className="input bg-surface" maxLength={300} required={field.required} value={values[field.key] ?? ''} onChange={(e) => props.onValue(field.key, e.target.value)} />
                            </div>
                        );
                    })}
                </fieldset>
            )}
            {props.error && (
                <p className="error-text m-0 flex items-center gap-1.5" role="alert">
                    <WarningCircle weight="bold" size={15} aria-hidden />
                    {props.error}
                </p>
            )}
            {props.canEditTemplate && missing?.some((m) => m.where === 'template') && (
                <Link href={route('documents.templates.edit', props.templateId)} className="btn btn-secondary btn-sm min-h-11 self-start">
                    <PencilSimple weight="bold" size={16} aria-hidden />
                    {t('documents.issue.edit_template')}
                </Link>
            )}
        </li>
    );
}
