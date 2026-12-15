import type { PeopleColumn, PeopleElement } from './model';

/**
 * Mirror of App\Modules\Documents\Services\PeopleTable::plan: the columns of a recipient list, their widths, the
 * font size, and whether it splits into two tables, from text widths the same way the server measures them. A change
 * to one belongs in the other.
 */
export const PAD_X = 1.5;
export const PAD_Y = 0.7;
export const GAP = 5;
const MIN_SIZE = 7;
const SHRINK = 0.85;
const REFERENCE = 10;
/** Room added to each column beyond its text (mm): a text exactly as wide as its cell wraps on rounding. */
const SLACK = 0.4;
const MM_PER_PT = 25.4 / 72;

export const PEOPLE_COLUMNS: PeopleColumn[] = ['student_number', 'program', 'institution', 'division', 'period'];

export type PeopleRow = Record<'name' | PeopleColumn, string>;
export type Column = 'no' | 'name' | PeopleColumn;

/** Variable each column is read from, as VariableCatalog::PEOPLE_COLUMNS. */
const FROM: Record<'name' | PeopleColumn, string> = {
    name: 'person.name',
    student_number: 'internship.student_number',
    program: 'internship.program',
    institution: 'internship.institution',
    division: 'internship.division',
    period: 'internship.period',
};

export interface PeoplePlan {
    split: 1 | 2;
    size: number;
    fits: boolean;
    height: number;
    columns: Column[];
    widths: number[];
    tableWidth: number;
    chunks: number[];
}

/** Width in points of a text at a size (the canvas measurer). */
export type Measure = (text: string, bold: boolean, size: number) => number;

export function peopleColumns(el: PeopleElement): Column[] {
    return ['no', 'name', ...PEOPLE_COLUMNS.filter((c) => el.columns.includes(c))];
}

/** The people of a letter for many, or the one recipient from the values (PeopleTable::rows). */
export function peopleRows(values: Record<string, string>): PeopleRow[] {
    try {
        const rows = JSON.parse(values._people ?? '');
        if (Array.isArray(rows) && rows.length > 0) return rows.map((row) => Object.fromEntries(Object.keys(FROM).map((k) => [k, String(row?.[k] ?? '')])) as PeopleRow);
    } catch {
        // no list: one row from the values below
    }
    return [Object.fromEntries(Object.entries(FROM).map(([k, key]) => [k, values[key] ?? ''])) as PeopleRow];
}

/** Three rows of the given row, for a letter for many while no person is chosen. */
export function sampleRows(values: Record<string, string>): string {
    const row = peopleRows({ ...values, _people: '' })[0];
    return JSON.stringify([row, row, row]);
}

export function planPeople(el: PeopleElement, rows: PeopleRow[], labels: Record<Column, string>, measure: Measure): PeoplePlan {
    const columns = peopleColumns(el);
    const n = rows.length;
    const width = (text: string, bold: boolean) => (text === '' ? 0 : measure(text, bold, REFERENCE) * MM_PER_PT);
    const space = width('a a', false) - 2 * width('a', false);
    const words = (text: string, bold: boolean) => text.trim().split(/\s+/u).filter(Boolean).map((w) => width(w, bold));
    const head = columns.map((c) => words(labels[c] ?? '', true));
    const body = rows.map((row, i) => columns.map((c) => words(c === 'no' ? `${i + 1}.` : (row[c] ?? ''), false)));

    const sum = (ws: number[]) => ws.reduce((a, b) => a + b, 0) + Math.max(0, ws.length - 1) * space;
    const natural = columns.map((_, k) => Math.max(sum(head[k]), ...body.map((cells) => sum(cells[k]))));

    const attempt = (split: 1 | 2, size: number): PeoplePlan => {
        const tableWidth = split === 1 ? el.w : (el.w - GAP) / 2;
        const widths = columnWidths(natural, size, tableWidth);
        const lineHeight = size * el.line_height * MM_PER_PT;
        const rowHeight = (cells: number[][]) => Math.max(...cells.map((ws, k) => lines(ws, space, widths[k] - 2 * PAD_X, size / REFERENCE))) * lineHeight + 2 * PAD_Y;
        const first = Math.ceil(n / 2);
        const chunks = split === 1 ? [n] : [first, n - first];
        let start = 0;
        let tallest = 0;
        for (const count of chunks) {
            let height = el.header ? rowHeight(head) : 0;
            for (const cells of body.slice(start, start + count)) height += rowHeight(cells);
            tallest = Math.max(tallest, height);
            start += count;
        }
        return { split, size, fits: tallest <= el.h + 0.01, height: Math.round(tallest * 1000) / 1000, columns, widths, tableWidth, chunks };
    };

    const base = el.size;
    const canSplit = el.split && n > 1;
    const floor = canSplit ? Math.max(MIN_SIZE, base * SHRINK) : MIN_SIZE;

    for (const size of sizes(base, floor)) {
        const plan = attempt(1, size);
        if (plan.fits) return plan;
    }
    if (canSplit) {
        for (const size of sizes(base, MIN_SIZE)) {
            const plan = attempt(2, size);
            if (plan.fits) return plan;
        }
    }
    return attempt(canSplit ? 2 : 1, Math.min(base, MIN_SIZE));
}

function columnWidths(natural: number[], size: number, tableWidth: number): number[] {
    const widths = natural.map((w) => (w * size) / REFERENCE + 2 * PAD_X + SLACK);
    const rest = tableWidth - widths[0];
    const others = widths.slice(1).reduce((a, b) => a + b, 0);
    if (others <= rest) widths[1] += rest - others;
    else for (let k = 1; k < widths.length; k++) widths[k] *= rest / others;
    return widths.map((w) => Math.round(w * 1000) / 1000);
}

function lines(words: number[], space: number, inner: number, scale: number): number {
    let count = 1;
    let line = 0;
    for (const word of words) {
        const w = word * scale;
        if (line === 0) line = w;
        else if (line + space * scale + w <= inner + 0.001) line += space * scale + w;
        else {
            count++;
            line = w;
        }
    }
    return count;
}

function sizes(from: number, floor: number): number[] {
    const out: number[] = [];
    for (let s = from; s >= floor - 0.001; s = Math.round((s - 0.5) * 100) / 100) out.push(s);
    return out.length === 0 ? [from] : out;
}
