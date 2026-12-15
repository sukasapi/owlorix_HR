import AppShell from '@/layouts/AppShell';
import { navIcons } from '@/layouts/navIcons';
import { useT } from '@/lib/i18n';
import type { NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { CaretRight } from '@phosphor-icons/react';

interface Props {
    /** Admin pages this person can open, by section (documents, system, project) */
    sections: Record<string, NavItem[]>;
}

const ORDER = ['documents', 'system', 'project'];

/**
 * Two columns on a wide screen, each section placed in the shorter column so far (owner, 2026-12-15: a short section
 * next to a long one left a large empty gap under it in a row grid). The heading counts as one row.
 */
function columnsOf(keys: string[], sections: Record<string, NavItem[]>): [string[], string[]] {
    const columns: [string[], string[]] = [[], []];
    const heights = [0, 0];

    for (const key of keys) {
        const target = heights[1] < heights[0] ? 1 : 0;
        columns[target].push(key);
        heights[target] += sections[key].length + 1;
    }

    return columns;
}

/** Pengaturan: one door to every admin page, so the menu stays short (docs/desainUI_v2, layout A). */
export default function SettingsHub({ sections }: Props) {
    const t = useT();
    const keys = ORDER.filter((key) => sections[key]?.length);
    const columns = columnsOf(keys, sections);

    return (
        <AppShell title={t('settings-hub.title')}>
            <header className="mb-8">
                <h1 className="h1">{t('settings-hub.title')}</h1>
                <p className="m-0 mt-1.5 text-muted">{t('settings-hub.lead')}</p>
            </header>

            {/* Below lg the column wrappers dissolve (display: contents) and `order` keeps Dokumen, Sistem, Proyek */}
            <div className="flex flex-col gap-8 lg:grid lg:grid-cols-2 lg:items-start lg:gap-x-10">
                {columns.map((column, index) => (
                    <div key={index} className="contents lg:flex lg:flex-col lg:gap-8">
                        {column.map((key) => (
                            <section key={key} aria-labelledby={`settings-${key}`} style={{ order: keys.indexOf(key) }}>
                                <h2 id={`settings-${key}`} className="h2 mb-3">
                                    {t(`settings-hub.sections.${key}`)}
                                </h2>
                                <ul className="card rows m-0 list-none overflow-hidden p-0">
                                    {sections[key].map((item) => {
                                        const Icon = navIcons[item.key];
                                        return (
                                            <li key={item.key}>
                                                <Link href={item.href} className="flex min-h-[64px] items-center gap-4 px-5 py-3.5 hover:bg-[color-mix(in_srgb,var(--selected)_55%,transparent)]">
                                                    {Icon && <Icon weight="bold" size={20} aria-hidden className="flex-none text-heading" />}
                                                    <span className="flex min-w-0 flex-1 flex-col">
                                                        <span className="font-semibold">{t(`common.nav.${item.key}`)}</span>
                                                        <span className="text-sm text-muted">{t(`settings-hub.items.${item.key}`)}</span>
                                                    </span>
                                                    <CaretRight weight="bold" size={16} aria-hidden className="flex-none text-muted" />
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </section>
                        ))}
                    </div>
                ))}
            </div>
        </AppShell>
    );
}
