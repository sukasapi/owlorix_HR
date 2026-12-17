import { Card, CardBand } from '@/components/ui/Card';
import AppShell from '@/layouts/AppShell';
import { formatLongDate, formatMinutes, formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { WeekTargetCard } from '@/components/WeekTarget';
import type { DayVerdict, SharedProps } from '@/types';
import { usePage, usePoll } from '@inertiajs/react';
import { CheckCircle, HourglassMedium, HouseLine, Warning } from '@phosphor-icons/react';
import { useEffect } from 'react';
import { ClockPanel } from './ClockPanel';
import { NeedsYou } from './NeedsYou';
import { useNotificationPermission, useNow, useRepeatingReminder, useWebHeartbeat } from './hooks';
import { PresenceCard, PromptCard, presenceDue } from './PromptCards';
import type { MyDayProps, Shift } from './types';
import { WeekBoard } from './WeekBoard';

/**
 * Hari ini (docs/desainUI_v3): the date in the page strip, then cards. Wide screens: the clock card and the Agenda on
 * the left, Perlu kamu, Minggu ini, and Shift hari ini on the right. Phones: the clock, Perlu kamu, Agenda, then the
 * rest, so the two things that need an answer come first. Questions that need an answer now (8-hour prompt, "Masih
 * lembur?") sit above everything while they wait. Clocking in works here and in the desktop app (docs/02 3.11).
 */
export default function MyDay({ summary, day, week, idle_questions }: MyDayProps) {
    const t = useT();
    const locale = useLocale();
    const open = summary.open_shift;
    const mine = summary.web_clock_in_enabled && Boolean(open?.on_this_browser);
    const live = summary.status !== 'signed_out';
    const now = useNow(15_000, mine);
    const [permission, requestPermission] = useNotificationPermission();

    const heartbeatFailedAt = useWebHeartbeat(mine, summary.rules.heartbeat_seconds);

    // A shift on another device still updates here; the poll may pause in a hidden tab, the heartbeat above may not
    const poll = usePoll(60_000, { only: ['summary', 'week', 'idle_questions'] }, { autoStart: false });
    useEffect(() => {
        if (live && !mine) poll.start();
        else poll.stop();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [live, mine]);

    const prompted = mine && open?.status === 'prompted' ? open : null;
    const presence = mine ? presenceDue(summary, now) : null;
    // Absen masuk, Lanjutkan, or a question card: then Masuk in the Agenda steps down to secondary (one primary per screen)
    const clockHasPrimary = (!open && summary.web_clock_in_enabled) || (mine && open?.status === 'interrupted') || prompted !== null || presence !== null;

    useRepeatingReminder(
        prompted ? `prompt-${prompted.id}` : null,
        t('my-day.prompt.title'),
        t(prompted?.overtime_refused ? 'my-day.reminders.prompt_body_wfh' : 'my-day.reminders.prompt_body', { time: prompted?.prompt_deadline_at ? formatTime(prompted.prompt_deadline_at, locale) : '' }),
        summary.rules.prompt_repeat_minutes,
        permission,
    );
    useRepeatingReminder(
        presence ? `presence-${presence.next_check_at}` : null,
        t('my-day.presence.title'),
        t('my-day.reminders.presence_body'),
        summary.rules.prompt_repeat_minutes,
        permission,
    );

    const hasShifts = summary.shifts.length > 0;
    const permissions = usePage<SharedProps>().props.auth?.permissions ?? [];
    const seesProjects = permissions.includes('projects.view') || permissions.includes('projects.manage');

    return (
        <AppShell
            title={t('my-day.title')}
            header={{
                title: formatLongDate(summary.date, locale),
                line: (
                    <>
                        <DayLineText day={day} webEnabled={summary.web_clock_in_enabled} />
                        {summary.wfh && (
                            <p className="m-0 mt-1 flex items-start gap-2 font-semibold text-ink">
                                <HouseLine weight="bold" size={18} className="mt-[3px] flex-none text-teal-text" aria-hidden />
                                {summary.wfh.approved_by
                                    ? t('my-day.wfh.today', {
                                          name: summary.wfh.approved_by,
                                      })
                                    : t('my-day.wfh.today_plain')}
                            </p>
                        )}
                    </>
                ),
            }}
        >
            {(prompted || presence) && (
                <div className="mb-4 flex flex-col gap-4">
                    {prompted && (
                        <PromptCard
                            shift={prompted}
                            repeatMinutes={summary.rules.prompt_repeat_minutes}
                            reasonMin={summary.rules.reason_min_length}
                        />
                    )}
                    {presence && (
                        <PresenceCard
                            check={presence}
                            answerMinutes={summary.rules.presence_answer_minutes}
                            checkMinutes={summary.rules.presence_check_minutes}
                        />
                    )}
                </div>
            )}

            {/* Two columns from xl; below that the columns dissolve and `order` sets the phone sequence */}
            <div className="flex flex-col gap-3 sm:gap-4 xl:grid xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start">
                <div className="contents xl:flex xl:min-w-0 xl:flex-col xl:gap-4">
                    <div className="order-1 min-w-0">
                        <ClockPanel
                            summary={summary}
                            permission={permission}
                            onEnableReminders={requestPermission}
                            heartbeatFailedAt={heartbeatFailedAt}
                        />
                    </div>
                    {/* What is due this week, right under the clock: the reason people open Hari ini in the morning (docs/21) */}
                    {seesProjects && (
                        <div className="order-3 min-w-0">
                            <WeekBoard joinLook={clockHasPrimary ? 'secondary' : 'primary'} />
                        </div>
                    )}
                </div>
                <div className="contents xl:flex xl:min-w-0 xl:flex-col xl:gap-4">
                    <div className="order-2 min-w-0">
                        <NeedsYou
                            reports={summary.reports_due}
                            claims={summary.late_claims}
                            questions={idle_questions ?? []}
                            reasonMin={summary.rules.reason_min_length}
                            webEnabled={summary.web_clock_in_enabled}
                        />
                    </div>
                    {week && (
                        <div className="order-4 min-w-0">
                            <WeekTargetCard week={week} />
                        </div>
                    )}
                    {hasShifts && (
                        <div className="order-5 min-w-0">
                            <ShiftsToday summary={summary} />
                        </div>
                    )}
                </div>
            </div>
        </AppShell>
    );
}

/** Under the date: what kind of day it is, in one line (the calendar card of the old layout). */
function DayLineText({ day, webEnabled }: { day: DayVerdict; webEnabled: boolean }) {
    const t = useT();

    const calendarLine = (() => {
        if (day.source === 'opened') return t('my-day.opened_note');
        if (day.source === 'calendar' && day.label) {
            const key = day.calendar_type === 'holiday' ? 'holiday' : day.calendar_type === 'studio_day_off' ? 'studio_day_off' : 'studio_workday';
            return t(`my-day.${key}`, { name: day.label });
        }
        return null;
    })();

    return (
        <p className="m-0 max-w-[80ch]">
            <strong>{day.is_workday ? t('my-day.workday') : t('my-day.non_workday')}.</strong> {calendarLine && <>{calendarLine}. </>}
            {day.is_workday ? t('my-day.regular_rule') : webEnabled ? t('my-day.non_workday_note_web') : t('my-day.non_workday_note')}
        </p>
    );
}

/** Every shift of the day with its record, then the PC diam periods: the detail behind the facts on the clock card. */
function ShiftsToday({ summary }: { summary: MyDayProps['summary'] }) {
    const t = useT();
    const locale = useLocale();
    const time = (iso: string | null) => (iso ? formatTime(iso, locale) : '');
    const anyWebShift = summary.shifts.some((shift) => shift.device_id.startsWith('web:'));

    return (
        <Card title={t('my-day.shifts_heading')} count={summary.shifts.length > 1 ? summary.shifts.length : undefined}>
            <ul className="card-rows">
                {summary.shifts.map((shift) => (
                    <li key={shift.id} className="card-row flex flex-col gap-1.5">
                        <span className="num font-semibold">
                            {t('my-day.shift_row', {
                                start: time(shift.clock_in_at),
                                end: shift.clock_out_at ? time(shift.clock_out_at) : t('my-day.shift_running'),
                            })}
                        </span>
                        <span className="num flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-muted">
                            <span>
                                {t('my-day.shift_regular', {
                                    duration: formatMinutes(shift.regular_minutes, locale),
                                })}
                            </span>
                            {shift.overtime_minutes > 0 && (
                                <span>
                                    {t('my-day.shift_overtime', {
                                        duration: formatMinutes(shift.overtime_minutes, locale),
                                    })}
                                </span>
                            )}
                            {shift.interruption_minutes > 0 && (
                                <span>
                                    {t('my-day.shift_interrupted', {
                                        duration: formatMinutes(shift.interruption_minutes, locale),
                                    })}
                                </span>
                            )}
                        </span>
                        <ShiftChips shift={shift} />
                    </li>
                ))}
            </ul>

            <CardBand id="today-idle" title={t('my-day.idle_heading')} />
            {summary.idle_periods.length === 0 ? (
                <p className="card-row m-0 text-sm text-muted">{anyWebShift ? t('my-day.idle_none_web') : t('my-day.idle_none')}</p>
            ) : (
                <ul className="card-rows" aria-labelledby="today-idle">
                    {summary.idle_periods.map((period) => (
                        <li
                            key={`${period.shift_id}-${period.started_at}`}
                            className="card-row grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1"
                        >
                            <span className="num">
                                {t('my-day.idle_row', {
                                    start: time(period.started_at),
                                    end: period.ended_at ? time(period.ended_at) : t('my-day.idle_open'),
                                })}
                            </span>
                            <span className="num text-sm text-muted">{formatMinutes(period.minutes, locale)}</span>
                            <span className={`chip col-span-2 justify-self-start ${period.tag ? 'chip-info' : 'text-muted'}`}>
                                {period.tag ? t(`my-day.idle_tags.${period.tag}`) : t('my-day.idle_untagged')}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <p className="card-foot m-0">{t('my-day.idle_note')}</p>
        </Card>
    );
}

function ShiftChips({ shift }: { shift: Shift }) {
    const t = useT();
    const chips: {
        key: string;
        label: string;
        tone: string;
        icon: typeof CheckCircle;
    }[] = [];

    if (shift.status === 'needs_review')
        chips.push({
            key: 'review',
            label: t('my-day.shift_flags.needs_review'),
            tone: 'chip-bad',
            icon: Warning,
        });
    if (shift.flags.includes('clock_mismatch'))
        chips.push({
            key: 'clock',
            label: t('my-day.shift_flags.clock_mismatch'),
            tone: 'chip-bad',
            icon: Warning,
        });
    if (shift.flags.includes('gap_unverified'))
        chips.push({
            key: 'gap',
            label: t('my-day.shift_flags.gap_unverified'),
            tone: '',
            icon: Warning,
        });
    if (shift.report_due)
        chips.push({
            key: 'report',
            label: t('my-day.shift_flags.report_due'),
            tone: 'chip-pending',
            icon: HourglassMedium,
        });
    if (shift.is_short)
        chips.push({
            key: 'short',
            label: t('my-day.shift_flags.short'),
            tone: '',
            icon: Warning,
        });
    if (shift.overtime?.status) {
        const tone = shift.overtime.status === 'approved' ? 'chip-ok' : shift.overtime.status === 'rejected' ? 'chip-bad' : 'chip-pending';
        const icon = shift.overtime.status === 'pending' ? HourglassMedium : shift.overtime.status === 'approved' ? CheckCircle : Warning;
        chips.push({
            key: 'ot',
            label: t(`my-day.overtime_status.${shift.overtime.status}`),
            tone,
            icon,
        });
    }

    if (chips.length === 0) return null;

    return (
        <span className="flex flex-wrap gap-x-4 gap-y-1.5">
            {chips.map(({ key, label, tone, icon: Icon }) => (
                <span key={key} className={`chip ${tone} whitespace-normal`}>
                    <Icon weight="bold" size={15} aria-hidden />
                    {label}
                </span>
            ))}
        </span>
    );
}
