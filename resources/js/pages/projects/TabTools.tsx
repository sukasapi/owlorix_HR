import type { ReactNode } from 'react';

/**
 * The buttons of a project tab, above its cards and on the right (docs/desainUI_v3, pictures 11 to 14). On a phone
 * they share the full width.
 */
export function TabTools({ children }: { children: ReactNode }) {
    return <div className="mb-3 flex flex-wrap gap-2.5 sm:justify-end [&>*]:max-sm:grow">{children}</div>;
}
