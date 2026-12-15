import { QrCode } from '@phosphor-icons/react';
import { type CSSProperties, Fragment, type ReactNode, useLayoutEffect, useRef } from 'react';
import { type Asset, type DocElement, type FontOption, type LetterheadElement, type Logo, MM_PER_PT, type PeopleElement, PX_PER_MM, type SignatureElement } from './model';
import { type Column, GAP, PAD_X, PAD_Y, peopleRows, planPeople } from './peopleTable';

/**
 * Draws one element the way App\Modules\Documents\Services\DocumentHtml prints it: same boxes in millimetres, same
 * font sizes in points, same table spacing. A change to one belongs in the other.
 */
export interface RenderContext {
    values: Record<string, string>;
    assets: Map<number, Asset>;
    logo: Logo;
    /** The finished letterhead image from Pengaturan dokumen; null when the letterhead is drawn from the text. */
    letterheadImage: Asset | null;
    fonts: FontOption[];
    labels: { qr: string; noImage: string; noLogo: string };
    /** Words the PDF prints itself, in the template's language (documents::messages on the server). */
    print: { phone: (phone: string) => string; no: string; aspect: string; score: string; average: string; grade: string; people: Record<Column, string> };
    /** Called when a text box holds more than fits, so the canvas can mark it. */
    onOverflow?: (id: string, overflowing: boolean) => void;
    /** Bumped when the web fonts finish loading, so fitted text is measured again. */
    fontsReady: number;
}

const family = (fonts: FontOption[], key: string) => `${fonts.find((f) => f.key === key)?.family ?? 'docjakarta'}, sans-serif`;

const textStyle = (ctx: RenderContext, font: string, size: number, lineHeight: number, color: string): CSSProperties => ({
    fontFamily: family(ctx.fonts, font),
    fontSize: `${size}pt`,
    lineHeight,
    color,
});

const box = (el: DocElement): CSSProperties => ({ position: 'absolute', left: `${el.x}mm`, top: `${el.y}mm`, width: `${el.w}mm`, height: `${el.h}mm` });

const VARIABLE = /\{\{\s*([a-z_]+\.[a-z0-9_]+)\s*\}\}/g;

/** Template text with variables filled in, `**bold**` and line breaks kept. React escapes everything else. */
export function rich(text: string, values: Record<string, string>): ReactNode {
    const fill = (part: string) => part.replace(VARIABLE, (whole, key: string) => (key in values ? values[key] : whole));
    const lines = (part: string, key: string) =>
        fill(part)
            .split('\n')
            .map((line, i) => (
                <Fragment key={`${key}-${i}`}>
                    {i > 0 && <br />}
                    {line}
                </Fragment>
            ));

    return text.split(/(\*\*[\s\S]+?\*\*)/).map((part, i) =>
        part.startsWith('**') && part.endsWith('**') && part.length > 4 ? <strong key={i}>{lines(part.slice(2, -2), `b${i}`)}</strong> : <Fragment key={i}>{lines(part, `t${i}`)}</Fragment>,
    );
}

export function plain(text: string, values: Record<string, string>) {
    return text.replace(VARIABLE, (whole, key: string) => (key in values ? values[key] : whole)).replaceAll('**', '');
}

let measurer: CanvasRenderingContext2D | null = null;

/** Width in points of one line, as DocumentPdf's measure closure computes it. */
function measure(line: string, fontFamily: string, bold: boolean, italic: boolean, size: number, spacing: number) {
    measurer ??= document.createElement('canvas').getContext('2d');
    if (!measurer) return 0;
    measurer.font = `${italic ? 'italic ' : ''}${bold ? 'bold ' : ''}${size}pt ${fontFamily}`;
    const px = measurer.measureText(line).width + Math.max(0, [...line].length - 1) * spacing * (96 / 72);
    return (px * 72) / 96;
}

