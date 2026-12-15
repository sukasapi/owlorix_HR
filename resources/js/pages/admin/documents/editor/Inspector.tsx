import { TextField } from '@/components/ui/Field';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CopySimple, Lock, LockOpen, Plus, TextAlignCenter, TextAlignJustify, TextAlignLeft, TextAlignRight, Trash, WarningCircle } from '@phosphor-icons/react';
import { type ReactNode, useId, useRef } from 'react';
import { AssetPicker, Check, ColorInput, InsertTarget, InsertVariable, NumberInput, PanelSection, Seg, SelectInput } from './controls';
import { type Asset, type DocElement, fieldKey, type FontOption, type Meta, type Page, type TextStyle, type VariableGroup } from './model';
import { PEOPLE_COLUMNS } from './peopleTable';

type Patch = Partial<DocElement>;

interface ElementPanelProps {
    el: DocElement;
    fonts: FontOption[];
    assets: Asset[];
    groups: VariableGroup[];
    /** Pengaturan dokumen uses a finished letterhead image, so the text styles of a letterhead do not apply. */
    letterheadIsImage: boolean;
    overflowing: boolean;
    onChange: (patch: Patch, mergeKey?: string) => void;
    onDuplicate: () => void;
    onDelete: () => void;
    onMove: (direction: 1 | -1) => void;
    onDeselect: () => void;
}

