import type { DocumentKind, ManualField } from '@/pages/documents/shared';

/**
 * The layout the editor works on. It mirrors App\Modules\Documents\Services\LayoutRules: sizes in millimetres, font
 * sizes in points. The server cleans every saved layout again, so these types are a convenience, not the guard.
 */
export type ElementType = 'text' | 'rows' | 'image' | 'line' | 'rect' | 'qr' | 'letterhead' | 'signature' | 'assessment' | 'people';

interface Base {
    id: string;
    type: ElementType;
    name: string;
    x: number;
    y: number;
    w: number;
    h: number;
    locked: boolean;
    hidden: boolean;
}

export interface TextStyle {
    font: string;
    size: number;
    color: string;
    line_height: number;
}

export interface TextElement extends Base, TextStyle {
    type: 'text';
    content: string;
    bold: boolean;
    italic: boolean;
    underline: boolean;
    uppercase: boolean;
    align: 'left' | 'center' | 'right' | 'justify';
    letter_spacing: number;
    fit: boolean;
}

export interface RowsElement extends Base, TextStyle {
    type: 'rows';
    rows: { label: string; value: string }[];
    label_width: number;
    gap: number;
}

export interface ImageElement extends Base {
    type: 'image';
    source: 'asset' | 'logo';
    asset_id: number | null;
    fit: 'contain' | 'fill';
}

export interface LineElement extends Base {
    type: 'line';
    color: string;
    thickness: number;
    style: 'single' | 'double';
}

export interface RectElement extends Base {
    type: 'rect';
    stroke_color: string;
    stroke_width: number;
    fill: string | null;
    radius: number;
}

export interface QrElement extends Base {
    type: 'qr';
}

export interface LetterheadElement extends Base {
    type: 'letterhead';
    font: string;
    color: string;
    align: 'left' | 'center';
    show_logo: boolean;
    name_size: number;
    info_size: number;
    rule: 'none' | 'single' | 'double';
    rule_color: string;
}

export interface SignatureElement extends Base, TextStyle {
    type: 'signature';
    align: 'left' | 'center' | 'right';
    show_date: boolean;
    mode: 'image' | 'wet';
    signature_asset_id: number | null;
    stamp_asset_id: number | null;
    space: number;
}

export interface AssessmentElement extends Base, TextStyle {
    type: 'assessment';
    border_color: string;
}

export type PeopleColumn = 'student_number' | 'program' | 'institution' | 'division' | 'period';

/** Recipient list (PeopleTable on the server): number and name always, the other columns as chosen. */
export interface PeopleElement extends Base, TextStyle {
    type: 'people';
    columns: PeopleColumn[];
    header: boolean;
    borders: 'grid' | 'none';
    border_color: string;
    split: boolean;
    pull_up: boolean;
}

export type DocElement = TextElement | RowsElement | ImageElement | LineElement | RectElement | QrElement | LetterheadElement | SignatureElement | AssessmentElement | PeopleElement;

export interface Page {
    background: { color: string; asset_id: number | null };
    elements: DocElement[];
}

export interface Layout {
    pages: Page[];
}

export type Paper = 'a4' | 'f4' | 'letter';
export type Orientation = 'portrait' | 'landscape';

export interface Meta {
    name: string;
    kind: DocumentKind;
    audience: 'intern' | 'any';
    paper: Paper;
    orientation: Orientation;
    locale: 'id' | 'en';
    number_series: string;
    number_format: string;
    signer_name: string;
    signer_title: string;
    manual_fields: ManualField[];
    one_for_all: boolean;
}

export interface Asset {
    id: number;
    name: string;
    url: string;
    width: number;
    height: number;
}

export interface FontOption {
    key: string;
    label: string;
    family: string;
}

export interface VariableGroup {
    group: string;
    label: string;
    items: { key: string; label: string }[];
}

export interface Logo {
    url: string;
    width: number;
    height: number;
}

/** CSS and dompdf (at 96 dpi) agree: 1 mm is 96 / 25.4 px. */
export const PX_PER_MM = 96 / 25.4;
export const MM_PER_PT = 25.4 / 72;

export function pageSize(sizes: Record<Paper, [number, number]>, paper: Paper, orientation: Orientation): [number, number] {
    const [w, h] = sizes[paper] ?? [210, 297];
    return orientation === 'landscape' ? [h, w] : [w, h];
}