/** Shrinks a fitted text until its widest line fits (DocumentHtml::fitSize). */
function fitSize(el: Extract<DocElement, { type: 'text' }>, ctx: RenderContext) {
    const boxPt = (el.w / 25.4) * 72;
    const lines = plain(el.content, ctx.values).split(/\r?\n/);
    const fontFamily = family(ctx.fonts, el.font);
    let widest = 0;
    for (const line of lines) widest = Math.max(widest, measure(el.uppercase ? line.toUpperCase() : line, fontFamily, el.bold, el.italic, el.size, el.letter_spacing));
    if (widest <= boxPt || widest <= 0) return el.size;
    return Math.max(5, Math.floor(((el.size * boxPt) / widest) * 10) / 10);
}

/** Contain an image of the given pixel size inside a box, centred (DocumentHtml::contain). */
export function contain(x: number, y: number, w: number, h: number, pw: number, ph: number): [number, number, number, number] {
    if (pw <= 0 || ph <= 0) return [x, y, w, h];
    const scale = Math.min(w / pw, h / ph);
    const iw = pw * scale;
    const ih = ph * scale;
    return [x + (w - iw) / 2, y + (h - ih) / 2, iw, ih];
}

function useOverflow(el: DocElement, ctx: RenderContext, deps: unknown[]) {
    const ref = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        const node = ref.current;
        if (!node || !ctx.onOverflow) return;
        ctx.onOverflow(el.id, node.scrollHeight > node.clientHeight + 1 || node.scrollWidth > node.clientWidth + 1);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, deps);
    return ref;
}

export function ElementView({ el, ctx }: { el: DocElement; ctx: RenderContext }) {
    switch (el.type) {
        case 'text':
            return <TextView el={el} ctx={ctx} />;
        case 'rows':
            return <RowsView el={el} ctx={ctx} />;
        case 'image': {
            const image = el.source === 'logo' ? ctx.logo : el.asset_id !== null ? ctx.assets.get(el.asset_id) : undefined;
            if (!image || !image.url) return <Placeholder el={el} label={el.source === 'logo' ? ctx.labels.noLogo : ctx.labels.noImage} />;
            return <img src={image.url} alt="" draggable={false} style={{ ...box(el), objectFit: el.fit === 'fill' ? 'fill' : 'contain' }} />;
        }
        case 'line':
            return <LineView x={el.x} y={el.y} w={el.w} h={el.h} thickness={el.thickness} color={el.color} double={el.style === 'double'} />;
        case 'rect':
            return (
                <div
                    style={{
                        ...box(el),
                        boxSizing: 'border-box',
                        border: el.stroke_width > 0 ? `${el.stroke_width}pt solid ${el.stroke_color}` : undefined,
                        background: el.fill ?? undefined,
                        borderRadius: el.radius > 0 ? `${el.radius}mm` : undefined,
                    }}
                />
            );
        case 'qr': {
            const size = Math.min(el.w, el.h);
            return (
                <div
                    style={{ position: 'absolute', left: `${el.x}mm`, top: `${el.y}mm`, width: `${size}mm`, height: `${size}mm` }}
                    className="flex flex-col items-center justify-center gap-0.5 border border-dashed border-[#5B6676] bg-white text-center text-[#13212F]"
                >
                    <QrCode weight="bold" style={{ width: `${size * 0.5}mm`, height: `${size * 0.5}mm` }} aria-hidden />
                    <span style={{ fontSize: `${Math.max(5, Math.min(8, size / 3.2))}pt`, lineHeight: 1.1 }}>{ctx.labels.qr}</span>
                </div>
            );
        }
        case 'letterhead':
            return <LetterheadView el={el} ctx={ctx} />;
        case 'signature':
            return <SignatureView el={el} ctx={ctx} />;
        case 'assessment':
            return <AssessmentView el={el} ctx={ctx} />;
        case 'people':
            return <PeopleView el={el} ctx={ctx} />;
    }
}

function Placeholder({ el, label }: { el: DocElement; label: string }) {
    return (
        <div style={box(el)} className="flex items-center justify-center border border-dashed border-[#5B6676] bg-[#F2F4F7] p-1 text-center text-[#4A5565]">
            <span style={{ fontSize: '8pt', lineHeight: 1.2 }}>{label}</span>
        </div>
    );
}

