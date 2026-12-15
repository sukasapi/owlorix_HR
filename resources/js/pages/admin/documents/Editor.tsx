import { Notice } from '@/components/ui/Notice';
import AppShell from '@/layouts/AppShell';
import { translator, useT } from '@/lib/i18n';
import type { ManualField } from '@/pages/documents/shared';
import type { SharedProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Article,
    ArrowClockwise,
    ArrowCounterClockwise,
    Buildings,
    CaretLeft,
    Eye,
    EyeSlash,
    FilePdf,
    Image as ImageIcon,
    LineSegment,
    Lock,
    MagnifyingGlassMinus,
    MagnifyingGlassPlus,
    Plus,
    QrCode,
    Rows,
    Signature,
    Square,
    Table,
    TextT,
    Trash,
    UsersThree,
} from '@phosphor-icons/react';
import { type KeyboardEvent, useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { Canvas } from './editor/Canvas';
import type { RenderContext } from './editor/ElementView';
import './editor/fonts.css';
import { ElementPanel, TemplatePanel } from './editor/Inspector';
import {
    type AddKind,
    type Asset,
    createElement,
    type DocElement,
    type FontOption,
    formatNumber,
    type Layout,
    type Logo,
    type Meta,
    mm,
    newId,
    type Page,
    pageSize,
    type Paper,
    PX_PER_MM,
    validNumberFormat,
    type VariableGroup,
} from './editor/model';
import { type Column, PEOPLE_COLUMNS, sampleRows } from './editor/peopleTable';
import { useHistory } from './editor/useHistory';

interface EditorProps {
    template: Meta & { id: number; is_active: boolean; layout: Layout; issued_count: number };
    paper_sizes: Record<Paper, [number, number]>;
    fonts: FontOption[];
    variables: VariableGroup[];
    assets: Asset[];
    logo: Logo;
    letterhead: { legal_name: string; address: string; phone: string; email: string; website: string; image: Asset | null };
    org_code: string;
    next_number: number;
    people: { id: number; name: string; is_intern: boolean }[];
    limits: { pages: number; elements: number };
}

interface Doc {
    meta: Meta;
    layout: Layout;
}

type Sample = { state: 'loading' | 'error' | 'ready'; values: Record<string, string> };

const ADD: { kind: AddKind; icon: typeof TextT }[] = [
    { kind: 'text', icon: TextT },
    { kind: 'rows', icon: Rows },
    { kind: 'letterhead', icon: Article },
    { kind: 'signature', icon: Signature },
    { kind: 'qr', icon: QrCode },
    { kind: 'asset', icon: ImageIcon },
    { kind: 'logo', icon: Buildings },
    { kind: 'line', icon: LineSegment },
    { kind: 'rect', icon: Square },
    { kind: 'assessment', icon: Table },
    { kind: 'people', icon: UsersThree },
];

const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
const META_KEYS: (keyof Meta)[] = ['name', 'kind', 'audience', 'paper', 'orientation', 'locale', 'number_series', 'number_format', 'signer_name', 'signer_title', 'manual_fields', 'one_for_all'];

/**
 * The drag-and-drop template editor (docs/20 section 4). The page is drawn in millimetres exactly as DocumentHtml
 * prints it; the PDF preview prints the saved template on the server, so what the preview shows is what gets issued.
 */
export default function TemplateEditor() {
    const { props } = usePage<SharedProps & EditorProps>();
    const t = useT();
    const tpl = props.template;

    const initial = useMemo<Doc>(() => ({ meta: Object.fromEntries(META_KEYS.map((k) => [k, tpl[k]])) as unknown as Meta, layout: tpl.layout }), []); // eslint-disable-line react-hooks/exhaustive-deps
    const history = useHistory<Doc>(initial);
    const doc = history.value;
    const { meta, layout } = doc;

    const [pageIndex, setPageIndex] = useState(0);
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [saved, setSaved] = useState(() => JSON.stringify(initial));
    const [saving, setSaving] = useState(false);
    const [zoomMode, setZoomMode] = useState<'fit' | number>('fit');
    const [fitZoom, setFitZoom] = useState(0.6);
    const [overflow, setOverflow] = useState<Set<string>>(() => new Set());
    const [fontsReady, setFontsReady] = useState(0);
    const [person, setPerson] = useState<number | null>(null);
    const [sample, setSample] = useState<Sample>({ state: 'loading', values: {} });
    const stage = useRef<HTMLDivElement>(null);
    const sampleId = useId();

    const dirty = JSON.stringify(doc) !== saved;
    const dirtyRef = useRef(dirty);
    dirtyRef.current = dirty;

    const page = layout.pages[Math.min(pageIndex, layout.pages.length - 1)];
    const size = pageSize(props.paper_sizes, meta.paper, meta.orientation);
    const zoom = zoomMode === 'fit' ? fitZoom : zoomMode;
    const selected = page.elements.find((el) => el.id === selectedId) ?? null;
    const errors = props.errors;
    const errorKeys = Object.keys(errors).filter((key) => key !== 'file' && key !== 'asset');

    // Fonts: measure fitted names again once the document fonts are in
    useEffect(() => {
        let alive = true;
        Promise.all(props.fonts.flatMap((f) => ['400', '700'].map((w) => document.fonts.load(`${w} 12pt ${f.family}`).catch(() => [])))).then(() => {
            if (alive) setFontsReady((n) => n + 1);
        });
        return () => {
            alive = false;
        };
    }, [props.fonts]);

    // Zoom to fit the width of the stage
    useEffect(() => {
        const node = stage.current;
        if (!node) return;
        const fit = () => setFitZoom(Math.max(0.2, Math.min(2, (node.clientWidth - 48) / (size[0] * PX_PER_MM))));
        fit();
        const observer = new ResizeObserver(fit);
        observer.observe(node);
        return () => observer.disconnect();
    }, [size[0]]); // eslint-disable-line react-hooks/exhaustive-deps

    // Sample data for the canvas: one person's values, or the names of the data
    useEffect(() => {
        const controller = new AbortController();
        setSample((s) => ({ state: 'loading', values: s.values }));
        fetch(route('documents.templates.sample', { template: tpl.id, ...(person ? { person } : {}) }), { headers: JSON_HEADERS, credentials: 'same-origin', signal: controller.signal })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
            .then((body: { values: Record<string, string> }) => setSample({ state: 'ready', values: body.values }))
            .catch((error: Error) => {
                if (error.name !== 'AbortError') setSample((s) => ({ state: 'error', values: s.values }));
            });
        return () => controller.abort();
    }, [tpl.id, person]);

    // Leaving with unsaved changes asks first
    useEffect(() => {
        const offBefore = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (dirtyRef.current && visit.method === 'get' && !window.confirm(t('documents.editor.leave_confirm'))) event.preventDefault();
        });
        const onUnload = (event: BeforeUnloadEvent) => {
            if (!dirtyRef.current) return;
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', onUnload);
        return () => {
            offBefore();
            window.removeEventListener('beforeunload', onUnload);
        };
    }, [t]);

    const nextNumber = useMemo(() => {
        if (!validNumberFormat(meta.number_format)) return null;
        const sequence = meta.number_series === tpl.number_series ? props.next_number : 1;
        return formatNumber(meta.number_format, sequence, meta.number_series, props.org_code, new Date());
    }, [meta.number_format, meta.number_series, tpl.number_series, props.next_number, props.org_code]);

    const values = useMemo(() => {
        const v = { ...sample.values };
        const lh = props.letterhead;
        if (lh.legal_name) v['studio.legal_name'] = lh.legal_name;
        if (lh.address) v['studio.address'] = lh.address;
        if (lh.phone) v['studio.phone'] = lh.phone;
        if (lh.email) v['studio.email'] = lh.email;
        if (lh.website) v['studio.website'] = lh.website;
        if (meta.signer_name.trim()) v['signer.name'] = meta.signer_name.trim();
        if (meta.signer_title.trim()) v['signer.title'] = meta.signer_title.trim();
        if (meta.name.trim()) v['document.title'] = meta.name.trim();
        if (nextNumber) v['document.number'] = nextNumber;
        for (const field of meta.manual_fields) if (!(`manual.${field.key}` in v)) v[`manual.${field.key}`] = `[${field.label}]`;
        // A letter for many shows a few rows while no person is chosen, also before the switch is saved
        if (meta.one_for_all && person === null && !v._people) v._people = sampleRows(v);
        if (!meta.one_for_all) delete v._people;
        return v;
    }, [sample.values, props.letterhead, meta.signer_name, meta.signer_title, meta.name, meta.manual_fields, meta.one_for_all, person, nextNumber]);

    const onOverflow = useCallback((id: string, on: boolean) => {
        setOverflow((current) => {
            if (current.has(id) === on) return current;
            const next = new Set(current);
            if (on) next.add(id);
            else next.delete(id);
            return next;
        });
    }, []);

    const assetMap = useMemo(() => new Map(props.assets.map((a) => [a.id, a])), [props.assets]);
    const ctx = useMemo<RenderContext>(() => {
        const p = translator(meta.locale);
        return {
            values,
            assets: assetMap,
            logo: props.logo,
            letterheadImage: props.letterhead.image,
            fonts: props.fonts,
            labels: { qr: t('documents.editor.canvas.qr'), noImage: t('documents.editor.canvas.no_image'), noLogo: t('documents.editor.canvas.no_logo') },
            print: {
                phone: (phone: string) => p('documents.print.phone', { phone }),
                no: p('documents.print.no'),
                aspect: p('documents.print.aspect'),
                score: p('documents.print.score'),
                average: p('documents.print.average'),
                grade: p('documents.print.grade'),
                people: Object.fromEntries((['no', 'name', ...PEOPLE_COLUMNS] as Column[]).map((c) => [c, p(`documents.print.people.${c}`)])) as Record<Column, string>,
            },
            onOverflow,
            fontsReady,
        };
    }, [values, assetMap, props.logo, props.letterhead.image, props.fonts, meta.locale, onOverflow, fontsReady, t]);

    const groups = useMemo<VariableGroup[]>(() => {
        const manual = meta.manual_fields.filter((f) => f.key !== '');
        return manual.length === 0 ? props.variables : [...props.variables, { group: 'manual', label: t('documents.editor.meta.manual'), items: manual.map((f: ManualField) => ({ key: `manual.${f.key}`, label: f.label || f.key })) }];
    }, [props.variables, meta.manual_fields, t]);

    // Layout changes on the open page
    const editPage = useCallback(
        (update: (page: Page) => Page, mergeKey?: string) =>
            history.set((d) => ({ ...d, layout: { pages: d.layout.pages.map((p, i) => (i === pageIndex ? update(p) : p)) } }), mergeKey),
        [history, pageIndex],
    );
    const editElement = useCallback(
        (id: string, patch: Partial<DocElement>, mergeKey?: string) => editPage((p) => ({ ...p, elements: p.elements.map((el) => (el.id === id ? ({ ...el, ...patch } as DocElement) : el)) }), mergeKey),
        [editPage],
    );

    const add = (kind: AddKind) => {
        if (page.elements.length >= props.limits.elements) return;
        const el = createElement(
            kind,
            size,
            { text: t('documents.editor.defaults.text'), rowLabel: t('documents.editor.defaults.row_label'), name: t('documents.editor.defaults.rows_label') },
            meta.kind === 'certificate' ? 'jakarta' : 'tinos',
        );
        editPage((p) => ({ ...p, elements: [...p.elements, el] }));
        setSelectedId(el.id);
    };

    const duplicate = (el: DocElement) => {
        if (page.elements.length >= props.limits.elements) return;
        const copy = { ...structuredClone(el), id: newId(), x: mm(el.x + 5), y: mm(el.y + 5), locked: false } as DocElement;
        editPage((p) => {
            const at = p.elements.findIndex((e) => e.id === el.id);
            const elements = [...p.elements];
            elements.splice(at + 1, 0, copy);
            return { ...p, elements };
        });
        setSelectedId(copy.id);
    };

    const remove = (id: string) => {
        editPage((p) => ({ ...p, elements: p.elements.filter((el) => el.id !== id) }));
        setSelectedId(null);
    };

    const reorder = (id: string, direction: 1 | -1) =>
        editPage((p) => {
            const at = p.elements.findIndex((el) => el.id === id);
            const to = at + direction;
            if (at < 0 || to < 0 || to >= p.elements.length) return p;
            const elements = [...p.elements];
            [elements[at], elements[to]] = [elements[to], elements[at]];
            return { ...p, elements };
        });

    const addPage = () => {
        if (layout.pages.length >= props.limits.pages) return;
        history.set((d) => ({ ...d, layout: { pages: [...d.layout.pages, { background: { color: '#FFFFFF', asset_id: null }, elements: [] }] } }));
        setPageIndex(layout.pages.length);
        setSelectedId(null);
    };

    const removePage = (index: number) => {
        if (layout.pages.length < 2 || !window.confirm(t('documents.editor.canvas.remove_page_confirm', { n: index + 1 }))) return;
        history.set((d) => ({ ...d, layout: { pages: d.layout.pages.filter((_, i) => i !== index) } }));
        setPageIndex((i) => Math.max(0, Math.min(i, layout.pages.length - 2)));
        setSelectedId(null);
    };

    const save = (then?: () => void) => {
        const snapshot = JSON.stringify(doc);
        router.put(
            route('documents.templates.update', tpl.id),
            { ...meta, layout } as unknown as Record<string, never>,
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: (response) => {
                    if (Object.keys(response.props.errors ?? {}).length > 0) return;
                    setSaved(snapshot);
                    then?.();
                },
                onError: () => setSelectedId(null),
            },
        );
    };

    const previewUrl = route('documents.templates.preview', { template: tpl.id, ...(person ? { person } : {}) });
    const saveAndPreview = () => {
        // Opened now, while the click still counts, so the browser does not block it as a popup
        const tab = window.open('about:blank', '_blank');
        save(() => {
            if (tab) tab.location.href = previewUrl;
            else window.open(previewUrl, '_blank');
        });
    };

    // Keyboard on the page: arrows move, Delete removes, Escape lets go, Ctrl+D duplicates
    const onCanvasKey = (event: KeyboardEvent<HTMLDivElement>) => {
        const ctrl = event.ctrlKey || event.metaKey;
        if (event.key === 'Escape') {
            setSelectedId(null);
            return;
        }
        if (!selected) return;
        const step = event.shiftKey ? 5 : 1;
        const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        if (moves[event.key] && !selected.locked) {
            event.preventDefault();
            const [dx, dy] = moves[event.key];
            editElement(selected.id, { x: mm(selected.x + dx), y: mm(selected.y + dy) }, `nudge.${selected.id}`);
        } else if ((event.key === 'Delete' || event.key === 'Backspace') && !selected.locked) {
            event.preventDefault();
            remove(selected.id);
        } else if (ctrl && event.key.toLowerCase() === 'd') {
            event.preventDefault();
            duplicate(selected);
        }
    };

    // Undo, redo, and save from anywhere; inside a text field undo stays the field's own
    useEffect(() => {
        const onKey = (event: globalThis.KeyboardEvent) => {
            if (!(event.ctrlKey || event.metaKey)) return;
            const key = event.key.toLowerCase();
            if (key === 's') {
                event.preventDefault();
                if (!saving) save();
                return;
            }
            const target = event.target as HTMLElement;
            if (target.closest('input, textarea, select, [contenteditable="true"]')) return;
            if (key === 'z' && !event.shiftKey) {
                event.preventDefault();
                history.undo();
            } else if ((key === 'z' && event.shiftKey) || key === 'y') {
                event.preventDefault();
                history.redo();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    // A selection on another page, or one undone away, lets go
    useEffect(() => {
        if (selectedId && !page.elements.some((el) => el.id === selectedId)) setSelectedId(null);
    }, [page, selectedId]);

    const typeLabel = (el: DocElement) => el.name || t(`documents.editor.type.${el.type}`);
    const full = page.elements.length >= props.limits.elements;
    const background = page.background.asset_id !== null ? (assetMap.get(page.background.asset_id)?.url ?? null) : null;

    return (
        <AppShell title={meta.name || t('documents.templates.title')}>
            <div className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <div className="min-w-0 flex-1">
                        <Link href={route('documents.templates.index')} className="link inline-flex items-center gap-1 text-sm">
                            <CaretLeft weight="bold" size={14} aria-hidden />
                            {t('documents.editor.back')}
                        </Link>
                        <h1 className="h1 mt-1 break-words">{meta.name || t('documents.templates.title')}</h1>
                        <p className="m-0 mt-0.5 text-sm" aria-live="polite">
                            <span className={dirty ? 'font-semibold text-gold-text' : 'text-muted'}>{saving ? t('documents.editor.saving') : dirty ? t('documents.editor.unsaved') : t('documents.editor.saved')}</span>
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <button type="button" className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" disabled={!history.canUndo} onClick={history.undo} aria-label={t('documents.editor.undo')} title={`${t('documents.editor.undo')} (Ctrl+Z)`}>
                            <ArrowCounterClockwise weight="bold" size={18} aria-hidden />
                        </button>
                        <button type="button" className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" disabled={!history.canRedo} onClick={history.redo} aria-label={t('documents.editor.redo')} title={`${t('documents.editor.redo')} (Ctrl+Y)`}>
                            <ArrowClockwise weight="bold" size={18} aria-hidden />
                        </button>
                        {dirty ? (
                            <button type="button" className="btn btn-secondary min-h-11" disabled={saving} onClick={saveAndPreview}>
                                <FilePdf weight="bold" size={18} aria-hidden />
                                {t('documents.editor.save_and_preview')}
                            </button>
                        ) : (
                            <a href={previewUrl} target="_blank" rel="noopener" className="btn btn-secondary min-h-11">
                                <FilePdf weight="bold" size={18} aria-hidden />
                                {t('documents.editor.preview')}
                            </a>
                        )}
                        <button type="button" className="btn btn-primary min-h-11" disabled={saving || !dirty} onClick={() => save()}>
                            {saving ? t('documents.editor.saving') : t('documents.editor.save')}
                        </button>
                    </div>
                </div>

                {tpl.issued_count > 0 && <Notice>{t('documents.editor.issued_note', { count: tpl.issued_count })}</Notice>}
                {errorKeys.length > 0 && (
                    <Notice tone="danger">
                        {t('documents.editor.errors_note')}{' '}
                        {selected && (
                            <button type="button" className="link font-semibold" onClick={() => setSelectedId(null)}>
                                {t('documents.editor.errors_open')}
                            </button>
                        )}
                    </Notice>
                )}
                <p className="help m-0 lg:hidden">{t('documents.editor.small_screen')}</p>

                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_330px]">
                    <div className="flex min-w-0 flex-col gap-3">
                        <section aria-label={t('documents.editor.add.heading')} className="flex flex-col gap-1.5">
                            <h2 className="sr-only">{t('documents.editor.add.heading')}</h2>
                            <div className="flex flex-wrap gap-1.5">
                                {ADD.map(({ kind, icon: Icon }) => (
                                    <button key={kind} type="button" className="btn btn-secondary btn-sm min-h-11 bg-surface" disabled={full} onClick={() => add(kind)}>
                                        <Icon weight="bold" size={16} aria-hidden />
                                        {t(`documents.editor.add.${kind}`)}
                                    </button>
                                ))}
                            </div>
                            {full && <p className="help m-0">{t('documents.editor.add.limit', { count: props.limits.elements })}</p>}
                        </section>

                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <nav aria-label={t('documents.editor.canvas.page', { n: '' }).trim()} className="flex flex-wrap items-center gap-1.5">
                                {layout.pages.map((_, i) => (
                                    <span key={i} className="inline-flex">
                                        <button
                                            type="button"
                                            className={`btn btn-sm min-h-11 ${i === pageIndex ? 'btn-primary' : 'btn-secondary'} ${layout.pages.length > 1 ? 'rounded-r-none' : ''}`}
                                            aria-current={i === pageIndex ? 'page' : undefined}
                                            onClick={() => {
                                                setPageIndex(i);
                                                setSelectedId(null);
                                            }}
                                        >
                                            {t('documents.editor.canvas.page', { n: i + 1 })}
                                        </button>
                                        {layout.pages.length > 1 && (
                                            <button type="button" className="btn btn-secondary btn-sm min-h-11 min-w-11 rounded-l-none border-l-0 px-0" onClick={() => removePage(i)} aria-label={t('documents.editor.canvas.remove_page', { n: i + 1 })}>
                                                <Trash weight="bold" size={14} aria-hidden />
                                            </button>
                                        )}
                                    </span>
                                ))}
                                {layout.pages.length < props.limits.pages && (
                                    <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={addPage}>
                                        <Plus weight="bold" size={16} aria-hidden />
                                        {t('documents.editor.canvas.add_page')}
                                    </button>
                                )}
                            </nav>
                            <div className="flex flex-wrap items-center gap-2">
                                <label htmlFor={sampleId} className="text-sm font-semibold">
                                    {t('documents.editor.canvas.sample')}
                                </label>
                                <select id={sampleId} className="input min-h-11 w-auto max-w-[220px]" value={person ?? ''} onChange={(e) => setPerson(e.target.value === '' ? null : Number(e.target.value))}>
                                    <option value="">{t('documents.editor.canvas.sample_labels')}</option>
                                    {props.people.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                                <div className="seg" role="group" aria-label={t('documents.editor.canvas.zoom', { pct: Math.round(zoom * 100) })}>
                                    <button type="button" className="min-h-11 px-2.5" aria-label={t('documents.editor.canvas.zoom_out')} onClick={() => setZoomMode(Math.max(0.2, Math.round((zoom - 0.1) * 10) / 10))}>
                                        <MagnifyingGlassMinus weight="bold" size={16} aria-hidden />
                                    </button>
                                    <button type="button" className="num min-h-11 min-w-[64px] px-2" aria-pressed={zoomMode === 'fit'} onClick={() => setZoomMode('fit')} title={t('documents.editor.canvas.zoom_fit')}>
                                        {zoomMode === 'fit' ? t('documents.editor.canvas.zoom_fit') : `${Math.round(zoom * 100)}%`}
                                    </button>
                                    <button type="button" className="min-h-11 px-2.5" aria-label={t('documents.editor.canvas.zoom_in')} onClick={() => setZoomMode(Math.min(3, Math.round((zoom + 0.1) * 10) / 10))}>
                                        <MagnifyingGlassPlus weight="bold" size={16} aria-hidden />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div aria-live="polite" className="min-h-[20px] text-sm text-muted">
                            {sample.state === 'loading' ? t('documents.editor.canvas.sample_loading') : sample.state === 'error' ? t('documents.editor.canvas.sample_failed') : null}
                        </div>

                        <div ref={stage} className="overflow-auto overscroll-contain rounded-md bg-panel p-6">
                            <Canvas
                                page={page}
                                size={size}
                                zoom={zoom}
                                selectedId={selectedId}
                                ctx={ctx}
                                overflow={overflow}
                                background={background}
                                label={t('documents.editor.canvas.label', { n: pageIndex + 1 })}
                                overflowLabel={t('documents.editor.canvas.overflow')}
                                onSelect={setSelectedId}
                                onLive={(id, rect) => history.live((d) => ({ ...d, layout: { pages: d.layout.pages.map((p, i) => (i === pageIndex ? { ...p, elements: p.elements.map((el) => (el.id === id ? ({ ...el, ...rect } as DocElement) : el)) } : p)) } }))}
                                onCheckpoint={history.checkpoint}
                                onSettle={history.settle}
                                onKeyDown={onCanvasKey}
                            />
                        </div>
                    </div>

                    <aside className="card flex flex-col gap-6 px-4 py-5 xl:sticky xl:top-6 xl:max-h-[calc(100dvh-48px)] xl:overflow-y-auto xl:overscroll-contain" aria-label={selected ? t('documents.editor.inspector.element') : t('documents.editor.inspector.template')}>
                        {selected ? (
                            <ElementPanel
                                key={selected.id}
                                el={selected}
                                fonts={props.fonts}
                                assets={props.assets}
                                groups={groups}
                                letterheadIsImage={props.letterhead.image !== null}
                                overflowing={overflow.has(selected.id)}
                                onChange={(patch, mergeKey) => editElement(selected.id, patch, mergeKey)}
                                onDuplicate={() => duplicate(selected)}
                                onDelete={() => remove(selected.id)}
                                onMove={(direction) => reorder(selected.id, direction)}
                                onDeselect={() => setSelectedId(null)}
                            />
                        ) : (
                            <TemplatePanel
                                meta={meta}
                                errors={errors}
                                nextNumber={nextNumber}
                                page={page}
                                pageIndex={pageIndex}
                                pageCount={layout.pages.length}
                                assets={props.assets}
                                onMeta={(patch, mergeKey) => history.set((d) => ({ ...d, meta: { ...d.meta, ...patch } }), mergeKey)}
                                onPage={(patch, mergeKey) => editPage((p) => ({ ...p, background: { ...p.background, ...patch } }), mergeKey)}
                            />
                        )}

                        <section aria-labelledby="layers-heading" className="flex flex-col gap-2 border-t border-line pt-4">
                            <h2 id="layers-heading" className="m-0 text-[13px] font-bold tracking-wide text-heading">
                                {t('documents.editor.layers.heading')}
                            </h2>
                            {page.elements.length === 0 ? (
                                <p className="help m-0">{t('documents.editor.layers.empty')}</p>
                            ) : (
                                <ul className="m-0 flex list-none flex-col gap-0.5 p-0">
                                    {[...page.elements].reverse().map((el) => {
                                        const name = typeLabel(el);
                                        const active = el.id === selectedId;
                                        return (
                                            <li key={el.id} className={`flex items-center gap-1 rounded-sm ${active ? 'bg-[var(--selected)]' : ''}`}>
                                                <button type="button" className="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-2 px-2 text-left text-sm" aria-pressed={active} onClick={() => setSelectedId(el.id)}>
                                                    <span className={`min-w-0 flex-1 truncate ${el.hidden ? 'text-muted line-through' : ''}`}>{name}</span>
                                                    {el.locked && <Lock weight="bold" size={14} className="flex-none text-muted" aria-label={t('documents.editor.layers.locked')} />}
                                                    {overflow.has(el.id) && <span className="sr-only">{t('documents.editor.canvas.overflow')}</span>}
                                                </button>
                                                <button
                                                    type="button"
                                                    className="inline-flex size-11 flex-none cursor-pointer items-center justify-center rounded-sm text-muted hover:bg-paper hover:text-ink"
                                                    aria-label={el.hidden ? t('documents.editor.layers.show', { name }) : t('documents.editor.layers.hide', { name })}
                                                    aria-pressed={el.hidden}
                                                    onClick={() => editElement(el.id, { hidden: !el.hidden })}
                                                >
                                                    {el.hidden ? <EyeSlash weight="bold" size={16} aria-hidden /> : <Eye weight="bold" size={16} aria-hidden />}
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </AppShell>
    );
}
