import { type CSSProperties, type KeyboardEvent, type PointerEvent as ReactPointerEvent, useRef, useState } from 'react';
import { ElementView, type RenderContext } from './ElementView';
import { type DocElement, mm, type Page, PX_PER_MM } from './model';

type Handle = 'n' | 's' | 'e' | 'w' | 'ne' | 'nw' | 'se' | 'sw';
type Rect = Pick<DocElement, 'x' | 'y' | 'w' | 'h'>;
interface Guides {
    x: number[];
    y: number[];
}

interface Props {
    page: Page;
    size: [number, number];
    zoom: number;
    selectedId: string | null;
    ctx: RenderContext;
    overflow: Set<string>;
    background: string | null;
    label: string;
    overflowLabel: string;
    onSelect: (id: string | null) => void;
    /** Changes during a drag, without an undo step each. */
    onLive: (id: string, rect: Partial<Rect>) => void;
    /** Before the first change of a drag, so the whole drag is one undo step. */
    onCheckpoint: () => void;
    /** After a drag that changed nothing. */
    onSettle: () => void;
    onKeyDown: (event: KeyboardEvent<HTMLDivElement>) => void;
}

/** Screen pixels within which an edge snaps to the page, its centre, or another element. */
const SNAP_PX = 6;
const HANDLES: Handle[] = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
const CURSOR: Record<Handle, string> = { n: 'ns-resize', s: 'ns-resize', e: 'ew-resize', w: 'ew-resize', ne: 'nesw-resize', sw: 'nesw-resize', nw: 'nwse-resize', se: 'nwse-resize' };

/**
 * The page at the chosen zoom. The page itself is drawn in real millimetres and scaled, so text wraps exactly as in
 * the PDF; selection, handles, and guides sit on a layer above it in screen pixels, so they keep their size.
 */
