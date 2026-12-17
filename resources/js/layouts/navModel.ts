import type { NavGroup, NavItem } from '@/types';

/** The group pinned to the bottom of the menu (Pengaturan, Panduan); it has no heading of its own. */
export const PINNED_GROUP = 'more';

export function isCurrent(url: string, href: string) {
    const path = url.split('?')[0];
    return href === '/' ? path === '/' : path === href || path.startsWith(`${href}/`);
}

/** How closely an item's own page or one of its tabs matches the address: the longest matching address, 0 for none. */
function matchLength(url: string, item: NavItem): number {
    const hrefs = [item.href, ...(item.children ?? []).map((child) => child.href)];
    return Math.max(0, ...hrefs.filter((href) => isCurrent(url, href)).map((href) => href.length));
}

/**
 * The one menu item of the open page: the item whose page or tab matches the address most closely. Without this
 * "/cuti/persetujuan" lit both "Cuti & izin" (at "/cuti") and Persetujuan (whose tab it is).
 */
export function currentItemKey(groups: NavGroup[], url: string): string | null {
    let best: { key: string; length: number } | null = null;
    for (const item of groups.flatMap((group) => group.items)) {
        const length = matchLength(url, item);
        if (length > 0 && (best === null || length > best.length)) best = { key: item.key, length };
    }
    return best?.key ?? null;
}

/** Keys whose badge counts toward an item: its tabs, or the item itself. */
export function badgeKeys(item: NavItem): string[] {
    return item.children?.length ? [...new Set(item.children.map((child) => child.key))] : [item.key];
}

export function badgeCount(item: NavItem, badges: Record<string, number>) {
    return badgeKeys(item).reduce((sum, key) => sum + (badges[key] ?? 0), 0);
}

/**
 * The open tab of an item: the tab whose address matches the page most closely, so "/tim-hari-ini/pc-diam" opens
 * "PC diam" and not "Papan hari ini" at "/tim-hari-ini".
 */
export function currentChild(item: NavItem, url: string): NavItem | null {
    return (item.children ?? []).filter((child) => isCurrent(url, child.href)).sort((a, b) => b.href.length - a.href.length)[0] ?? null;
}

/** The item with tabs that holds the open page, if any: its tabs (or the Pengaturan crumb) sit above the page. */
export function currentSection(groups: NavGroup[], url: string): NavItem | null {
    for (const group of groups) {
        for (const item of group.items) {
            if (item.children?.length && item.children.some((child) => isCurrent(url, child.href))) return item;
        }
    }
    return null;
}
