import { formatShortDate, formatTime } from '@/lib/format';
import type { Translate } from '@/lib/i18n';
import type { Locale } from '@/types';
import type { Schedule } from './types';

/** The whole span of a jadwal in one line: "Rab, 16 Des, 10.00 sampai 11.30" or "Sen, 14 Des sampai Jum, 8 Jan". */
export function describeWhen(schedule: Schedule, locale: Locale, t: Translate): string {
    const sameDay = schedule.starts_on === schedule.ends_on;
    const start = formatShortDate(schedule.starts_on, locale);

    if (!schedule.starts_at) {
        return sameDay ? `${start}, ${t('schedules.item.all_day')}` : t('schedules.item.time_range', { start, end: formatShortDate(schedule.ends_on, locale) });
    }

    const startTime = formatTime(schedule.starts_at, locale);
    if (sameDay) {
        return schedule.ends_at ? `${start}, ${t('schedules.item.time_range', { start: startTime, end: formatTime(schedule.ends_at, locale) })}` : `${start}, ${startTime}`;
    }

    const end = formatShortDate(schedule.ends_on, locale);
    return t('schedules.item.time_range', { start: `${start} ${startTime}`, end: schedule.ends_at ? `${end} ${formatTime(schedule.ends_at, locale)}` : end });
}

/** What a jadwal row on one day of the board says about time; the day itself is the row's heading. */
export function describeOnDay(schedule: Schedule & { ongoing?: boolean }, locale: Locale, t: Translate): string {
    const sameDay = schedule.starts_on === schedule.ends_on;
    const end = formatShortDate(schedule.ends_on, locale);

    if (schedule.ongoing) return t('schedules.item.running_until', { date: end });

    if (!schedule.starts_at) return sameDay ? t('schedules.item.all_day') : t('schedules.item.until_date', { date: end });

    const startTime = formatTime(schedule.starts_at, locale);
    if (!sameDay) return `${startTime}, ${t('schedules.item.until_date', { date: end })}`;

    return schedule.ends_at ? t('schedules.item.time_range', { start: startTime, end: formatTime(schedule.ends_at, locale) }) : startTime;
}

/**
 * A jadwal's time as the first column of an agenda row: the start ("16.00") with the end under it ("s.d. 17.40"), or
 * "Sepanjang hari" and "Berjalan" for jadwal without a time or started on an earlier day.
 */
export function timeColumn(schedule: Schedule & { ongoing?: boolean }, locale: Locale, t: Translate): { main: string; sub?: string } {
    const sameDay = schedule.starts_on === schedule.ends_on;
    const untilDate = t('schedules.item.until_short', { time: formatShortDate(schedule.ends_on, locale) });

    if (schedule.ongoing) return { main: t('schedules.item.ongoing'), sub: untilDate };
    if (!schedule.starts_at) return { main: t('schedules.item.all_day'), sub: sameDay ? undefined : untilDate };

    const sub = !sameDay ? untilDate : schedule.ends_at ? t('schedules.item.until_short', { time: formatTime(schedule.ends_at, locale) }) : undefined;
    return { main: formatTime(schedule.starts_at, locale), sub };
}