function TextView({ el, ctx }: { el: Extract<DocElement, { type: 'text' }>; ctx: RenderContext }) {
    const size = el.fit ? fitSize(el, ctx) : el.size;
    const ref = useOverflow(el, ctx, [el, ctx.values, ctx.fontsReady, size]);

    return (
        <div
            ref={ref}
            style={{
                ...box(el),
                ...textStyle(ctx, el.font, size, el.line_height, el.color),
                textAlign: el.align,
                fontWeight: el.bold ? 700 : 400,
                fontStyle: el.italic ? 'italic' : 'normal',
                textDecoration: el.underline ? 'underline' : undefined,
                textTransform: el.uppercase ? 'uppercase' : undefined,
                letterSpacing: el.letter_spacing !== 0 ? `${el.letter_spacing}pt` : undefined,
                overflowWrap: 'break-word',
            }}
        >
            {rich(el.content, ctx.values)}
        </div>
    );
}

function RowsView({ el, ctx }: { el: Extract<DocElement, { type: 'rows' }>; ctx: RenderContext }) {
    const ref = useOverflow(el, ctx, [el, ctx.values, ctx.fontsReady]);
    const cell: CSSProperties = { verticalAlign: 'top', padding: 0, paddingBottom: `${el.gap}mm` };

    return (
        <div ref={ref} style={{ ...box(el), ...textStyle(ctx, el.font, el.size, el.line_height, el.color) }}>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <tbody>
                    {el.rows.map((row, i) => (
                        <tr key={i}>
                            <td style={{ ...cell, width: `${el.label_width}mm` }}>{rich(row.label, ctx.values)}</td>
                            <td style={{ ...cell, width: '4mm' }}>:</td>
                            <td style={cell}>{rich(row.value, ctx.values)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function LineView({ x, y, w, h, thickness, color, double }: { x: number; y: number; w: number; h: number; thickness: number; color: string; double: boolean }) {
    const vertical = h > w;
    const one = (dx: number, dy: number, t: number) => (
        <div
            style={{
                position: 'absolute',
                left: `${x + dx}mm`,
                top: `${y + dy}mm`,
                width: vertical ? 0 : `${w}mm`,
                height: vertical ? `${h}mm` : 0,
                [vertical ? 'borderLeft' : 'borderTop']: `${t}pt solid ${color}`,
            }}
        />
    );

    if (!double) return one(0, 0, thickness);

    // Kop surat rule: a thick line with a thin one under it
    const gap = thickness * MM_PER_PT + 0.6;
    return (
        <>
            {one(0, 0, thickness)}
            {vertical ? one(gap, 0, Math.max(0.25, thickness / 3)) : one(0, gap, Math.max(0.25, thickness / 3))}
        </>
    );
}

function LetterheadView({ el, ctx }: { el: LetterheadElement; ctx: RenderContext }) {
    const v = ctx.values;
    const ruleSpace = el.rule === 'none' ? 0 : 3;
    const rule = el.rule !== 'none' && <LineView x={el.x} y={el.y + el.h - 2} w={el.w} h={0} thickness={el.rule === 'double' ? 2.25 : 1} color={el.rule_color} double={el.rule === 'double'} />;

    // Same placement as DocumentHtml::letterheadFromImage: as large as fits above the rule, left or centred
    if (ctx.letterheadImage) {
        const image = ctx.letterheadImage;
        const [cx, iy, iw, ih] = contain(el.x, el.y, el.w, Math.max(1, el.h - ruleSpace), image.width, image.height);
        return (
            <>
                <img src={image.url} alt="" draggable={false} style={{ position: 'absolute', left: `${el.align === 'left' ? el.x : cx}mm`, top: `${iy}mm`, width: `${iw}mm`, height: `${ih}mm` }} />
                {rule}
            </>
        );
    }

    const showLogo = el.show_logo && ctx.logo.url !== '';
    const logoH = Math.max(5, el.h - ruleSpace - 2);
    const [, , lw, lh] = contain(0, 0, 40, logoH, ctx.logo.width, ctx.logo.height);
    const contact = [v['studio.phone'] ? ctx.print.phone(v['studio.phone']) : '', v['studio.email'] ?? '', v['studio.website'] ?? ''].filter(Boolean).join(' · ');
    const lines = [v['studio.address'] ?? '', contact].filter(Boolean);

    return (
        <>
            <div style={{ ...box(el), fontFamily: family(ctx.fonts, el.font), color: el.color }}>
                <table style={{ width: '100%', height: `${Math.max(1, el.h - ruleSpace)}mm`, borderCollapse: 'collapse' }}>
                    <tbody>
                        <tr>
                            {showLogo && (
                                <td style={{ width: `${lw + 4}mm`, verticalAlign: 'middle', padding: 0 }}>
                                    <img src={ctx.logo.url} alt="" draggable={false} style={{ width: `${lw}mm`, height: `${lh}mm`, display: 'block' }} />
                                </td>
                            )}
                            <td style={{ verticalAlign: 'middle', textAlign: el.align, padding: 0 }}>
                                <div style={{ fontSize: `${el.name_size}pt`, fontWeight: 700, lineHeight: 1.2 }}>{v['studio.legal_name']}</div>
                                {lines.map((line, i) => (
                                    <div key={i} style={{ fontSize: `${el.info_size}pt`, lineHeight: 1.35 }}>
                                        {line}
                                    </div>
                                ))}
                            </td>
                            {showLogo && el.align === 'center' && <td style={{ width: `${lw + 4}mm`, padding: 0 }} />}
                        </tr>
                    </tbody>
                </table>
            </div>
            {rule}
        </>
    );
}

function SignatureView({ el, ctx }: { el: SignatureElement; ctx: RenderContext }) {
    const v = ctx.values;
    const lineMm = el.size * el.line_height * MM_PER_PT;
    const font = textStyle(ctx, el.font, el.size, el.line_height, el.color);
    const row = (y: number, text: string, extra: CSSProperties = {}) => (
        <div style={{ position: 'absolute', left: `${el.x}mm`, top: `${y}mm`, width: `${el.w}mm`, ...font, textAlign: el.align, ...extra }}>{text}</div>
    );

    let y = el.y;
    const parts: ReactNode[] = [];
    if (el.show_date) {
        parts.push(<Fragment key="date">{row(y, v['document.city_date'] ?? '')}</Fragment>);
        y += lineMm;
    }
    parts.push(<Fragment key="title">{row(y, v['signer.title'] ?? '')}</Fragment>);
    y += lineMm;

    if (el.mode === 'image') {
        const area = el.space * 2.2;
        const areaX = el.x + (el.align === 'left' ? 0 : el.align === 'right' ? Math.max(0, el.w - area) : Math.max(0, (el.w - area) / 2));
        const images: [number | null, number, number][] = [
            [el.stamp_asset_id, areaX, el.space * 1.1],
            [el.signature_asset_id, areaX + el.space * 0.5, el.space * 1.7],
        ];
        images.forEach(([id, ax, aw], i) => {
            const image = id !== null ? ctx.assets.get(id) : undefined;
            if (!image) return;
            const [ix, iy, iw, ih] = contain(ax, y, aw, el.space, image.width, image.height);
            parts.push(<img key={`img${i}`} src={image.url} alt="" draggable={false} style={{ position: 'absolute', left: `${ix}mm`, top: `${iy}mm`, width: `${iw}mm`, height: `${ih}mm` }} />);
        });
    }

    y += el.space;
    parts.push(<Fragment key="name">{row(y, v['signer.name'] ?? '', { fontWeight: 700, textDecoration: 'underline' })}</Fragment>);

    return <>{parts}</>;
}

function AssessmentView({ el, ctx }: { el: Extract<DocElement, { type: 'assessment' }>; ctx: RenderContext }) {
    const ref = useOverflow(el, ctx, [el, ctx.values, ctx.fontsReady]);
    let scores: { aspect: string; score: number | null }[] = [];
    try {
        scores = JSON.parse(ctx.values._scores ?? '[]');
    } catch {
        scores = [];
    }
    const border: CSSProperties = { border: `0.5pt solid ${el.border_color}`, padding: '1.2mm 2mm' };
    const head = (key: 'no' | 'aspect' | 'score' | 'average' | 'grade') => ctx.print[key];

    return (
        <div ref={ref} style={{ ...box(el), ...textStyle(ctx, el.font, el.size, el.line_height, el.color) }}>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <tbody>
                    <tr>
                        <th style={{ ...border, width: '10mm', fontWeight: 700, textAlign: 'center' }}>{head('no')}</th>
                        <th style={{ ...border, fontWeight: 700, textAlign: 'left' }}>{head('aspect')}</th>
                        <th style={{ ...border, width: '24mm', fontWeight: 700, textAlign: 'center' }}>{head('score')}</th>
                    </tr>
                    {scores.map((row, i) => (
                        <tr key={i}>
                            <td style={{ ...border, textAlign: 'center' }}>{i + 1}</td>
                            <td style={border}>{row.aspect}</td>
                            <td style={{ ...border, textAlign: 'center' }}>{row.score ?? ''}</td>
                        </tr>
                    ))}
                    {(['average', 'grade'] as const).map((key) => (
                        <tr key={key}>
                            <td colSpan={2} style={{ ...border, fontWeight: 700 }}>
                                {head(key)}
                            </td>
                            <td style={{ ...border, textAlign: 'center', fontWeight: 700 }}>{ctx.values[`assessment.${key}`] ?? ''}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/**
 * A recipient list as DocumentHtml::people prints it: one table, or two side by side when the names do not fit one.
 * The box stays the size the template gives it; in the PDF what is below moves up when the list is shorter.
 */
function PeopleView({ el, ctx }: { el: PeopleElement; ctx: RenderContext }) {
    const fontFamily = family(ctx.fonts, el.font);
    const rows = peopleRows(ctx.values);
    const plan = planPeople(el, rows, ctx.print.people, (text, bold, size) => measure(text, fontFamily, bold, false, size, 0));
    const { onOverflow } = ctx;

    useLayoutEffect(() => {
        onOverflow?.(el.id, !plan.fits);
    }, [onOverflow, el.id, plan.fits]);

    const border = el.borders === 'grid' ? `0.5pt solid ${el.border_color}` : undefined;
    const cell = (k: number, c: Column): CSSProperties => ({
        boxSizing: 'content-box',
        width: `${Math.max(0.1, plan.widths[k] - 2 * PAD_X)}mm`,
        padding: `${PAD_Y}mm ${PAD_X}mm`,
        verticalAlign: 'top',
        textAlign: c === 'no' ? 'center' : 'left',
        border,
    });
    let start = 0;

    return (
        <>
            {plan.chunks.map((count, i) => {
                const first = start;
                start += count;
                return (
                    <div
                        key={i}
                        style={{ ...box(el), left: `${el.x + i * (plan.tableWidth + GAP)}mm`, width: `${plan.tableWidth}mm`, ...textStyle(ctx, el.font, plan.size, el.line_height, el.color) }}
                    >
                        <table style={{ width: '100%', borderCollapse: 'collapse', tableLayout: 'fixed' }}>
                            <tbody>
                                {el.header && (
                                    <tr>
                                        {plan.columns.map((c, k) => (
                                            <th key={c} style={{ ...cell(k, c), fontWeight: 700 }}>
                                                {ctx.print.people[c]}
                                            </th>
                                        ))}
                                    </tr>
                                )}
                                {rows.slice(first, first + count).map((row, j) => (
                                    <tr key={j}>
                                        {plan.columns.map((c, k) => (
                                            <td key={c} style={cell(k, c)}>
                                                {c === 'no' ? `${first + j + 1}.` : row[c]}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                );
            })}
        </>
    );
}

/** Pixel scale of the page at a zoom level. */
export const pxPerMm = (zoom: number) => PX_PER_MM * zoom;