/** What the selected element is and how it looks. Every change is one undo step; typing in a field joins into one. */
export function ElementPanel({ el, fonts, assets, groups, letterheadIsImage, overflowing, onChange, onDuplicate, onDelete, onMove, onDeselect }: ElementPanelProps) {
    const t = useT();
    const target = useRef<InsertTarget | null>(null);
    const k = (field: string) => `${el.id}.${field}`;
    const set = (field: string, value: unknown, merge = false) => onChange({ [field]: value } as Patch, merge ? k(field) : undefined);
    const i = (key: string) => t(`documents.editor.inspector.${key}`);

    /** Text fields the Sisipkan data list can write into. */
    const insertable = (apply: (value: string) => void) => ({
        onFocus: (e: { currentTarget: HTMLInputElement | HTMLTextAreaElement }) => {
            target.current = { node: e.currentTarget, apply };
        },
    });

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="h2">{t(`documents.editor.type.${el.type}`)}</h2>
                <button type="button" className="link text-sm" onClick={onDeselect}>
                    {i('deselect')}
                </button>
            </div>
            <div className="flex flex-wrap gap-1.5">
                <IconButton label={i('duplicate')} onClick={onDuplicate}>
                    <CopySimple weight="bold" size={16} aria-hidden />
                </IconButton>
                <IconButton label={i('bring_forward')} onClick={() => onMove(1)}>
                    <ArrowUp weight="bold" size={16} aria-hidden />
                </IconButton>
                <IconButton label={i('send_backward')} onClick={() => onMove(-1)}>
                    <ArrowDown weight="bold" size={16} aria-hidden />
                </IconButton>
                <IconButton label={i('lock')} pressed={el.locked} onClick={() => set('locked', !el.locked)}>
                    {el.locked ? <Lock weight="bold" size={16} aria-hidden /> : <LockOpen weight="bold" size={16} aria-hidden />}
                </IconButton>
                <IconButton label={i('delete')} onClick={onDelete} danger>
                    <Trash weight="bold" size={16} aria-hidden />
                </IconButton>
            </div>

            {overflowing && (
                <p className="m-0 flex items-start gap-1.5 text-sm font-semibold text-danger" role="status">
                    <WarningCircle weight="bold" size={16} className="mt-px flex-none" aria-hidden />
                    {t('documents.editor.canvas.overflow')}
                </p>
            )}

            <PanelSection title={i('position')}>
                <div className="grid grid-cols-2 gap-2.5">
                    <NumberInput label={i('x')} value={el.x} min={-50} max={450} onChange={(n) => set('x', n, true)} />
                    <NumberInput label={i('y')} value={el.y} min={-50} max={450} onChange={(n) => set('y', n, true)} />
                    <NumberInput label={i('w')} value={el.w} min={1} max={450} onChange={(n) => set('w', n, true)} />
                    <NumberInput label={i('h')} value={el.h} min={0.5} max={450} onChange={(n) => set('h', n, true)} />
                </div>
                <TextField label={i('name')} maxLength={60} value={el.name} onChange={(e) => set('name', e.target.value, true)} />
            </PanelSection>

            {el.type === 'text' && (
                <PanelSection title={i('content')}>
                    <div className="field">
                        <label htmlFor={`content-${el.id}`} className="label text-[13px]">
                            {i('content')}
                        </label>
                        <textarea
                            id={`content-${el.id}`}
                            className="input min-h-[120px]"
                            maxLength={4000}
                            value={el.content}
                            aria-describedby={`content-help-${el.id}`}
                            onChange={(e) => set('content', e.target.value, true)}
                            {...insertable((v) => set('content', v))}
                        />
                        <p id={`content-help-${el.id}`} className="help m-0">
                            {i('content_help')}
                        </p>
                    </div>
                    <InsertVariable groups={groups} target={target} fallback={(token) => set('content', el.content + token)} />
                    <TextStyleFields el={el} fonts={fonts} set={set} />
                    <Seg
                        label={i('align')}
                        value={el.align}
                        onChange={(v) => set('align', v)}
                        options={[
                            { value: 'left', label: <TextAlignLeft weight="bold" size={18} aria-hidden />, title: i('align_left') },
                            { value: 'center', label: <TextAlignCenter weight="bold" size={18} aria-hidden />, title: i('align_center') },
                            { value: 'right', label: <TextAlignRight weight="bold" size={18} aria-hidden />, title: i('align_right') },
                            { value: 'justify', label: <TextAlignJustify weight="bold" size={18} aria-hidden />, title: i('align_justify') },
                        ]}
                    />
                    <div className="grid grid-cols-2 gap-x-3">
                        <Check label={i('bold')} checked={el.bold} onChange={(v) => set('bold', v)} />
                        <Check label={i('italic')} checked={el.italic} onChange={(v) => set('italic', v)} />
                        <Check label={i('underline')} checked={el.underline} onChange={(v) => set('underline', v)} />
                        <Check label={i('uppercase')} checked={el.uppercase} onChange={(v) => set('uppercase', v)} />
                    </div>
                    <NumberInput label={i('letter_spacing')} value={el.letter_spacing} min={-2} max={20} step={0.5} onChange={(n) => set('letter_spacing', n, true)} />
                    <Check label={i('fit')} help={i('fit_help')} checked={el.fit} onChange={(v) => set('fit', v)} />
                </PanelSection>
            )}

            {el.type === 'rows' && (
                <PanelSection title={i('rows')}>
                    {el.rows.map((row, n) => {
                        const update = (field: 'label' | 'value', value: string, merge = true) =>
                            onChange({ rows: el.rows.map((r, m) => (m === n ? { ...r, [field]: value } : r)) } as Patch, merge ? k(`rows.${n}.${field}`) : undefined);
                        return (
                            <div key={n} className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)_auto] items-end gap-1.5">
                                <RowInput label={t('documents.editor.inspector.row_label', { n: n + 1 })} value={row.label} max={200} onChange={(v) => update('label', v)} extra={insertable((v) => update('label', v, false))} />
                                <RowInput label={t('documents.editor.inspector.row_value', { n: n + 1 })} value={row.value} max={400} onChange={(v) => update('value', v)} extra={insertable((v) => update('value', v, false))} />
                                <IconButton label={t('documents.editor.inspector.remove_row', { n: n + 1 })} onClick={() => onChange({ rows: el.rows.filter((_, m) => m !== n) } as Patch)}>
                                    <Trash weight="bold" size={16} aria-hidden />
                                </IconButton>
                            </div>
                        );
                    })}
                    <button
                        type="button"
                        className="btn btn-secondary btn-sm min-h-11 self-start"
                        disabled={el.rows.length >= 20}
                        onClick={() => onChange({ rows: [...el.rows, { label: t('documents.editor.defaults.row_label'), value: '' }] } as Patch)}
                    >
                        <Plus weight="bold" size={16} aria-hidden />
                        {i('add_row')}
                    </button>
                    <InsertVariable
                        groups={groups}
                        target={target}
                        fallback={(token) => el.rows.length > 0 && onChange({ rows: el.rows.map((r, m) => (m === el.rows.length - 1 ? { ...r, value: r.value + token } : r)) } as Patch)}
                    />
                    <TextStyleFields el={el} fonts={fonts} set={set} />
                    <div className="grid grid-cols-2 gap-2.5">
                        <NumberInput label={i('label_width')} value={el.label_width} min={5} max={200} onChange={(n) => set('label_width', n, true)} />
                        <NumberInput label={i('gap')} value={el.gap} min={0} max={10} onChange={(n) => set('gap', n, true)} />
                    </div>
                </PanelSection>
            )}

            {el.type === 'image' && (
                <PanelSection title={i('image')}>
                    {el.source === 'asset' && <AssetPicker label={i('image')} assets={assets} value={el.asset_id} onChange={(id) => set('asset_id', id)} />}
                    <Seg
                        label={i('fit_mode')}
                        value={el.fit}
                        onChange={(v) => set('fit', v)}
                        options={[
                            { value: 'contain', label: i('fit_contain') },
                            { value: 'fill', label: i('fit_fill') },
                        ]}
                    />
                </PanelSection>
            )}

            {el.type === 'line' && (
                <PanelSection title={t('documents.editor.type.line')}>
                    <Seg
                        label={i('line_style')}
                        value={el.style}
                        onChange={(v) => set('style', v)}
                        options={[
                            { value: 'single', label: i('line_single') },
                            { value: 'double', label: i('line_double') },
                        ]}
                    />
                    <NumberInput label={i('thickness')} value={el.thickness} min={0.25} max={10} step={0.25} onChange={(n) => set('thickness', n, true)} />
                    <ColorInput label={i('color')} value={el.color} onChange={(v) => set('color', v, true)} />
                </PanelSection>
            )}

            {el.type === 'rect' && (
                <PanelSection title={t('documents.editor.type.rect')}>
                    <ColorInput label={i('stroke_color')} value={el.stroke_color} onChange={(v) => set('stroke_color', v, true)} />
                    <NumberInput label={i('stroke_width')} value={el.stroke_width} min={0} max={10} step={0.25} onChange={(n) => set('stroke_width', n, true)} />
                    <Check label={i('fill')} checked={el.fill !== null} onChange={(on) => set('fill', on ? '#F2F4F7' : null)} />
                    {el.fill !== null && <ColorInput label={i('fill')} value={el.fill} onChange={(v) => set('fill', v, true)} />}
                    <NumberInput label={i('radius')} value={el.radius} min={0} max={50} onChange={(n) => set('radius', n, true)} />
                </PanelSection>
            )}

            {el.type === 'qr' && <p className="help m-0">{i('qr_help')}</p>}

            {el.type === 'letterhead' && (
                <PanelSection title={t('documents.editor.type.letterhead')}>
                    <p className="help m-0">
                        {i(letterheadIsImage ? 'letterhead_image_help' : 'letterhead_help')}{' '}
                        <Link href={route('admin.documents.settings.edit')} className="link">
                            {i('letterhead_settings')}
                        </Link>
                    </p>
                    {!letterheadIsImage && (
                        <>
                            <SelectInput label={i('font')} value={el.font} onChange={(v) => set('font', v)}>
                                {fonts.map((f) => (
                                    <option key={f.key} value={f.key}>
                                        {f.label}
                                    </option>
                                ))}
                            </SelectInput>
                            <ColorInput label={i('color')} value={el.color} onChange={(v) => set('color', v, true)} />
                        </>
                    )}
                    <Seg
                        label={i('align')}
                        value={el.align}
                        onChange={(v) => set('align', v)}
                        options={[
                            { value: 'left', label: i('align_left') },
                            { value: 'center', label: i('align_center') },
                        ]}
                    />
                    {!letterheadIsImage && (
                        <>
                            <Check label={i('show_logo')} checked={el.show_logo} onChange={(v) => set('show_logo', v)} />
                            <div className="grid grid-cols-2 gap-2.5">
                                <NumberInput label={i('name_size')} value={el.name_size} min={8} max={40} onChange={(n) => set('name_size', n, true)} />
                                <NumberInput label={i('info_size')} value={el.info_size} min={6} max={20} onChange={(n) => set('info_size', n, true)} />
                            </div>
                        </>
                    )}
                    <SelectInput label={i('rule')} value={el.rule} onChange={(v) => set('rule', v)}>
                        <option value="none">{i('rule_none')}</option>
                        <option value="single">{i('line_single')}</option>
                        <option value="double">{i('line_double')}</option>
                    </SelectInput>
                    {el.rule !== 'none' && <ColorInput label={i('rule_color')} value={el.rule_color} onChange={(v) => set('rule_color', v, true)} />}
                </PanelSection>
            )}

            {el.type === 'signature' && (
                <PanelSection title={t('documents.editor.type.signature')}>
                    <p className="help m-0">{i('signer_from_template')}</p>
                    <fieldset className="m-0 flex flex-col gap-1 border-0 p-0">
                        <legend className="label mb-1 text-[13px]">{i('signature_mode')}</legend>
                        {(['wet', 'image'] as const).map((mode) => (
                            <label key={mode} className="flex min-h-11 cursor-pointer items-start gap-2.5 py-1">
                                <input type="radio" name={`mode-${el.id}`} className="mt-0.5 size-5 flex-none accent-[var(--primary-bg)]" checked={el.mode === mode} onChange={() => set('mode', mode)} />
                                <span className="text-sm">
                                    <span className="font-semibold">{i(`mode_${mode}`)}</span>
                                    <span className="help block">{i(`mode_${mode}_help`)}</span>
                                </span>
                            </label>
                        ))}
                    </fieldset>
                    {el.mode === 'image' && (
                        <>
                            <AssetPicker label={i('signature_image')} assets={assets} value={el.signature_asset_id} onChange={(id) => set('signature_asset_id', id)} />
                            <AssetPicker label={i('stamp_image')} assets={assets} value={el.stamp_asset_id} onChange={(id) => set('stamp_asset_id', id)} />
                        </>
                    )}
                    <Check label={i('show_date')} checked={el.show_date} onChange={(v) => set('show_date', v)} />
                    <NumberInput label={i('space')} value={el.space} min={8} max={60} onChange={(n) => set('space', n, true)} />
                    <TextStyleFields el={el} fonts={fonts} set={set} />
                    <Seg
                        label={i('align')}
                        value={el.align}
                        onChange={(v) => set('align', v)}
                        options={[
                            { value: 'left', label: <TextAlignLeft weight="bold" size={18} aria-hidden />, title: i('align_left') },
                            { value: 'center', label: <TextAlignCenter weight="bold" size={18} aria-hidden />, title: i('align_center') },
                            { value: 'right', label: <TextAlignRight weight="bold" size={18} aria-hidden />, title: i('align_right') },
                        ]}
                    />
                </PanelSection>
            )}

            {el.type === 'assessment' && (
                <PanelSection title={t('documents.editor.type.assessment')}>
                    <p className="help m-0">{i('assessment_help')}</p>
                    <TextStyleFields el={el} fonts={fonts} set={set} />
                    <ColorInput label={i('border_color')} value={el.border_color} onChange={(v) => set('border_color', v, true)} />
                </PanelSection>
            )}

            {el.type === 'people' && (
                <PanelSection title={t('documents.editor.type.people')}>
                    <p className="help m-0">{i('people_help')}</p>
                    <fieldset className="m-0 flex flex-col gap-1 border-0 p-0">
                        <legend className="label mb-1 p-0">{i('people_columns')}</legend>
                        {PEOPLE_COLUMNS.map((c) => (
                            <Check
                                key={c}
                                label={t(`documents.editor.inspector.people_column.${c}`)}
                                checked={el.columns.includes(c)}
                                onChange={(on) => set('columns', on ? PEOPLE_COLUMNS.filter((x) => x === c || el.columns.includes(x)) : el.columns.filter((x) => x !== c))}
                            />
                        ))}
                    </fieldset>
                    <TextStyleFields el={el} fonts={fonts} set={set} />
                    <Check label={i('people_header')} checked={el.header} onChange={(v) => set('header', v)} />
                    <Seg
                        label={i('people_borders')}
                        value={el.borders}
                        onChange={(v) => set('borders', v)}
                        options={[
                            { value: 'grid', label: i('borders_grid') },
                            { value: 'none', label: i('borders_none') },
                        ]}
                    />
                    {el.borders === 'grid' && <ColorInput label={i('border_color')} value={el.border_color} onChange={(v) => set('border_color', v, true)} />}
                    <Check label={i('people_split')} checked={el.split} onChange={(v) => set('split', v)} />
                    <Check label={i('people_pull_up')} help={i('people_pull_up_help')} checked={el.pull_up} onChange={(v) => set('pull_up', v)} />
                </PanelSection>
            )}
        </div>
    );
}

