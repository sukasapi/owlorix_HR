import { formatShortDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Fragment, useId, useMemo } from 'react';
import { SubProjectList } from './SubProjectList';
import { PersonLine } from './TaskBits';
import { CellChip } from './TrackBits';
import { cellState, formatFieldValue, type PartField, type ProjectTypeWithParts, type StageOption, type SubProjectData, sumField, type TrackTask, type TypePart } from './taskTypes';

interface Props {
    projectId: number;
    type: ProjectTypeWithParts | null;
    subs: SubProjectData[];
    tasks: TrackTask[];
    waitingIds: number[];
    canManage: boolean;
}

/**
 * Sub projects grouped by kind, each kind as a grid: one row per sub project, one column per stage, the state of the
 * stage in each cell (docs/18 section 4). This is how a studio reads a production at a glance: which shot is in which
 * step. Inside a kind, sub projects of one group (a scene) sit together under a row with the group's totals, and the
 * kind's extra fields (duration, render device) get their own columns. Kinds without stages, and sub projects without
 * a kind, keep the plain list with progress.
 */
export function StageGrid({ projectId, type, subs, tasks, waitingIds, canManage }: Props) {
    const t = useT();
    const parts = type?.parts ?? [];
    const partIds = new Set(parts.map((part) => part.id));
    const loose = subs.filter((sub) => !sub.part_id || !partIds.has(sub.part_id));
    const groups = parts.map((part) => ({ part, subs: subs.filter((sub) => sub.part_id === part.id) })).filter((group) => group.subs.length > 0);
    const index = useMemo(() => buildIndex(tasks, waitingIds), [tasks, waitingIds]);

    if (subs.length === 0) {
        return <SubProjectList projectId={projectId} items={[]} canManage={canManage} />;
    }

    return (
        <div className="mt-4 flex flex-col gap-9">
            {groups.map(({ part, subs: inPart }) =>
                part.stages.length > 0 ? (
                    <PartGrid key={part.id} projectId={projectId} part={part} subs={inPart} index={index} />
                ) : (
                    <PartList key={part.id} title={part.name} projectId={projectId} subs={inPart} canManage={canManage} />
                ),
            )}
            {loose.length > 0 && <PartList title={groups.length > 0 ? t('projects.part.none') : null} projectId={projectId} subs={loose} canManage={canManage} />}
        </div>
    );
}

function PartList({ title, projectId, subs, canManage }: { title: string | null; projectId: number; subs: SubProjectData[]; canManage: boolean }) {
    const headingId = useId();

    return (
        <section aria-labelledby={title ? headingId : undefined}>
            {title && (
                <h3 id={headingId} className="m-0 flex items-baseline gap-2 text-base font-semibold">
                    {title} <span className="num font-normal text-muted">({subs.length})</span>
                </h3>
            )}
            <div className={title ? '' : '-mt-4'}>
                <SubProjectList projectId={projectId} items={subs} canManage={canManage} />
            </div>
        </section>
    );
}

interface Cell {
    tasks: TrackTask[];
    href: string | null;
    mine: boolean;
    done: number;
}

interface GridIndex {
    /** "<sub id>:<stage id>" to the tasks there */
    cells: Map<string, TrackTask[]>;
    /** sub id to its tasks, proposals left out */
    bySub: Map<number, TrackTask[]>;
    waiting: Set<number>;
}

function buildIndex(tasks: TrackTask[], waitingIds: number[]): GridIndex {
    const cells = new Map<string, TrackTask[]>();
    const bySub = new Map<number, TrackTask[]>();

    for (const task of tasks) {
        if (task.stage) {
            const key = `${task.sub_project_id}:${task.stage.id}`;
            cells.set(key, [...(cells.get(key) ?? []), task]);
        }
        if (task.status !== 'proposed') bySub.set(task.sub_project_id, [...(bySub.get(task.sub_project_id) ?? []), task]);
    }

    return { cells, bySub, waiting: new Set(waitingIds) };
}

