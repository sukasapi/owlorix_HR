import { formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { ChatCircle, Coffee, Headphones, type Icon, UsersThree } from '@phosphor-icons/react';
import type { StatusKey, StudioPerson } from './types';

/** Each icon is what the status looks like in the room: free to talk, headphones on, with others, at the coffee. */
export const STATUS_ICON: Record<StatusKey, Icon> = {
    available: ChatCircle,
    focus: Headphones,
    meeting: UsersThree,
    break: Coffee,
};

/** Focus and Rapat carry the soft fill, because those two ask others to wait; the word always says which it is. */
export function StatusLabel({ status }: { status: NonNullable<StudioPerson['status']> }) {
    const t = useT();
    const locale = useLocale();
    const StatusIcon = STATUS_ICON[status.key];
    const asksToWait = status.key === 'focus' || status.key === 'meeting';

    return (
        <span className={`chip ${asksToWait ? 'chip-info' : ''}`}>
            <StatusIcon weight="bold" size={16} aria-hidden className="text-teal-text" />
            {t(`studio.status.${status.key}`)}
            {status.until_at && <span className="num font-medium">{t('studio.status.until', { time: formatTime(status.until_at, locale) })}</span>}
        </span>
    );
}
