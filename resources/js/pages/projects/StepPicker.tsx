import { useT } from '@/lib/i18n';
import { useId } from 'react';
import type { AssigneeOption, StageOption } from './taskTypes';

export interface StepValue {
    stage_id: number;
    assignee_id: number | null;
}

interface Props {
    /** In pipeline order; that is also the order the tasks are made in */
    stages: StageOption[];
    value: StepValue[];
    onChange: (value: StepValue[]) => void;
    /** Project members who can be put on a stage task; empty hides the picker per stage */
    people: AssigneeOption[];
    errors?: Record<string, string | undefined>;
    legend: string;
    help?: string;
}

/**
 * The stages to make a task for, one row each: tick the stage, then optionally pick who works on it (docs/18 section
 * 5). Ticked rows keep pipeline order whatever order they were ticked in.
 */
export function StepPicker({ stages, value, onChange, people, errors = {}, legend, help }: Props) {
    const t = useT();
    const helpId = useId();
    const legendId = useId();
    const chosen = new Map(value.map((step) => [step.stage_id, step.assignee_id]));
    const active = people.filter((person) => person.active);

    const set = (next: Map<number, number | null>) => onChange(stages.filter((stage) => next.has(stage.id)).map((stage) => ({ stage_id: stage.id, assignee_id: next.get(stage.id) ?? null })));

    const toggle = (stageId: number, on: boolean) => {
        const next = new Map(chosen);
        if (on) next.set(stageId, null);
        else next.delete(stageId);
        set(next);
    };

    const assign = (stageId: number, assigneeId: string) => {
        const next = new Map(chosen);
        next.set(stageId, assigneeId === '' ? null : Number(assigneeId));
        set(next);
    };

    const stepError = Object.entries(errors).find(([key]) => key === 'steps' || key.startsWith('steps.'))?.[1];

    return (
        <div role="group" className="min-w-0" aria-labelledby={legendId} aria-describedby={help ? helpId : undefined}>
            <div className="flex flex-wrap items-end justify-between gap-2">
                <p id={legendId} className="label m-0">
                    {legend}
                </p>
                <div className="flex gap-1">
                    <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => set(new Map(stages.map((stage) => [stage.id, chosen.get(stage.id) ?? null])))}>
                        {t('projects.steps.all')}
                    </button>
                    <button type="button" className="btn btn-quiet btn-sm min-h-11" onClick={() => set(new Map())}>
                        {t('projects.steps.none')}
                    </button>
                </div>
            </div>
            {help && (
                <p id={helpId} className="help m-0 mt-1">
                    {help}
                </p>
            )}
            <ul className="rows m-0 mt-2 list-none rounded-[var(--radius-md)] border border-line p-0">
                {stages.map((stage) => {
                    const on = chosen.has(stage.id);
                    const selectId = `step-${stage.id}-assignee`;

                    return (
                        <li key={stage.id} className="flex flex-col gap-2 px-3 py-2 sm:flex-row sm:items-center sm:justify-between">
                            <label className="flex min-h-11 cursor-pointer items-center gap-3">
                                <input type="checkbox" className="size-5 flex-none accent-[var(--primary-bg)]" checked={on} onChange={(e) => toggle(stage.id, e.target.checked)} />
                                <span className="font-semibold">{stage.name}</span>
                            </label>
                            {on && active.length > 0 && (
                                <span className="flex items-center gap-2 sm:w-[240px]">
                                    <label htmlFor={selectId} className="text-sm whitespace-nowrap text-muted">
                                        {t('projects.steps.assignee')}
                                        <span className="sr-only">, {stage.name}</span>
                                    </label>
                                    <select id={selectId} className="input min-h-11 min-w-0 flex-1 py-1.5 text-sm" value={chosen.get(stage.id) ?? ''} onChange={(e) => assign(stage.id, e.target.value)}>
                                        <option value="">{t('projects.steps.nobody')}</option>
                                        {active.map((person) => (
                                            <option key={person.id} value={person.id}>
                                                {person.name}
                                            </option>
                                        ))}
                                    </select>
                                </span>
                            )}
                        </li>
                    );
                })}
            </ul>
            {stepError && (
                <p className="error-text m-0 mt-1.5" role="alert">
                    {stepError}
                </p>
            )}
        </div>
    );
}