function cellFor(projectId: number, sub: SubProjectData, stage: StageOption, index: GridIndex): Cell {
    const here = index.cells.get(`${sub.id}:${stage.id}`) ?? [];
    const href = here.length === 1 ? route('tasks.show', here[0].id) : here.length > 1 ? `${route('projects.sub.show', [projectId, sub.id])}?tahap=${stage.id}` : null;

    return { tasks: here, href, mine: here.some((task) => index.waiting.has(task.id)), done: here.filter((task) => task.status === 'done').length };
}

/** Sub projects by group in the order they come (the server sorts by group, then name); null holds the ungrouped. */
function byGroup(subs: SubProjectData[]): { name: string | null; subs: SubProjectData[] }[] {
    const groups = new Map<string | null, SubProjectData[]>();
    for (const sub of subs) {
        const key = sub.group_name || null;
        groups.set(key, [...(groups.get(key) ?? []), sub]);
    }
    return [...groups.entries()].map(([name, list]) => ({ name, subs: list }));
}

/** "Durasi 412 f" for each number field with values, joined for a heading or a group row. */
function totalsLine(fields: PartField[], subs: SubProjectData[], locale: string): string {
    return fields
        .filter((field) => field.type === 'number')
        .map((field) => {
            const total = sumField(field, subs);
            return total === null ? null : `${field.label} ${formatFieldValue(field, total, locale, '')}`;
        })
        .filter(Boolean)
        .join(' · ');
}

