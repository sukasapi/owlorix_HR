import { Dialog } from '@/components/ui/Dialog';
import { useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { X } from '@phosphor-icons/react';
import { type FormEvent, useId } from 'react';
import { StepPicker, type StepValue } from './StepPicker';
import type { AssigneeOption, StageOption } from './taskTypes';

type MissingStage = StageOption & { optional?: boolean };

interface Props {
    projectId: number;
    subProjectId: number;
    /** Stages of the kind that have no task yet */
    stages: MissingStage[];
    people: AssigneeOption[];
    onClose: () => void;
}

/** A task for each ticked stage that the sub project does not have yet, with an optional assignee each (docs/18). */
export function AddStagesDialog({ projectId, subProjectId, stages, people, onClose }: Props) {
    const t = useT();
    const titleId = useId();
    // Optional stages (FX on a shot without simulation) start unticked
    const form = useForm({ steps: stages.filter((stage) => !stage.optional).map((stage) => ({ stage_id: stage.id, assignee_id: null })) as StepValue[] });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('projects.sub.stages', [projectId, subProjectId]), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[560px]" closeOnBackdrop={false}>
            <form onSubmit={submit} className="flex flex-col">
                <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
                    <h2 id={titleId} className="h2">
                        {t('projects.steps.add_title')}
                    </h2>
                    <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 px-0" aria-label={t('common.actions.close')}>
                        <X weight="bold" size={18} aria-hidden />
                    </button>
                </header>
                <div className="px-5 py-5 sm:px-7">
                    <StepPicker
                        legend={t('projects.steps.legend')}
                        help={t('projects.steps.add_help')}
                        stages={stages}
                        value={form.data.steps}
                        onChange={(steps) => form.setData('steps', steps)}
                        people={people}
                        errors={form.errors as Record<string, string | undefined>}
                    />
                </div>
                <footer className="flex justify-end gap-2.5 border-t border-line px-5 py-3.5 sm:px-7">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>
                        {t('common.actions.cancel')}
                    </button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || form.data.steps.length === 0}>
                        {form.processing ? t('common.actions.saving') : t('projects.steps.add_submit', { count: form.data.steps.length })}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}
