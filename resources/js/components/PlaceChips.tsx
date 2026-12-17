import { useT } from '@/lib/i18n';
import { Browser, HouseLine } from '@phosphor-icons/react';

export type LocationFlag = 'web_without_wfh' | 'wfh_no_timer';

/** Permission to work from home that day. Says where the person may work, never that they are away. */
export function WfhChip({ className = '' }: { className?: string }) {
    const t = useT();

    return (
        <span className={`chip chip-info ${className}`}>
            <HouseLine weight="bold" size={15} aria-hidden />
            {t('common.place.wfh')}
        </span>
    );
}

/**
 * A browser shift marked for a lead to look at (docs/02 3.13). It stays a plain chip without a warning color:
 * the mark is information to check, not a violation.
 */
export function LocationMarkChip({ flag, reviewed, className = '' }: { flag: LocationFlag; reviewed: boolean; className?: string }) {
    const t = useT();

    return (
        <span className={`chip whitespace-normal ${className}`}>
            <Browser weight="bold" size={15} aria-hidden className="flex-none" />
            {t('common.place.mark', { label: t(`common.place.flags.${flag}`), state: t(reviewed ? 'common.place.reviewed' : 'common.place.not_reviewed') })}
        </span>
    );
}
