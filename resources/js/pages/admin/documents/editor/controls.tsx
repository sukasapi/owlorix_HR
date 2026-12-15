import { useT } from '@/lib/i18n';
import { router, usePage } from '@inertiajs/react';
import { Trash, UploadSimple, WarningCircle } from '@phosphor-icons/react';
import { type ReactNode, type RefObject, useEffect, useId, useRef, useState } from 'react';
import type { SharedProps } from '@/types';
import type { Asset, VariableGroup } from './model';

/** A number field that lets a person type freely and only passes on valid numbers, held to its range. */
export function NumberInput({ label, value, onChange, min, max, step = 0.5, className = '' }: { label: string; value: number; onChange: (n: number) => void; min: number; max: number; step?: number; className?: string }) {
    const id = useId();
    const [draft, setDraft] = useState(String(value));
    const focused = useRef(false);

    useEffect(() => {
        if (!focused.current) setDraft(String(value));
    }, [value]);

    return (
        <div className={`field ${className}`}>
            <label htmlFor={id} className="label text-[13px]">
                {label}
            </label>
            <input
                id={id}
                type="number"
                inputMode="decimal"
                className="input num min-h-11 px-2.5"
                min={min}
                max={max}
                step={step}
                value={draft}
                onFocus={() => {
                    focused.current = true;
                }}
                onBlur={() => {
                    focused.current = false;
                    setDraft(String(value));
                }}
                onChange={(e) => {
                    setDraft(e.target.value);
                    const n = Number(e.target.value.replace(',', '.'));
                    if (e.target.value.trim() !== '' && Number.isFinite(n)) onChange(Math.min(max, Math.max(min, n)));
                }}
            />
        </div>
    );
}

export function ColorInput({ label, value, onChange }: { label: string; value: string; onChange: (hex: string) => void }) {
    const id = useId();
    return (
        <div className="field">
            <label htmlFor={id} className="label text-[13px]">
                {label}
            </label>
            <span className="flex min-h-11 items-center gap-2">
                <input id={id} type="color" className="h-11 w-14 flex-none cursor-pointer rounded-sm border border-line-strong bg-surface p-1" value={value.toLowerCase()} onChange={(e) => onChange(e.target.value.toUpperCase())} />
                <span className="num text-sm text-muted">{value.toUpperCase()}</span>
            </span>
        </div>
    );
}

export function Check({ label, help, checked, onChange }: { label: string; help?: string; checked: boolean; onChange: (on: boolean) => void }) {
    return (
        <label className="flex min-h-11 cursor-pointer items-start gap-2.5 py-1">
            <input type="checkbox" className="mt-0.5 size-5 flex-none accent-[var(--primary-bg)]" checked={checked} onChange={(e) => onChange(e.target.checked)} />
            <span className="text-sm">
                <span className="font-semibold">{label}</span>
                {help && <span className="help block">{help}</span>}
            </span>
        </label>
    );
}

/** Two to four choices side by side; each button says whether it is on. */
export function Seg<T extends string>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: ReactNode; title?: string }[]; onChange: (v: T) => void }) {
    const id = useId();
    return (
        <div className="field">
            <span id={id} className="label text-[13px]">
                {label}
            </span>
            <div className="seg w-full" role="group" aria-labelledby={id}>
                {options.map((o) => (
                    <button key={o.value} type="button" className="min-h-11 flex-1 px-2" aria-pressed={value === o.value} title={o.title} aria-label={o.title} onClick={() => onChange(o.value)}>
                        {o.label}
                    </button>
                ))}
            </div>
        </div>
    );
}

export function SelectInput({ label, value, onChange, children, help }: { label: string; value: string; onChange: (v: string) => void; children: ReactNode; help?: ReactNode }) {
    const id = useId();
    return (
        <div className="field">
            <label htmlFor={id} className="label text-[13px]">
                {label}
            </label>
            <select id={id} className="input min-h-11" value={value} onChange={(e) => onChange(e.target.value)}>
                {children}
            </select>
            {help && <p className="help m-0">{help}</p>}
        </div>
    );
}

export function PanelSection({ title, children }: { title: string; children: ReactNode }) {
    const id = useId();
    return (
        <section aria-labelledby={id} className="flex flex-col gap-3 border-t border-line pt-4 first:border-t-0 first:pt-0">
            <h3 id={id} className="m-0 text-[13px] font-bold tracking-wide text-heading">
                {title}
            </h3>
            {children}
        </section>
    );
}

/**
 * The text box the "Sisipkan data" list writes into: the last text field that had focus, at its cursor, or the
 * fallback when none had focus yet.
 */
export interface InsertTarget {
    node: HTMLInputElement | HTMLTextAreaElement;
    apply: (value: string) => void;
}