export function newId() {
    const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    let id = '';
    for (let i = 0; i < 10; i++) id += chars[Math.floor(Math.random() * chars.length)];
    return id;
}

export function round(value: number, step = 0.01) {
    return Math.round(value / step) * step;
}

export function mm(value: number) {
    return Math.round(value * 100) / 100;
}

const INK = '#1D2939';
const HEADING = '#13212F';

export type AddKind = 'text' | 'rows' | 'asset' | 'logo' | 'line' | 'rect' | 'qr' | 'letterhead' | 'signature' | 'assessment' | 'people';

/** A new element of the given kind, centred on the page. Defaults match LayoutRules so a save changes nothing. */
export function createElement(kind: AddKind, page: [number, number], labels: { text: string; rowLabel: string; name: string }, font: string): DocElement {
    const [pw, ph] = page;
    const base = (w: number, h: number) => ({ id: newId(), name: '', x: mm((pw - w) / 2), y: mm((ph - h) / 2), w, h, locked: false, hidden: false });
    const text = { font, size: 12, color: INK, line_height: 1.4 };

    switch (kind) {
        case 'text':
            return { ...base(120, 10), ...text, type: 'text', content: labels.text, bold: false, italic: false, underline: false, uppercase: false, align: 'left', letter_spacing: 0, fit: false };
        case 'rows':
            return { ...base(140, 14), ...text, type: 'rows', rows: [{ label: labels.name, value: '{{person.name}}' }, { label: labels.rowLabel, value: '' }], label_width: 35, gap: 0.5 };
        case 'asset':
            return { ...base(40, 30), type: 'image', source: 'asset', asset_id: null, fit: 'contain' };
        case 'logo':
            return { ...base(30, 20), type: 'image', source: 'logo', asset_id: null, fit: 'contain' };
        case 'line':
            return { ...base(120, 0.5), type: 'line', color: INK, thickness: 1, style: 'single' };
        case 'rect':
            return { ...base(80, 40), type: 'rect', stroke_color: INK, stroke_width: 1, fill: null, radius: 0 };
        case 'qr':
            return { ...base(22, 22), type: 'qr' };
        case 'letterhead':
            return {
                ...base(Math.min(170, pw - 40), 32),
                x: 20,
                y: 12,
                type: 'letterhead',
                font: 'tinos',
                color: HEADING,
                align: 'center',
                show_logo: true,
                name_size: 16,
                info_size: 10,
                rule: 'double',
                rule_color: HEADING,
            };
        case 'signature':
            return { ...base(80, 45), ...text, type: 'signature', align: 'center', show_date: true, mode: 'wet', signature_asset_id: null, stamp_asset_id: null, space: 22 };
        case 'assessment':
            return { ...base(160, 75), ...text, size: 11, line_height: 1.3, type: 'assessment', border_color: '#5B6676' };
        case 'people':
            return { ...base(160, 70), ...text, line_height: 1.3, type: 'people', columns: ['student_number'], header: true, borders: 'grid', border_color: '#5B6676', split: true, pull_up: true };
    }
}

const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

/** Mirror of LetterNumber::format, for the number shown while editing. */
export function formatNumber(format: string, sequence: number, series: string, orgCode: string, date: Date): string {
    const text = format.replace(/\{n(?::([1-6]))?\}/g, (_, digits: string | undefined) => String(sequence).padStart(Number(digits ?? 1), '0'));
    const month = date.getMonth();
    return text
        .replaceAll('{seri}', series)
        .replaceAll('{kode}', orgCode)
        .replaceAll('{romawi}', ROMAN[month])
        .replaceAll('{bulan}', String(month + 1).padStart(2, '0'))
        .replaceAll('{tahun}', String(date.getFullYear()));
}

export function validNumberFormat(format: string) {
    if (!/\{n(?::[1-6])?\}/.test(format) || !format.includes('{tahun}')) return false;
    const rest = format.replace(/\{n(?::[1-6])?\}|\{seri\}|\{kode\}|\{romawi\}|\{bulan\}|\{tahun\}/g, '');
    return !rest.includes('{') && !rest.includes('}');
}

/** A field code from its label: "Keperluan surat" gives keperluan_surat. */
export function fieldKey(label: string, taken: string[]) {
    let key =
        label
            .normalize('NFKD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^[^a-z]+/, '')
            .replace(/_+$/, '')
            .slice(0, 26) || 'isian';
    const stem = key;
    for (let n = 2; taken.includes(key); n++) key = `${stem}_${n}`;
    return key;
}
