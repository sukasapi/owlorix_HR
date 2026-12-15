import { useT } from '@/lib/i18n';

/** Gold count next to a menu item or the bell: gold means something waits for this person (DESIGN.md). */
export function CountBadge({ count, className = '', label }: { count: number; className?: string; label?: string }) {
    const t = useT();

    if (count <= 0) return null;

    return (
        <span className={`inline-flex ${className}`}>
            <span aria-hidden className="num inline-flex h-[20px] min-w-[20px] items-center justify-center rounded-full bg-gold px-1.5 text-xs leading-none font-bold text-[#1A1A2E]">
                {count > 99 ? '99+' : count}
            </span>
            <span className="sr-only">{label ?? t('common.nav.group_badge', { count })}</span>
        </span>
    );
}
