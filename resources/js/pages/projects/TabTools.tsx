import { type ReactNode, useId } from 'react';

/**
 * The buttons of a project tab, above its cards and on the right (docs/desainUI_v3, pictures 11 to 14). On a phone
 * they share the full width.
 */
export function TabTools({ children }: { children: ReactNode }) {
    return <div className="mb-3 flex flex-wrap gap-2.5 sm:justify-end [&>*]:max-sm:grow">{children}</div>;
}

/** A filter above a list: the chosen option is its own label, so the visible label is for screen readers only. */
export function ToolSelect({ label, value, onChange, children }: { label: string; value: string; onChange: (value: string) => void; children: ReactNode }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <select id={id} className="input font-medium sm:w-auto sm:max-w-[16rem]" value={value} onChange={(e) => onChange(e.target.value)}>
                {children}
            </select>
        </div>
    );
}