function PartGrid({ projectId, part, subs, index }: { projectId: number; part: TypePart; subs: SubProjectData[]; index: GridIndex }) {
    const t = useT();
    const locale = useLocale();
    const headingId = useId();
    const groups = byGroup(subs);
    const grouped = groups.some((group) => group.name !== null);
    const fields = part.fields ?? [];
    const columns = 1 + fields.length + part.stages.length + 1;
    const totals = totalsLine(fields, subs, locale);
    const yes = t('projects.fields.yes');

    const progress = (sub: SubProjectData) => {
        const mine = index.bySub.get(sub.id) ?? [];
        return { done: mine.filter((task) => task.status === 'done').length, total: mine.length };
    };

    return (
        <section aria-labelledby={headingId}>
            <h3 id={headingId} className="m-0 flex flex-wrap items-baseline gap-x-2 text-base font-semibold">
                {part.name} <span className="num font-normal text-muted">({subs.length})</span>
                {totals && <span className="num text-sm font-normal text-muted">{totals}</span>}
            </h3>

            {/* Wide screens: the grid. The first column stays in view while the stages scroll sideways. */}
            <div className="table-wrap mt-2 hidden md:block">
                <table className="table">
                    <caption className="sr-only">{t('projects.grid.caption', { part: part.name })}</caption>
                    <thead>
                        <tr>
                            <th scope="col" className="sticky left-0 z-[1] bg-surface">
                                {part.name}
                            </th>
                            {fields.map((field) => (
                                <th key={`f${field.id}`} scope="col" className="text-muted">
                                    {field.label}
                                </th>
                            ))}
                            {part.stages.map((stage) => (
                                <th key={stage.id} scope="col">
                                    {stage.name}
                                </th>
                            ))}
                            <th scope="col">{t('projects.grid.progress')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {groups.map((group) => (
                            <Fragment key={group.name ?? '-'}>
                                {grouped && (
                                    <tr className="bg-paper">
                                        <th scope="colgroup" colSpan={columns} className="text-left">
                                            <span className="font-semibold">{group.name ?? t('projects.group.none')}</span>
                                            <span className="num ml-3 text-sm font-normal text-muted">
                                                {[t('projects.group.count', { count: group.subs.length }), totalsLine(fields, group.subs, locale)].filter(Boolean).join(' · ')}
                                            </span>
                                        </th>
                                    </tr>
                                )}
                                {group.subs.map((sub) => {
                                    const p = progress(sub);
                                    return (
                                        <tr key={sub.id}>
                                            <th scope="row" className="sticky left-0 z-[1] min-w-[180px] bg-surface text-left font-normal">
                                                <Link href={route('projects.sub.show', [projectId, sub.id])} className="font-semibold break-words text-ink hover:underline">
                                                    {sub.name}
                                                </Link>
                                                <span className="mt-0.5 flex flex-wrap items-center gap-x-3 text-sm text-muted">
                                                    {sub.lead && <span>{sub.lead.name}</span>}
                                                    {sub.due_date && <span className="num">{formatShortDate(sub.due_date, locale)}</span>}
                                                </span>
                                            </th>
                                            {fields.map((field) => (
                                                <td key={`f${field.id}`} className="num text-sm whitespace-nowrap">
                                                    {formatFieldValue(field, sub.field_values?.[String(field.id)], locale, yes)}
                                                </td>
                                            ))}
                                            {part.stages.map((stage) => {
                                                const cell = cellFor(projectId, sub, stage, index);
                                                const chip = <CellChip state={cellState(cell.tasks)} mine={cell.mine} optional={stage.optional} />;
                                                const count =
                                                    cell.tasks.length > 1 ? <span className="num ml-1.5 text-sm text-muted">{t('projects.grid.count', { done: cell.done, total: cell.tasks.length })}</span> : null;

                                                return (
                                                    <td key={stage.id} className="whitespace-nowrap">
                                                        {cell.href ? (
                                                            <Link href={cell.href} className="inline-flex min-h-11 items-center rounded-[var(--radius-sm)] hover:underline">
                                                                <span className="sr-only">{t('projects.grid.cell_label', { sub: sub.name, stage: stage.name })}</span>
                                                                {chip}
                                                                {count}
                                                            </Link>
                                                        ) : (
                                                            chip
                                                        )}
                                                    </td>
                                                );
                                            })}
                                            <td className="num text-sm whitespace-nowrap">
                                                {p.total === 0 ? <span className="text-muted">{t('projects.grid.no_tasks')}</span> : t('projects.grid.count', { done: p.done, total: p.total })}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </Fragment>
                        ))}
                    </tbody>
                </table>
            </div>

            {/* Phones: one block per sub project with its stages as rows, read top to bottom like the pipeline */}
            <ul className="card m-0 mt-2 list-none divide-y divide-line p-0 md:hidden">
                {groups.flatMap((group) => [
                    ...(grouped
                        ? [
                              <li key={`g-${group.name ?? '-'}`} className="bg-paper px-4 py-2">
                                  <span className="font-semibold">{group.name ?? t('projects.group.none')}</span>
                                  <span className="num ml-2 text-sm text-muted">{[t('projects.group.count', { count: group.subs.length }), totalsLine(fields, group.subs, locale)].filter(Boolean).join(' · ')}</span>
                              </li>,
                          ]
                        : []),
                    ...group.subs.map((sub) => {
                        const p = progress(sub);
                        const values = fields.map((field) => formatFieldValue(field, sub.field_values?.[String(field.id)], locale, field.label)).filter(Boolean);
                        return (
                            <li key={sub.id} className="px-4 py-3.5">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <Link href={route('projects.sub.show', [projectId, sub.id])} className="font-semibold break-words text-ink hover:underline">
                                            {sub.name}
                                        </Link>
                                        <div className="mt-1 flex flex-wrap items-center gap-x-3 text-sm text-muted">
                                            <PersonLine person={sub.lead} fallback={t('tasks.sub.no_lead')} />
                                            {values.length > 0 && <span className="num">{values.join(' · ')}</span>}
                                        </div>
                                    </div>
                                    <span className="num flex-none text-sm">{p.total > 0 && t('projects.grid.count', { done: p.done, total: p.total })}</span>
                                </div>
                                <ul className="rows m-0 mt-2 list-none p-0">
                                    {part.stages.map((stage) => {
                                        const cell = cellFor(projectId, sub, stage, index);
                                        const inner = (
                                            <>
                                                <span className="text-sm">{stage.name}</span>
                                                <CellChip state={cellState(cell.tasks)} mine={cell.mine} optional={stage.optional} />
                                            </>
                                        );
                                        return (
                                            <li key={stage.id}>
                                                {cell.href ? (
                                                    <Link href={cell.href} className="flex min-h-11 items-center justify-between gap-3">
                                                        {inner}
                                                    </Link>
                                                ) : (
                                                    <span className="flex min-h-11 items-center justify-between gap-3">{inner}</span>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            </li>
                        );
                    }),
                ])}
            </ul>
        </section>
    );
}