export function InsertVariable({ groups, target, fallback }: { groups: VariableGroup[]; target: RefObject<InsertTarget | null>; fallback: (token: string) => void }) {
    const t = useT();
    const id = useId();

    const insert = (key: string) => {
        if (!key) return;
        const token = `{{${key}}}`;
        const current = target.current;
        if (!current || !current.node.isConnected) {
            fallback(token);
            return;
        }
        const { node } = current;
        const start = node.selectionStart ?? node.value.length;
        const end = node.selectionEnd ?? start;
        current.apply(node.value.slice(0, start) + token + node.value.slice(end));
        requestAnimationFrame(() => {
            node.focus();
            node.setSelectionRange(start + token.length, start + token.length);
        });
    };

    return (
        <div className="field">
            <label htmlFor={id} className="label text-[13px]">
                {t('documents.editor.inspector.insert')}
            </label>
            <select id={id} className="input min-h-11" value="" onChange={(e) => insert(e.target.value)}>
                <option value="">{t('documents.editor.inspector.insert_choose')}</option>
                {groups.map((g) => (
                    <optgroup key={g.group} label={g.label}>
                        {g.items.map((item) => (
                            <option key={item.key} value={item.key}>
                                {item.label}
                            </option>
                        ))}
                    </optgroup>
                ))}
            </select>
        </div>
    );
}

/**
 * Pick one of the studio's uploaded images, or upload a new one. Uploading keeps the editor as it is (the page
 * reloads its props only) and picks the new image.
 */
export function AssetPicker({ label, assets, value, onChange, allowNone = true }: { label: string; assets: Asset[]; value: number | null; onChange: (id: number | null) => void; allowNone?: boolean }) {
    const t = useT();
    const groupId = useId();
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const { errors } = usePage<SharedProps>().props;
    const [errorFor, setErrorFor] = useState<'file' | 'asset' | null>(null);

    const upload = (file: File | undefined) => {
        if (!file) return;
        const before = new Set(assets.map((a) => a.id));
        router.post(
            route('documents.assets.store'),
            { file },
            {
                forceFormData: true,
                preserveState: true,
                preserveScroll: true,
                onStart: () => {
                    setUploading(true);
                    setErrorFor('file');
                },
                onFinish: () => {
                    setUploading(false);
                    if (input.current) input.current.value = '';
                },
                onSuccess: (page) => {
                    const fresh = (page.props.assets as Asset[] | undefined)?.find((a) => !before.has(a.id));
                    if (fresh) onChange(fresh.id);
                },
            },
        );
    };

    const remove = (asset: Asset) => {
        if (!window.confirm(t('documents.editor.inspector.delete_asset_confirm', { name: asset.name }))) return;
        router.delete(route('documents.assets.destroy', asset.id), {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setErrorFor('asset'),
            onSuccess: () => {
                if (value === asset.id) onChange(null);
            },
        });
    };

    const error = errorFor ? errors[errorFor] : undefined;

    return (
        <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
            <legend id={groupId} className="label mb-1.5 text-[13px]">
                {label}
            </legend>
            <div role="radiogroup" aria-labelledby={groupId} className="grid max-h-[232px] grid-cols-3 gap-2 overflow-y-auto overscroll-contain p-0.5">
                {allowNone && (
                    <label className={`flex aspect-square cursor-pointer items-center justify-center rounded-sm border p-1 text-center text-[12px] ${value === null ? 'border-[var(--primary-bg)] bg-[var(--selected)]' : 'border-line'}`}>
                        <input type="radio" className="sr-only" checked={value === null} onChange={() => onChange(null)} />
                        {t('documents.editor.inspector.image_none')}
                    </label>
                )}
                {assets.map((asset) => (
                    <label
                        key={asset.id}
                        title={asset.name}
                        className={`relative flex aspect-square cursor-pointer items-center justify-center rounded-sm border bg-white p-1 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[var(--primary-bg)] ${value === asset.id ? 'border-2 border-[var(--primary-bg)]' : 'border-line'}`}
                    >
                        <input type="radio" className="sr-only" checked={value === asset.id} onChange={() => onChange(asset.id)} aria-label={asset.name} />
                        <img src={asset.url} alt="" className="max-h-full max-w-full object-contain" loading="lazy" />
                    </label>
                ))}
            </div>
            <input ref={input} type="file" accept="image/png,image/jpeg" className="sr-only" tabIndex={-1} aria-hidden onChange={(e) => upload(e.target.files?.[0])} />
            <div className="flex flex-wrap gap-2">
                <button type="button" className="btn btn-secondary btn-sm min-h-11" disabled={uploading} onClick={() => input.current?.click()}>
                    <UploadSimple weight="bold" size={16} aria-hidden />
                    {uploading ? t('documents.editor.inspector.uploading') : t('documents.editor.inspector.upload')}
                </button>
                {value !== null &&
                    assets
                        .filter((a) => a.id === value)
                        .map((asset) => (
                            <button key={asset.id} type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => remove(asset)} aria-label={t('documents.editor.inspector.delete_asset', { name: asset.name })}>
                                <Trash weight="bold" size={16} aria-hidden />
                                {t('documents.editor.inspector.delete')}
                            </button>
                        ))}
            </div>
            <p className="help m-0">{t('documents.editor.inspector.upload_help')}</p>
            {error && (
                <p className="error-text m-0 flex items-center gap-1.5" role="alert">
                    <WarningCircle weight="bold" size={15} aria-hidden />
                    {error}
                </p>
            )}
        </fieldset>
    );
}
