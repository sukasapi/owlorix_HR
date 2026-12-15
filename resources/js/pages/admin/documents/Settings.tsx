import { TextAreaField, TextField } from '@/components/ui/Field';
import AppShell from '@/layouts/AppShell';
import { useT } from '@/lib/i18n';
import { DocumentTabs, type AssessmentMode } from '@/pages/documents/shared';
import './editor/fonts.css';
import type { SharedProps } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { ArrowCounterClockwise, Plus, Trash, WarningCircle } from '@phosphor-icons/react';
import { type FormEvent, useId } from 'react';

type TextKey = 'legal_name' | 'address' | 'city' | 'phone' | 'email' | 'website' | 'org_code';

interface Values extends Record<TextKey, string> {
    recipient_download: boolean;
    assessment_mode: AssessmentMode;
    assessment_aspects: string[];
}

interface PageProps {
    values: Values;
    fallback: { legal_name: string; email: string };
    default_aspects: string[];
    number_example: string;
}

/** Pengaturan > Dokumen > Pengaturan dokumen (Superadmin): what every template shares. */
export default function DocumentSettings() {
    const { props } = usePage<SharedProps & PageProps>();
    const t = useT();
    const form = useForm<Values>({ ...props.values });
    const letterheadId = useId();
    const numbersId = useId();
    const downloadId = useId();
    const assessmentId = useId();
    const d = form.data;

    const bind = (key: TextKey) => ({
        value: d[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
        error: form.errors[key],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('admin.documents.settings.update'), { preserveScroll: true, onSuccess: () => form.setDefaults() });
    };

    const setAspect = (index: number, value: string) => form.setData('assessment_aspects', d.assessment_aspects.map((a, i) => (i === index ? value : a)));
    const aspectError = (index: number) => (form.errors as Record<string, string>)[`assessment_aspects.${index}`];
    const legalName = d.legal_name.trim() || props.fallback.legal_name;
    const contact = [d.phone.trim() && `Telp. ${d.phone.trim()}`, d.email.trim() || props.fallback.email, d.website.trim()].filter(Boolean).join(' · ');

    return (
        <AppShell title={t('documents.settings.title')}>
            <DocumentTabs current="settings" />
            <header className="max-w-[68ch]">
                <h1 className="h1">{t('documents.settings.title')}</h1>
                <p className="m-0 mt-1.5 text-muted">{t('documents.settings.lead')}</p>
            </header>

            <form onSubmit={submit} className="mt-7 flex max-w-[880px] flex-col gap-9">
                <section aria-labelledby={letterheadId} className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
                    <div className="flex flex-col gap-[18px]">
                        <div>
                            <h2 id={letterheadId} className="h2">
                                {t('documents.settings.letterhead.heading')}
                            </h2>
                            <p className="help m-0 mt-1">{t('documents.settings.letterhead.help')}</p>
                        </div>
                        <TextField
                            label={t('documents.settings.letterhead.legal_name')}
                            help={t('documents.settings.letterhead.legal_name_help', { name: props.fallback.legal_name })}
                            maxLength={150}
                            placeholder={props.fallback.legal_name}
                            {...bind('legal_name')}
                        />
                        <TextAreaField label={t('documents.settings.letterhead.address')} rows={2} maxLength={300} {...bind('address')} />
                        <div className="grid gap-[18px] sm:grid-cols-2">
                            <TextField label={t('documents.settings.letterhead.city')} help={t('documents.settings.letterhead.city_help')} maxLength={60} {...bind('city')} />
                            <TextField label={t('documents.settings.letterhead.phone')} type="tel" maxLength={40} {...bind('phone')} />
                            <TextField
                                label={t('documents.settings.letterhead.email')}
                                help={props.fallback.email ? t('documents.settings.letterhead.email_help', { email: props.fallback.email }) : undefined}
                                type="email"
                                maxLength={190}
                                placeholder={props.fallback.email}
                                {...bind('email')}
                            />
                            <TextField label={t('documents.settings.letterhead.website')} maxLength={120} {...bind('website')} />
                        </div>
                    </div>
                    {/* A rough letterhead in the letters' own serif, so the owner sees what lands on paper. Always on white, as on paper. */}
                    <figure className="m-0 lg:sticky lg:top-6">
                        <figcaption className="label mb-2">{t('documents.settings.letterhead.preview')}</figcaption>
                        <div className="rounded-md border border-line bg-white px-4 pt-4 pb-3 text-center text-[#13212F]" style={{ fontFamily: 'doctinos, "Times New Roman", serif' }}>
                            {legalName || d.address.trim() ? (
                                <>
                                    <p className="m-0 text-[17px] leading-tight font-bold">{legalName}</p>
                                    {d.address.trim() && <p className="m-0 mt-1 text-[12px] leading-snug">{d.address.trim()}</p>}
                                    {contact && <p className="m-0 text-[12px] leading-snug break-words">{contact}</p>}
                                    <div className="mt-3 border-t-[2.5px] border-[#13212F]" />
                                    <div className="mt-[2px] border-t border-[#13212F]" />
                                </>
                            ) : (
                                <p className="m-0 text-sm text-[#4A5565]">{t('documents.settings.letterhead.preview_empty')}</p>
                            )}
                        </div>
                    </figure>
                </section>

                <section aria-labelledby={numbersId} className="flex max-w-[560px] flex-col gap-[18px]">
                    <h2 id={numbersId} className="h2">
                        {t('documents.settings.numbers.heading')}
                    </h2>
                    <TextField
                        label={t('documents.settings.numbers.org_code')}
                        help={t('documents.settings.numbers.org_code_help', { example: props.number_example })}
                        required
                        maxLength={20}
                        spellCheck={false}
                        autoCapitalize="characters"
                        {...bind('org_code')}
                    />
                </section>

                <section aria-labelledby={downloadId} className="flex flex-col gap-3">
                    <h2 id={downloadId} className="h2">
                        {t('documents.settings.download.heading')}
                    </h2>
                    <label className="flex min-h-11 max-w-[64ch] cursor-pointer items-start gap-3">
                        <input type="checkbox" className="mt-1 size-5 flex-none accent-[var(--primary-bg)]" checked={d.recipient_download} onChange={(e) => form.setData('recipient_download', e.target.checked)} />
                        <span>
                            <span className="font-semibold">{t('documents.settings.download.label')}</span>
                            <span className="help block">{t('documents.settings.download.help')}</span>
                        </span>
                    </label>
                </section>

                <section aria-labelledby={assessmentId} className="flex max-w-[640px] flex-col gap-4">
                    <h2 id={assessmentId} className="h2">
                        {t('documents.settings.assessment.heading')}
                    </h2>
                    <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
                        <legend className="label mb-1">{t('documents.settings.assessment.mode')}</legend>
                        {(['off', 'optional', 'required'] as const).map((mode) => (
                            <label key={mode} className="flex min-h-11 cursor-pointer items-start gap-3">
                                <input type="radio" name="assessment_mode" className="mt-1 size-5 flex-none accent-[var(--primary-bg)]" checked={d.assessment_mode === mode} onChange={() => form.setData('assessment_mode', mode)} />
                                <span>
                                    <span className="font-semibold">{t(`documents.settings.assessment.${mode}`)}</span>
                                    <span className="help block">{t(`documents.settings.assessment.${mode}_help`)}</span>
                                </span>
                            </label>
                        ))}
                    </fieldset>

                    {d.assessment_mode !== 'off' && (
                        <fieldset className="m-0 flex flex-col gap-2.5 border-0 p-0">
                            <legend className="label mb-1">{t('documents.settings.assessment.aspects')}</legend>
                            {d.assessment_aspects.map((aspect, index) => {
                                const id = `aspect-${index}`;
                                const error = aspectError(index);
                                return (
                                    <div key={index} className="flex flex-col gap-1">
                                        {/* relative: keeps the hidden label inside the page's scroll area */}
                                        <div className="relative flex items-center gap-2">
                                            <label htmlFor={id} className="sr-only">
                                                {t('documents.settings.assessment.aspect_label', { n: index + 1 })}
                                            </label>
                                            <input id={id} className="input" required maxLength={60} value={aspect} aria-invalid={Boolean(error)} onChange={(e) => setAspect(index, e.target.value)} />
                                            <button
                                                type="button"
                                                className="btn btn-quiet min-h-11 min-w-11 flex-none px-0"
                                                onClick={() => form.setData('assessment_aspects', d.assessment_aspects.filter((_, i) => i !== index))}
                                                aria-label={t('documents.settings.assessment.remove_aspect', { name: aspect || index + 1 })}
                                            >
                                                <Trash weight="bold" size={18} aria-hidden />
                                            </button>
                                        </div>
                                        {error && (
                                            <p className="error-text m-0 flex items-center gap-1.5" role="alert">
                                                <WarningCircle weight="bold" size={15} aria-hidden />
                                                {error}
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                            {form.errors.assessment_aspects && (
                                <p className="error-text m-0 flex items-center gap-1.5" role="alert">
                                    <WarningCircle weight="bold" size={15} aria-hidden />
                                    {form.errors.assessment_aspects}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    className="btn btn-secondary btn-sm min-h-11"
                                    disabled={d.assessment_aspects.length >= 12}
                                    onClick={() => form.setData('assessment_aspects', [...d.assessment_aspects, ''])}
                                >
                                    <Plus weight="bold" size={16} aria-hidden />
                                    {t('documents.settings.assessment.add_aspect')}
                                </button>
                                <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => form.setData('assessment_aspects', [...props.default_aspects])}>
                                    <ArrowCounterClockwise weight="bold" size={16} aria-hidden />
                                    {t('documents.settings.assessment.reset_aspects')}
                                </button>
                            </div>
                        </fieldset>
                    )}
                </section>

                <div className="flex flex-wrap items-center gap-3 border-t border-line pt-5">
                    <button type="submit" className="btn btn-primary" disabled={form.processing || !form.isDirty}>
                        {form.processing ? t('common.actions.saving') : t('documents.settings.save')}
                    </button>
                </div>
            </form>
        </AppShell>
    );
}