function TextStyleFields({ el, fonts, set }: { el: TextStyle & { id: string }; fonts: FontOption[]; set: (field: string, value: unknown, merge?: boolean) => void }) {
    const t = useT();
    const i = (key: string) => t(`documents.editor.inspector.${key}`);
    return (
        <>
            <SelectInput label={i('font')} value={el.font} onChange={(v) => set('font', v)}>
                {fonts.map((f) => (
                    <option key={f.key} value={f.key}>
                        {f.label}
                    </option>
                ))}
            </SelectInput>
            <div className="grid grid-cols-2 gap-2.5">
                <NumberInput label={i('size')} value={el.size} min={5} max={120} step={0.5} onChange={(n) => set('size', n, true)} />
                <NumberInput label={i('line_height')} value={el.line_height} min={0.8} max={3} step={0.05} onChange={(n) => set('line_height', n, true)} />
            </div>
            <ColorInput label={i('color')} value={el.color} onChange={(v) => set('color', v, true)} />
        </>
    );
}

function RowInput({ label, value, max, onChange, extra }: { label: string; value: string; max: number; onChange: (v: string) => void; extra: { onFocus: (e: { currentTarget: HTMLInputElement }) => void } }) {
    const id = useId();
    return (
        <div className="field min-w-0">
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <input id={id} className="input min-h-11 px-2.5 text-sm" maxLength={max} value={value} onChange={(e) => onChange(e.target.value)} {...extra} />
        </div>
    );
}