export function Canvas(props: Props) {
    const { page, size, zoom, selectedId } = props;
    const [W, H] = size;
    const scale = PX_PER_MM * zoom;
    const [guides, setGuides] = useState<Guides>({ x: [], y: [] });
    const drag = useRef<{ id: string; handle: Handle | null; start: Rect; px: number; py: number; moved: boolean; pointer: number } | null>(null);

    const visible = page.elements.filter((el) => !el.hidden);
    const selected = visible.find((el) => el.id === selectedId) ?? null;

    /** Snap lines: page edges and centre, and the edges and centres of the other visible elements. */
    const targets = (except: string) => {
        const xs = [0, W / 2, W];
        const ys = [0, H / 2, H];
        for (const el of visible) {
            if (el.id === except) continue;
            xs.push(el.x, el.x + el.w / 2, el.x + el.w);
            ys.push(el.y, el.y + el.h / 2, el.y + el.h);
        }
        return { xs, ys };
    };

    const nearest = (points: number[], lines: number[]) => {
        let best: { delta: number; line: number } | null = null;
        const limit = SNAP_PX / scale;
        for (const p of points) {
            for (const line of lines) {
                const delta = line - p;
                if (Math.abs(delta) <= limit && (best === null || Math.abs(delta) < Math.abs(best.delta))) best = { delta, line };
            }
        }
        return best;
    };

    const onPointerDown = (event: ReactPointerEvent<HTMLDivElement>, el: DocElement, handle: Handle | null) => {
        if (event.button !== 0) return;
        event.stopPropagation();
        const wasSelected = el.id === selectedId;
        props.onSelect(el.id);
        // On a touch screen the first tap only selects, so a finger can still scroll past the page
        if (el.locked || (event.pointerType === 'touch' && !wasSelected && handle === null)) return;
        event.preventDefault();
        (event.target as HTMLElement).setPointerCapture?.(event.pointerId);
        drag.current = { id: el.id, handle, start: { x: el.x, y: el.y, w: el.w, h: el.h }, px: event.clientX, py: event.clientY, moved: false, pointer: event.pointerId };
    };

    const onPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
        const d = drag.current;
        if (!d || event.pointerId !== d.pointer) return;
        const dx = (event.clientX - d.px) / scale;
        const dy = (event.clientY - d.py) / scale;
        if (!d.moved) {
            if (Math.hypot(event.clientX - d.px, event.clientY - d.py) < 3) return;
            d.moved = true;
            props.onCheckpoint();
        }

        const snap = !event.altKey;
        const { xs, ys } = targets(d.id);
        const next: Guides = { x: [], y: [] };
        const s = d.start;

        if (d.handle === null) {
            let x = s.x + dx;
            let y = s.y + dy;
            const sx = snap ? nearest([x, x + s.w / 2, x + s.w], xs) : null;
            const sy = snap ? nearest([y, y + s.h / 2, y + s.h], ys) : null;
            x = sx ? x + sx.delta : snap ? Math.round(x * 2) / 2 : x;
            y = sy ? y + sy.delta : snap ? Math.round(y * 2) / 2 : y;
            if (sx) next.x.push(sx.line);
            if (sy) next.y.push(sy.line);
            props.onLive(d.id, { x: mm(x), y: mm(y) });
        } else {
            let { x, y, w, h } = s;
            const h0 = d.handle;
            const edge = (value: number, lines: number[], axis: 'x' | 'y') => {
                if (!snap) return value;
                const hit = nearest([value], lines);
                if (hit) next[axis].push(hit.line);
                return hit ? hit.line : Math.round(value * 2) / 2;
            };
            if (h0.includes('e')) w = Math.max(1, edge(s.x + s.w + dx, xs, 'x') - s.x);
            if (h0.includes('w')) {
                const left = Math.min(edge(s.x + dx, xs, 'x'), s.x + s.w - 1);
                w = s.x + s.w - left;
                x = left;
            }
            if (h0.includes('s')) h = Math.max(0.5, edge(s.y + s.h + dy, ys, 'y') - s.y);
            if (h0.includes('n')) {
                const top = Math.min(edge(s.y + dy, ys, 'y'), s.y + s.h - 0.5);
                h = s.y + s.h - top;
                y = top;
            }
            props.onLive(d.id, { x: mm(x), y: mm(y), w: mm(w), h: mm(h) });
        }
        setGuides(next);
    };

    const onPointerUp = (event: ReactPointerEvent<HTMLDivElement>) => {
        const d = drag.current;
        if (!d || event.pointerId !== d.pointer) return;
        drag.current = null;
        setGuides({ x: [], y: [] });
        if (!d.moved) props.onSettle();
    };

    const px = (value: number) => value * scale;

    return (
        <div
            role="application"
            aria-label={props.label}
            tabIndex={0}
            onKeyDown={props.onKeyDown}
            className="relative flex-none outline-none focus-visible:ring-2 focus-visible:ring-[var(--primary-bg)] focus-visible:ring-offset-4 focus-visible:ring-offset-panel"
            // Marks drawn over the paper keep the light theme colours: the paper is white in both themes, and the dark
            // theme's teal and red fall under 3:1 against white
            style={{ width: px(W), height: px(H), '--mark': '#0f7383', '--mark-danger': '#b42318' } as CSSProperties}
            onPointerDown={() => props.onSelect(null)}
            onPointerMove={onPointerMove}
            onPointerUp={onPointerUp}
            onPointerCancel={onPointerUp}
        >
            {/* The paper: real millimetres, scaled. White like paper in both themes. */}
            <div
                className="pointer-events-none absolute top-0 left-0 overflow-hidden shadow-[0_1px_3px_rgb(16_18_31/0.18),0_8px_24px_rgb(16_18_31/0.12)]"
                style={{ width: `${W}mm`, height: `${H}mm`, transform: `scale(${zoom})`, transformOrigin: '0 0', background: page.background.color }}
            >
                {props.background && <img src={props.background} alt="" draggable={false} style={{ position: 'absolute', left: 0, top: 0, width: `${W}mm`, height: `${H}mm` }} />}
                {visible.map((el) => (
                    <ElementView key={el.id} el={el} ctx={props.ctx} />
                ))}
            </div>

            {/* Hit areas, in screen pixels, at least 10 px so thin lines can be picked */}
            {visible.map((el) => {
                const isSelected = el.id === selectedId;
                const hitW = Math.max(10, px(el.w));
                const hitH = Math.max(10, px(el.h));
                return (
                    <div
                        key={el.id}
                        data-element={el.id}
                        className={`absolute ${el.locked ? 'cursor-default' : 'cursor-move'} ${isSelected ? '' : 'hover:outline hover:outline-1 hover:outline-dashed hover:outline-[var(--mark)]'} ${props.overflow.has(el.id) ? 'outline outline-2 outline-dashed outline-[var(--mark-danger)]' : ''}`}
                        style={{
                            left: px(el.x) - (hitW - px(el.w)) / 2,
                            top: px(el.y) - (hitH - px(el.h)) / 2,
                            width: hitW,
                            height: hitH,
                            touchAction: isSelected && !el.locked ? 'none' : 'auto',
                        }}
                        title={props.overflow.has(el.id) ? props.overflowLabel : undefined}
                        onPointerDown={(e) => onPointerDown(e, el, null)}
                    />
                );
            })}

            {guides.x.map((x, i) => (
                <div key={`gx${i}`} className="pointer-events-none absolute top-0 w-px bg-[var(--mark-danger)]" style={{ left: px(x), height: px(H) }} />
            ))}
            {guides.y.map((y, i) => (
                <div key={`gy${i}`} className="pointer-events-none absolute left-0 h-px bg-[var(--mark-danger)]" style={{ top: px(y), width: px(W) }} />
            ))}

            {selected && (
                <div className="pointer-events-none absolute outline-2 outline-[var(--mark)] outline-solid" style={{ left: px(selected.x), top: px(selected.y), width: px(selected.w), height: Math.max(1, px(selected.h)) }}>
                    {!selected.locked &&
                        HANDLES.filter((h) => handleFits(h, selected)).map((h) => (
                            <div
                                key={h}
                                className="pointer-events-auto absolute size-3 rounded-[2px] border-2 border-[var(--mark)] bg-white"
                                style={{ ...handlePosition(h), cursor: CURSOR[h], touchAction: 'none' }}
                                onPointerDown={(e) => onPointerDown(e, selected, h)}
                            />
                        ))}
                </div>
            )}
        </div>
    );
}

/** A flat line has handles only at its two ends. */
function handleFits(handle: Handle, el: DocElement) {
    if (el.type !== 'line') return true;
    return el.h > el.w ? handle === 'n' || handle === 's' : handle === 'e' || handle === 'w';
}

function handlePosition(handle: Handle) {
    const half = 'calc(50% - 6px)';
    const pos: Record<string, string> = {};
    pos.top = handle.includes('n') ? '-7px' : handle.includes('s') ? 'calc(100% - 5px)' : half;
    pos.left = handle.includes('w') ? '-7px' : handle.includes('e') ? 'calc(100% - 5px)' : half;
    return pos;
}
