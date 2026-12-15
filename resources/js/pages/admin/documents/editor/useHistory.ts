import { useCallback, useRef, useState } from 'react';

const LIMIT = 100;
/** Edits with the same merge key within this time count as one step (typing, nudging with arrow keys). */
const MERGE_MS = 900;

interface State<T> {
    past: T[];
    present: T;
    future: T[];
}

/**
 * Undo and redo for the editor. `set` records a step; `live` changes the present without one (a drag in progress),
 * after `checkpoint` saved where the drag started, so one drag is one undo step.
 */
export function useHistory<T>(initial: T) {
    const [state, setState] = useState<State<T>>({ past: [], present: initial, future: [] });
    const merge = useRef<{ key: string; at: number } | null>(null);

    const set = useCallback((update: (current: T) => T, mergeKey?: string) => {
        const now = Date.now();
        const joins = mergeKey !== undefined && merge.current?.key === mergeKey && now - merge.current.at < MERGE_MS;
        merge.current = mergeKey !== undefined ? { key: mergeKey, at: now } : null;

        setState((s) => {
            const next = update(s.present);
            if (next === s.present) return s;
            return joins ? { ...s, present: next, future: [] } : { past: [...s.past, s.present].slice(-LIMIT), present: next, future: [] };
        });
    }, []);

    const checkpoint = useCallback(() => {
        merge.current = null;
        setState((s) => ({ past: [...s.past, s.present].slice(-LIMIT), present: s.present, future: [] }));
    }, []);

    const live = useCallback((update: (current: T) => T) => {
        setState((s) => ({ ...s, present: update(s.present) }));
    }, []);

    /** Drops a checkpoint that ended up changing nothing (a click without a drag). */
    const settle = useCallback(() => {
        setState((s) => (s.past.length > 0 && s.past[s.past.length - 1] === s.present ? { ...s, past: s.past.slice(0, -1) } : s));
    }, []);

    const undo = useCallback(() => {
        merge.current = null;
        setState((s) => (s.past.length === 0 ? s : { past: s.past.slice(0, -1), present: s.past[s.past.length - 1], future: [s.present, ...s.future] }));
    }, []);

    const redo = useCallback(() => {
        merge.current = null;
        setState((s) => (s.future.length === 0 ? s : { past: [...s.past, s.present], present: s.future[0], future: s.future.slice(1) }));
    }, []);

    return { value: state.present, set, live, checkpoint, settle, undo, redo, canUndo: state.past.length > 0, canRedo: state.future.length > 0 };
}
