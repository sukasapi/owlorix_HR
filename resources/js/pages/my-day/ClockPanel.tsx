import { OwlEyes, type EyeState } from '@/components/owl/OwlEyes';
import { TextAreaField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import { formatMinutes, formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { ArrowsLeftRight, Bell, BellSlash, Info, SignIn, SignOut } from '@phosphor-icons/react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import { DayLine } from './DayLine';
import { type ReminderPermission, useEyesMotion, useNow } from './hooks';
import { errorText, type Summary } from './types';

const eyesFor: Record<Summary['status'], EyeState> = {
    open: 'open',
    overtime: 'open',
    prompted: 'attention',
    interrupted: 'half',
    signed_out: 'closed',
};

interface Props {
    summary: Summary;
    permission: ReminderPermission;
    onEnableReminders: () => void;
    heartbeatFailedAt: string | null;
}

/** Puts focus back on the button that opened a step once the step closes, so keyboard users keep their place. */
function useReturnFocus(stepOpen: boolean) {
    const trigger = useRef<HTMLButtonElement>(null);
    const wasOpen = useRef(stepOpen);

    useEffect(() => {
        if (wasOpen.current && !stepOpen) trigger.current?.focus();
        wasOpen.current = stepOpen;
    }, [stepOpen]);

    return trigger;
}

const visit = { preserveScroll: true, only: ['summary', 'week'] };

/**
 * The clock card, focal point of Hari ini (docs/desainUI_v3, DESIGN.md: live timer). The feather-mist top holds the
 * eyes, the state, the timer, and the one action that fits it (clock out, continue, move the shift here); forms that
 * open from that action take the full width under it. Then the day line, the day's facts, and on white the clock-in
 * button or the notes about clocking from the web.
 */
export function ClockPanel({ summary, permission, onEnableReminders, heartbeatFailedAt }: Props) {
    const t = useT();
    const locale = useLocale();
    const open = summary.open_shift;
    const mine = open?.on_this_browser ?? false;
    const hasShifts = summary.shifts.length > 0;
    const timerShown = hasShifts || open !== null;
    const eyes = useEyesMotion(timerShown ? eyesFor[summary.status] : 'closed');
    const time = (iso: string | null | undefined) => (iso ? formatTime(iso, locale) : '');
    const regularMinutes = useLiveRegularMinutes(summary);

    const heading = (() => {
        if (!open) return hasShifts ? t('my-day.status.signed_out') : t('my-day.not_clocked_in');
        if (!mine) return t('my-day.elsewhere.heading', { device: open.device_hostname ?? t('my-day.elsewhere.other_device') });
        return t(`my-day.web_status.${open.status}`);
    })();

    const detail = (() => {
        if (!open) {
            const last = summary.shifts.at(-1);
            return last?.clock_out_at ? t('my-day.detail.last_out', { time: time(last.clock_out_at) }) : null;
        }
        if (open.status === 'interrupted') return t('my-day.detail.interrupted_at', { time: time(open.last_seen_at) });
        return t(mine ? 'my-day.detail.since_here' : 'my-day.detail.since', { time: time(open.clock_in_at) });
    })();

    const webOn = summary.web_clock_in_enabled;
    const bottom = !webOn ? 'off' : !open ? 'clock_in' : mine ? 'notes' : null;

    return (
        <section className="card card-clock" aria-labelledby="today-status">
            <div className="px-4 pt-5 pb-5 sm:px-6 sm:pt-6">
                <div className="flex flex-wrap items-center gap-x-5 gap-y-4">
                    <span ref={eyes} className="inline-block flex-none origin-center">
                        <OwlEyes state={timerShown ? eyesFor[summary.status] : 'closed'} size={56} />
                    </span>
                    <div className="min-w-0 flex-1">
                        <h2 id="today-status" className={timerShown ? 'text-[15px] font-semibold text-ink' : 'text-[18px] font-bold text-heading'} aria-live="polite">
                            {heading}
                        </h2>
                        {timerShown && (
                            <p className="m-0 mt-0.5 flex flex-wrap items-baseline gap-x-2.5">
                                <span className="display num text-[38px] text-heading sm:text-[46px]">{formatMinutes(regularMinutes, locale)}</span>
                                <span className="text-sm font-semibold text-muted">{t('my-day.worked_today')}</span>
                            </p>
                        )}
                        {detail && <p className="num m-0 mt-1 text-sm text-muted">{detail}</p>}
                    </div>

                    {webOn &&
                        open &&
                        (!mine ? (
                            <MoveHere hostname={open.device_hostname} status={open.status} />
                        ) : open.status === 'interrupted' ? (
                            <ResumeAction until={open.resume_until} />
                        ) : open.status === 'prompted' ? (
                            <p className="m-0 basis-full font-semibold">{t(open.overtime_refused ? 'my-day.web.answer_prompt_wfh' : 'my-day.web.answer_prompt')}</p>
                        ) : (
                            <ClockOutAction overtime={open.status === 'overtime'} reason={open.overtime?.reason ?? null} />
                        ))}
                </div>

                {webOn && mine && open && (
                    <>
                        {heartbeatFailedAt && open.status !== 'interrupted' && (
                            <Notice tone="danger" className="mt-4">
                                {t('my-day.web.heartbeat_failed', { time: time(heartbeatFailedAt), minutes: summary.rules.interrupted_after_minutes })}
                            </Notice>
                        )}
                        {summary.undo_until && <UndoBar until={summary.undo_until} />}
                    </>
                )}

                {hasShifts && <DayLine summary={summary} />}
            </div>

            {hasShifts && <Facts summary={summary} regularMinutes={regularMinutes} />}

            {bottom && (
                <div className={`border-t bg-surface px-4 py-4 sm:px-6 ${hasShifts ? 'border-line' : 'border-edge'}`}>
                    {bottom === 'off' && <p className="m-0 max-w-[64ch]">{t('my-day.how_to_clock_in')}</p>}
                    {bottom === 'clock_in' && <ClockInAction summary={summary} />}
                    {bottom === 'notes' && open && (
                        <div className="flex flex-col gap-3">
                            {summary.wfh?.timer_missing && open.status !== 'prompted' && <TimerReminder />}
                            {open.status === 'overtime' && summary.presence_check && !summary.presence_check.check_shown_at && (
                                <p className="num m-0 text-sm">{t('my-day.presence.next', { time: time(summary.presence_check.next_check_at) })}</p>
                            )}
                            <WebNotes rules={summary.rules} permission={permission} onEnableReminders={onEnableReminders} />
                        </div>
                    )}
                </div>
            )}
        </section>
    );
}

/** The day in four facts, each in its own column: first clock-in, the 8-hour mark, overtime, and PC diam. */
function Facts({ summary, regularMinutes }: { summary: Summary; regularMinutes: number }) {
    const t = useT();
    const locale = useLocale();
    const first = summary.shifts[0];
    const onlyWeb = summary.shifts.every((shift) => shift.device_id.startsWith('web:'));

    const facts: { key: string; label: string; value: string }[] = [{ key: 'in', label: t('my-day.facts.in'), value: formatTime(first.clock_in_at, locale) }];
    if (summary.is_workday) {
        const value =
            regularMinutes >= summary.regular_limit_minutes
                ? t('my-day.facts.regular_done')
                : summary.open_shift && summary.regular_ends_at
                  ? formatTime(summary.regular_ends_at, locale)
                  : t('my-day.facts.regular_not_yet');
        facts.push({ key: 'mark', label: t('my-day.facts.regular_mark'), value });
    }
    if (summary.overtime_minutes > 0 || !summary.is_workday) {
        facts.push({ key: 'overtime', label: t('my-day.facts.overtime'), value: formatMinutes(summary.overtime_minutes, locale) });
    }
    facts.push({
        key: 'idle',
        label: t('my-day.facts.idle'),
        value: summary.idle_periods.length > 0 ? formatMinutes(summary.idle_minutes, locale) : onlyWeb ? t('my-day.facts.idle_web') : t('my-day.facts.idle_none'),
    });

    return (
        <dl className={`m-0 grid grid-cols-2 border-t border-edge bg-surface ${facts.length === 4 ? 'sm:grid-cols-4' : 'sm:grid-cols-3'}`}>
            {facts.map((fact, i) => (
                <div
                    key={fact.key}
                    className={`min-w-0 px-4 py-3 sm:px-6 ${i % 2 === 1 ? 'border-l border-line' : ''} ${i >= 2 ? 'border-t border-line sm:border-t-0' : ''} ${i >= 1 ? 'sm:border-l' : ''}`}
                >
                    <dt className="text-[13px] text-muted">{fact.label}</dt>
                    <dd className="num m-0 font-semibold break-words">{fact.value}</dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * The server total plus the minutes since it arrived, while a shift is counting regular time (DESIGN.md: live
 * timer). The server total replaces it on every heartbeat, so the number never drifts; it stops at the day's limit
 * because time after the mark is overtime, which the server reports on its own.
 */
function useLiveRegularMinutes(summary: Summary): number {
    const counting = summary.open_shift?.status === 'open' && summary.is_workday;
    const now = useNow(30_000, counting);
    const [loadedAt, setLoadedAt] = useState(() => Date.now());

    useEffect(() => setLoadedAt(Date.now()), [summary]);

    if (!counting) return summary.regular_minutes;

    const extra = Math.max(0, Math.floor((now - loadedAt) / 60_000));
    return Math.min(summary.regular_limit_minutes, summary.regular_minutes + extra);
}

function ClockInAction({ summary }: { summary: Summary }) {
    const t = useT();
    const [askReason, setAskReason] = useState(false);
    const trigger = useReturnFocus(askReason);
    const form = useForm({ reason: '' });
    const clockIn = (event?: FormEvent) => {
        event?.preventDefault();
        form.post(route('web-clock.clock-in'), { ...visit, onSuccess: () => setAskReason(false) });
    };

    const clockError = errorText(t, (form.errors as Record<string, string | undefined>).clock, { device: summary.open_shift?.device_hostname ?? '' });

    if (!summary.is_workday && askReason) {
        const tooShort = form.data.reason.trim().length < summary.rules.reason_min_length;

        return (
            <form onSubmit={clockIn} className="flex max-w-[520px] flex-col gap-3">
                <p className="m-0 font-semibold">{t('my-day.clock_in.non_workday')}</p>
                <TextAreaField
                    autoFocus
                    label={t('my-day.clock_in.reason_label')}
                    help={t('my-day.reason_help')}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    error={form.errors.reason}
                    maxLength={2000}
                    required
                />
                {clockError && <Notice tone="danger">{clockError}</Notice>}
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <button type="submit" className="btn btn-primary" disabled={form.processing || tooShort}>
                        {form.processing ? t('my-day.saving') : t('my-day.clock_in.start_overtime')}
                    </button>
                    <button type="button" className="btn btn-quiet" onClick={() => setAskReason(false)}>
                        {t('my-day.back')}
                    </button>
                </div>
            </form>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
                <button
                    ref={trigger}
                    type="button"
                    className="btn btn-primary min-h-[52px] flex-none px-7 text-[17px] whitespace-nowrap"
                    disabled={form.processing}
                    onClick={() => (summary.is_workday ? clockIn() : setAskReason(true))}
                >
                    <SignIn weight="bold" size={20} aria-hidden />
                    {form.processing ? t('my-day.saving') : t('my-day.clock_in.button')}
                </button>
                <span className="text-sm text-muted">{summary.is_workday ? t('my-day.clock_in.hint') : t('my-day.clock_in.hint_non_workday')}</span>
            </div>
            {summary.rules.marks_web_shifts && !summary.wfh && <p className="m-0 max-w-[64ch] text-sm text-muted">{t('my-day.clock_in.hint_marked')}</p>}
            {clockError && <Notice tone="danger">{clockError}</Notice>}
        </div>
    );
}

function UndoBar({ until }: { until: string }) {
    const t = useT();
    const now = useNow(1000);
    const form = useForm({});
    const left = Math.max(0, Math.ceil((new Date(until).getTime() - now) / 1000));

    if (left === 0) return null;

    const label = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;

    return (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-line-strong bg-surface px-4 py-3" role="status">
            <span className="text-sm font-semibold">{t('my-day.undo.text')}</span>
            <button type="button" className="btn btn-secondary btn-sm num min-h-[44px]" disabled={form.processing} onClick={() => form.post(route('web-clock.cancel'), visit)}>
                {t('my-day.undo.button', { time: label })}
            </button>
            {(form.errors as Record<string, string>).clock && <p className="error-text m-0 w-full">{errorText(t, (form.errors as Record<string, string>).clock)}</p>}
        </div>
    );
}

function MoveHere({ hostname, status }: { hostname: string | null; status: string }) {
    const t = useT();
    const [confirm, setConfirm] = useState(false);
    const trigger = useReturnFocus(confirm);
    const form = useForm({});
    const device = hostname ?? t('my-day.elsewhere.other_device');
    const questionId = useId();
    const questionRef = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        if (confirm) questionRef.current?.focus();
    }, [confirm]);

    return (
        <>
            {!confirm && (
                <button ref={trigger} type="button" className="btn btn-secondary w-full bg-surface sm:w-auto" onClick={() => setConfirm(true)}>
                    <ArrowsLeftRight weight="bold" size={18} aria-hidden />
                    {t('my-day.elsewhere.move')}
                </button>
            )}
            <p className="m-0 basis-full text-sm">{status === 'prompted' ? t('my-day.elsewhere.prompted', { device }) : t('my-day.elsewhere.lead', { device })}</p>
            {confirm && (
                <div role="group" aria-labelledby={questionId} className="flex basis-full flex-col gap-3 rounded-md border border-line-strong bg-surface px-4 py-4">
                    <p id={questionId} ref={questionRef} tabIndex={-1} className="m-0 font-semibold">
                        {t('my-day.elsewhere.confirm', { device })}
                    </p>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <button type="button" className="btn btn-primary" disabled={form.processing} onClick={() => form.post(route('web-clock.move'), visit)}>
                            {form.processing ? t('my-day.saving') : t('my-day.elsewhere.yes')}
                        </button>
                        <button type="button" className="btn btn-secondary" onClick={() => setConfirm(false)}>
                            {t('my-day.elsewhere.no')}
                        </button>
                    </div>
                    {(form.errors as Record<string, string>).clock && <Notice tone="danger">{errorText(t, (form.errors as Record<string, string>).clock, { device })}</Notice>}
                </div>
            )}
        </>
    );
}

/** D31, W10: from a browser on a day worked from home, the task timer is what shows the work. */
function TimerReminder() {
    const t = useT();

    return (
        <Notice className="max-w-[64ch]">
            <p className="m-0">{t('my-day.wfh.timer_missing')}</p>
            <Link href={route('projects.mine')} className="link mt-1 inline-flex min-h-11 items-center font-semibold">
                {t('my-day.wfh.open_tasks')}
            </Link>
        </Notice>
    );
}

function ResumeAction({ until }: { until: string | null }) {
    const t = useT();
    const locale = useLocale();
    const form = useForm({});

    return (
        <div className="flex w-full flex-col items-stretch gap-1.5 sm:w-auto sm:items-end">
            <button type="button" className="btn btn-primary" disabled={form.processing} onClick={() => form.post(route('web-clock.resume'), visit)}>
                {form.processing ? t('my-day.saving') : t('my-day.resume.button')}
            </button>
            {until && <p className="num m-0 text-sm">{t('my-day.resume.until', { time: formatTime(until, locale) })}</p>}
            {(form.errors as Record<string, string>).clock && <Notice tone="danger">{errorText(t, (form.errors as Record<string, string>).clock)}</Notice>}
        </div>
    );
}

function ClockOutAction({ overtime, reason }: { overtime: boolean; reason: string | null }) {
    const t = useT();
    const [step, setStep] = useState<'button' | 'report'>('button');
    const trigger = useReturnFocus(step === 'report');
    const form = useForm({ work_report: '' });
    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        form.post(route('web-clock.clock-out'), { ...visit, onSuccess: () => setStep('button') });
    };

    if (overtime && step === 'report') {
        return (
            <form onSubmit={submit} className="flex max-w-[560px] basis-full flex-col gap-3">
                {reason && <p className="m-0 border-l-2 border-line-strong pl-3 text-sm text-muted">{t('my-day.report.your_reason', { reason })}</p>}
                <TextAreaField
                    autoFocus
                    label={t('my-day.report.label')}
                    help={t('my-day.clock_out.report_later')}
                    value={form.data.work_report}
                    onChange={(e) => form.setData('work_report', e.target.value)}
                    error={form.errors.work_report}
                    maxLength={5000}
                />
                {(form.errors as Record<string, string>).clock && <Notice tone="danger">{errorText(t, (form.errors as Record<string, string>).clock)}</Notice>}
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <button type="submit" className="btn btn-primary" disabled={form.processing}>
                        {form.processing ? t('my-day.saving') : t('my-day.clock_out.button')}
                    </button>
                    <button type="button" className="btn btn-quiet" onClick={() => setStep('button')}>
                        {t('my-day.back')}
                    </button>
                </div>
            </form>
        );
    }

    return (
        <div className="flex w-full flex-col items-stretch gap-1.5 sm:w-auto sm:items-end">
            <button ref={trigger} type="button" className="btn btn-secondary bg-surface" disabled={form.processing} onClick={() => (overtime ? setStep('report') : submit())}>
                <SignOut weight="bold" size={18} aria-hidden />
                {form.processing ? t('my-day.saving') : t('my-day.clock_out.button')}
            </button>
            {(form.errors as Record<string, string>).clock && <Notice tone="danger">{errorText(t, (form.errors as Record<string, string>).clock)}</Notice>}
        </div>
    );
}

/**
 * How the web clock works: read once, so it folds away behind "Cara kerja absen dari web". Turning reminders on stays
 * visible, because a missed 8-hour reminder costs regular time.
 */
function WebNotes({ rules, permission, onEnableReminders }: { rules: Summary['rules']; permission: ReminderPermission; onEnableReminders: () => void }) {
    const t = useT();

    return (
        <div className="flex flex-col gap-2 text-sm">
            {permission === 'default' && (
                <button type="button" className="btn btn-secondary btn-sm min-h-11 self-start" onClick={onEnableReminders}>
                    <Bell weight="bold" size={16} aria-hidden />
                    {t('my-day.reminders.enable')}
                </button>
            )}
            <details>
                <summary className="inline-flex min-h-11 cursor-pointer list-none items-center gap-1.5 font-semibold text-teal-text [&::-webkit-details-marker]:hidden">
                    <Info weight="bold" size={16} aria-hidden />
                    <span className="underline underline-offset-[3px]">{t('my-day.web.how_it_works')}</span>
                </summary>
                <div className="flex max-w-[64ch] flex-col gap-2 pt-1 pb-1">
                    <p className="m-0">{t('my-day.web.heartbeat_note', { minutes: rules.resume_window_minutes })}</p>
                    <p className="m-0">{t('my-day.web.no_idle_note', { minutes: rules.presence_check_minutes })}</p>
                    {rules.marks_web_shifts && <p className="m-0">{t('my-day.web.mark_note')}</p>}
                    {permission === 'unsupported' && <p className="m-0">{t('my-day.reminders.unsupported')}</p>}
                    {permission === 'granted' && (
                        <p className="m-0 flex items-center gap-1.5 font-semibold">
                            <Bell weight="bold" size={16} aria-hidden />
                            {t('my-day.reminders.on')}
                        </p>
                    )}
                    {permission === 'denied' && (
                        <p className="m-0 flex items-center gap-1.5">
                            <BellSlash weight="bold" size={16} aria-hidden />
                            {t('my-day.reminders.blocked')}
                        </p>
                    )}
                </div>
            </details>
        </div>
    );
}