function IconButton({ label, onClick, children, pressed, danger }: { label: string; onClick: () => void; children: ReactNode; pressed?: boolean; danger?: boolean }) {
    return (
        <button
            type="button"
            className={`btn btn-secondary btn-sm min-h-11 min-w-11 px-0 ${danger ? 'text-danger' : ''}`}
            onClick={onClick}
            aria-label={label}
            title={label}
            aria-pressed={pressed}
        >
            {children}
        </button>
    );
}

interface TemplatePanelProps {
    meta: Meta;
    errors: Record<string, string>;
    nextNumber: string | null;
    page: Page;
    pageIndex: number;
    pageCount: number;
    assets: Asset[];
    onMeta: (patch: Partial<Meta>, mergeKey?: string) => void;
    onPage: (patch: Partial<Page['background']>, mergeKey?: string) => void;
}

/** Shown when no element is selected: the template's own settings and the open page. */
export function TemplatePanel({ meta, errors, nextNumber, page, pageIndex, assets, onMeta, onPage }: TemplatePanelProps) {
    const t = useT();
    const m = (key: string) => t(`documents.editor.meta.${key}`);
    const text = (key: 'name' | 'number_series' | 'number_format' | 'signer_name' | 'signer_title', max: number) => ({
        value: meta[key],
        maxLength: max,
        onChange: (e: { target: { value: string } }) => onMeta({ [key]: key === 'number_series' ? e.target.value.toUpperCase() : e.target.value }, `meta.${key}`),
        error: errors[key],
    });

    const fields = meta.manual_fields;
    const setField = (index: number, patch: Partial<(typeof fields)[number]>, merge?: string) => onMeta({ manual_fields: fields.map((f, n) => (n === index ? { ...f, ...patch } : f)) }, merge);

    return (
        <div className="flex flex-col gap-4">
            <h2 className="h2">{t('documents.editor.inspector.template')}</h2>

            <PanelSection title={m('name')}>
                <TextField label={m('name')} required {...text('name', 120)} />
                <div className="grid grid-cols-2 gap-2.5">
                    <SelectInput label={m('kind')} value={meta.kind} onChange={(v) => onMeta({ kind: v as Meta['kind'] })}>
                        {(['certificate', 'letter', 'form'] as const).map((k) => (
                            <option key={k} value={k}>
                                {t(`documents.kind.${k}`)}
                            </option>
                        ))}
                    </SelectInput>
                    <SelectInput label={m('audience')} value={meta.audience} onChange={(v) => onMeta({ audience: v as Meta['audience'] })}>
                        {(['intern', 'any'] as const).map((a) => (
                            <option key={a} value={a}>
                                {t(`documents.audience.${a}`)}
                            </option>
                        ))}
                    </SelectInput>
                    <SelectInput label={m('paper')} value={meta.paper} onChange={(v) => onMeta({ paper: v as Meta['paper'] })}>
                        {(['a4', 'f4', 'letter'] as const).map((p) => (
                            <option key={p} value={p}>
                                {t(`documents.paper.${p}`)}
                            </option>
                        ))}
                    </SelectInput>
                    <SelectInput label={m('orientation')} value={meta.orientation} onChange={(v) => onMeta({ orientation: v as Meta['orientation'] })}>
                        {(['portrait', 'landscape'] as const).map((o) => (
                            <option key={o} value={o}>
                                {t(`documents.orientation.${o}`)}
                            </option>
                        ))}
                    </SelectInput>
                </div>
                <SelectInput label={m('locale')} value={meta.locale} onChange={(v) => onMeta({ locale: v as Meta['locale'] })}>
                    <option value="id">{m('locale_id')}</option>
                    <option value="en">{m('locale_en')}</option>
                </SelectInput>
                <Check label={m('one_for_all')} help={m('one_for_all_help')} checked={meta.one_for_all} onChange={(v) => onMeta({ one_for_all: v })} />
            </PanelSection>

            <PanelSection title={m('numbering')}>
                <TextField label={m('series')} help={m('series_help')} required spellCheck={false} {...text('number_series', 30)} />
                <TextField label={m('format')} help={m('format_help')} required spellCheck={false} className="num" {...text('number_format', 120)} />
                {nextNumber && <p className="num m-0 text-sm break-all">{t('documents.editor.meta.next_number', { number: nextNumber })}</p>}
            </PanelSection>

            <PanelSection title={m('signer')}>
                <p className="help m-0">{m('signer_help')}</p>
                <TextField label={m('signer_name')} {...text('signer_name', 120)} />
                <TextField label={m('signer_title')} {...text('signer_title', 120)} />
            </PanelSection>

            <PanelSection title={m('manual')}>
                <p className="help m-0">{m('manual_help')}</p>
                {fields.map((field, n) => (
                    <div key={n} className="flex flex-col gap-1.5 rounded-md border border-line p-2.5">
                        <div className="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-1.5">
                            <TextField label={t('documents.editor.meta.manual_label', { n: n + 1 })} maxLength={60} value={field.label} onChange={(e) => setField(n, { label: e.target.value }, `meta.manual.${n}.label`)} error={errors[`manual_fields.${n}.label`]} />
                            <IconButton label={t('documents.editor.meta.manual_remove', { n: n + 1 })} onClick={() => onMeta({ manual_fields: fields.filter((_, i) => i !== n) })}>
                                <Trash weight="bold" size={16} aria-hidden />
                            </IconButton>
                        </div>
                        <TextField
                            label={t('documents.editor.meta.manual_key', { n: n + 1 })}
                            className="num"
                            maxLength={30}
                            spellCheck={false}
                            value={field.key}
                            onChange={(e) => setField(n, { key: e.target.value.toLowerCase() }, `meta.manual.${n}.key`)}
                            error={errors[`manual_fields.${n}.key`]}
                            help={`{{manual.${field.key}}}`}
                        />
                        <Check label={m('manual_required')} checked={field.required} onChange={(v) => setField(n, { required: v })} />
                    </div>
                ))}
                <button
                    type="button"
                    className="btn btn-secondary btn-sm min-h-11 self-start"
                    disabled={fields.length >= 10}
                    onClick={() => {
                        const label = `${m('manual_label').replace(':n', String(fields.length + 1))}`;
                        onMeta({ manual_fields: [...fields, { key: fieldKey(label, fields.map((f) => f.key)), label, required: true }] });
                    }}
                >
                    <Plus weight="bold" size={16} aria-hidden />
                    {m('manual_add')}
                </button>
                {errors.manual_fields && <p className="error-text m-0">{errors.manual_fields}</p>}
            </PanelSection>

            <PanelSection title={`${m('background')} · ${t('documents.editor.inspector.page', { n: pageIndex + 1 })}`}>
                <ColorInput label={m('background_color')} value={page.background.color} onChange={(v) => onPage({ color: v }, `page.${pageIndex}.color`)} />
                <AssetPicker label={m('background_image')} assets={assets} value={page.background.asset_id} onChange={(id) => onPage({ asset_id: id })} />
                <p className="help m-0">{m('background_image_help')}</p>
            </PanelSection>
        </div>
    );
}
