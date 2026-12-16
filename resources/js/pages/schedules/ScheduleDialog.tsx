import { Dialog } from '@/components/ui/Dialog';
import { SelectField, TextAreaField, TextField } from '@/components/ui/Field';
import { Notice } from '@/components/ui/Notice';
import { formatTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { AssigneePicker } from '@/pages/projects/AssigneePicker';
import { studioToday, type AssigneeOption } from '@/pages/projects/taskTypes';
import type { SharedProps } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Trash, X } from '@phosphor-icons/react';
import { type FormEvent, type ReactNode, useCallback, useEffect, useId, useMemo, useState } from 'react';
import { JoinMeeting, useMeetingMoment, usePlaceName } from './Join';
import { JSON_HEADERS, type Meeting, type ProjectRef, type Schedule, type ScheduleOptions, type ScheduleType } from './types';
import { describeWhen } from './when';

/** The server allows up to 30 PIC per jadwal (ScheduleRequest::MAX_PEOPLE). */
const MAX_PEOPLE = 30;

/** The choice in Tempat rapat that stands for the jadwal's own link; any other value is a room id. */
const OWN_LINK = 'own';

interface Props {
    /** The jadwal to show or edit; leave out to add a new one */
    schedule?: Schedule;
    /** On a project page the project is set and not offered as a choice */
    fixedProject?: ProjectRef;
    canManage: boolean;
    onClose: () => void;
    /** After a save or delete, so the list that opened the dialog can load again */
    onSaved: () => void;
}

/**
 * One jadwal (docs/21). Project Managers, Project Directors, and Superadmin get the form; everyone else reads the
 * details, because a jadwal row on the board has no page of its own.
 */
export function ScheduleDialog({ schedule, fixedProject, canManage, onClose, onSaved }: Props) {
    const titleId = useId();

    return (
        <Dialog open onClose={onClose} labelledBy={titleId} width="max-w-[600px]" closeOnBackdrop={!canManage}>
            {canManage ? (
                <ScheduleForm schedule={schedule} fixedProject={fixedProject} titleId={titleId} onClose={onClose} onSaved={onSaved} />
            ) : (
                schedule && <ScheduleView schedule={schedule} titleId={titleId} onClose={onClose} />
            )}
        </Dialog>
    );
}

type OptionsLoad = { state: 'loading' } | { state: 'failed' } | { state: 'ready'; data: ScheduleOptions };

function useScheduleOptions() {
    const [load, setLoad] = useState<OptionsLoad>({ state: 'loading' });

    const fetchOptions = useCallback(async (signal?: AbortSignal) => {
        try {
            const response = await fetch(route('schedules.options'), { headers: JSON_HEADERS, credentials: 'same-origin', signal });
            if (!response.ok) throw new Error(String(response.status));
            setLoad({ state: 'ready', data: (await response.json()) as ScheduleOptions });
        } catch (error) {
            if ((error as Error).name !== 'AbortError') setLoad({ state: 'failed' });
        }
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        void fetchOptions(controller.signal);
        return () => controller.abort();
    }, [fetchOptions]);

    return {
        load,
        retry: () => {
            setLoad({ state: 'loading' });
            void fetchOptions();
        },
    };
}

function DialogHeader({ titleId, title, onClose }: { titleId: string; title: string; onClose: () => void }) {
    const t = useT();

    return (
        <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-7">
            <h2 id={titleId} className="h2 min-w-0 break-words">
                {title}
            </h2>
            <button type="button" onClick={onClose} className="btn btn-secondary btn-sm min-h-11 min-w-11 flex-none px-0" aria-label={t('common.actions.close')}>
                <X weight="bold" size={18} aria-hidden />
            </button>
        </header>
    );
}

function typeHelp(type: ScheduleType | undefined, t: (key: string) => string): string | undefined {
    if (!type) return undefined;
    if (type.uses_time && type.multi_day) return t('schedules.form.type_help_both');
    if (type.uses_time) return t('schedules.form.type_help_time');
    if (type.multi_day) return t('schedules.form.type_help_days');
    return t('schedules.form.type_help_plain');
}

function ScheduleForm({ schedule, fixedProject, titleId, onClose, onSaved }: { schedule?: Schedule; fixedProject?: ProjectRef; titleId: string; onClose: () => void; onSaved: () => void }) {
    const t = useT();
    const timezone = usePage<SharedProps>().props.app.timezone;
    const editing = schedule !== undefined;
    const { load, retry } = useScheduleOptions();
    const [failed, setFailed] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [place, setPlace] = useState(schedule?.meeting?.room ? String(schedule.meeting.room.id) : schedule?.meeting ? OWN_LINK : '');

    const form = useForm({
        schedule_type_id: schedule?.type ? String(schedule.type.id) : '',
        title: schedule?.title ?? '',
        project_id: fixedProject ? String(fixedProject.id) : schedule?.project ? String(schedule.project.id) : '',
        starts_on: schedule?.starts_on ?? studioToday(timezone),
        ends_on: schedule && schedule.ends_on !== schedule.starts_on ? schedule.ends_on : '',
        start_time: schedule?.start_time ?? '',
        end_time: schedule?.end_time ?? '',
        people: schedule?.people.map((p) => p.id) ?? ([] as number[]),
        note: schedule?.note ?? '',
        meeting_room_id: null as number | null,
        meeting_url: schedule?.meeting?.own_url ?? '',
    });

    // Keep an entry's own kind, project, and people on offer even when they are no longer offered to new entries
    const options = load.state === 'ready' ? load.data : null;
    const types = useMemo(() => {
        const list = options?.types ?? [];
        return schedule?.type && !list.some((type) => type.id === schedule.type?.id) ? [...list, schedule.type] : list;
    }, [options, schedule]);
    const projects = useMemo(() => {
        const list = options?.projects ?? [];
        return schedule?.project && !list.some((p) => p.id === schedule.project?.id) ? [...list, schedule.project] : list;
    }, [options, schedule]);
    const people = useMemo<AssigneeOption[]>(() => {
        const list = options?.people ?? [];
        const missing = (schedule?.people ?? []).filter((p) => !list.some((o) => o.id === p.id)).map((p) => ({ ...p, username: '', active: false }));
        return [...list, ...missing];
    }, [options, schedule]);

    // A new entry starts on the first kind on offer
    useEffect(() => {
        if (!editing && form.data.schedule_type_id === '' && types.length > 0) form.setData('schedule_type_id', String(types[0].id));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [types]);

    const ownRoom = schedule?.meeting?.room ?? null;
    const rooms = options?.rooms ?? [];

    const type = types.find((item) => String(item.id) === form.data.schedule_type_id);

    const failOptions = {
        onHttpException: () => {
            setFailed(true);
            return false;
        },
        onNetworkError: () => {
            setFailed(true);
            return false;
        },
    };

    const done = () => {
        onSaved();
        onClose();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFailed(false);
        if (type?.uses_time && place === OWN_LINK && form.data.meeting_url.trim() === '') {
            form.setError('meeting_url', t('rooms.form.url_required'));
            return;
        }
        form.transform((data) => ({
            ...data,
            schedule_type_id: data.schedule_type_id === '' ? null : Number(data.schedule_type_id),
            project_id: data.project_id === '' ? null : Number(data.project_id),
            ends_on: type?.multi_day && data.ends_on !== '' ? data.ends_on : null,
            start_time: type?.uses_time && data.start_time !== '' ? data.start_time : null,
            end_time: type?.uses_time && data.end_time !== '' ? data.end_time : null,
            note: data.note.trim() || null,
            meeting_room_id: place === '' || place === OWN_LINK ? null : Number(place),
            meeting_url: place === OWN_LINK ? data.meeting_url.trim() : null,
        }));
        const visit = { preserveScroll: true, preserveState: true, onSuccess: done, ...failOptions };
        if (schedule) form.put(route('schedules.update', schedule.id), visit);
        else form.post(route('schedules.store'), visit);
    };

    const remove = () => {
        if (!schedule || !window.confirm(t('schedules.form.delete_confirm', { name: schedule.title }))) return;
        setFailed(false);
        router.delete(route('schedules.destroy', schedule.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setDeleting(true),
            onFinish: () => setDeleting(false),
            onSuccess: done,
            ...failOptions,
        });
    };

    const peopleError = Object.entries(form.errors as Record<string, string | undefined>).find(([key]) => key === 'people' || key.startsWith('people.'))?.[1];
    const noTypes = options !== null && types.length === 0;

    return (
        <form onSubmit={submit} className="flex flex-col" noValidate>
            <DialogHeader titleId={titleId} title={editing ? t('schedules.form.edit_title') : t('schedules.form.create_title')} onClose={onClose} />

            <div className="flex flex-col gap-[18px] px-5 py-5 sm:px-7">
                {failed && <Notice tone="danger">{t('schedules.form.failed')}</Notice>}

                {load.state === 'loading' && (
                    <p className="m-0 text-muted" role="status">
                        {t('schedules.form.loading')}
                    </p>
                )}

                {load.state === 'failed' && (
                    <div className="flex flex-col items-start gap-3">
                        <Notice tone="danger">{t('schedules.form.options_failed')}</Notice>
                        <button type="button" className="btn btn-secondary btn-sm min-h-11" onClick={retry}>
                            {t('common.actions.retry')}
                        </button>
                    </div>
                )}

                {noTypes && <Notice tone="info">{t('schedules.form.no_types')}</Notice>}

                {options !== null && !noTypes && (
                    <>
                        <div className="grid gap-[18px] sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                            <SelectField
                                label={t('schedules.form.type')}
                                help={typeHelp(type, t)}
                                value={form.data.schedule_type_id}
                                onChange={(e) => form.setData('schedule_type_id', e.target.value)}
                                error={form.errors.schedule_type_id}
                            >
                                {types.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.is_active ? item.name : t('schedules.form.type_inactive', { name: item.name })}
                                    </option>
                                ))}
                            </SelectField>
                            <TextField
                                data-autofocus
                                label={t('schedules.form.title')}
                                help={t('schedules.form.title_help')}
                                required
                                maxLength={120}
                                autoComplete="off"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                error={form.errors.title}
                            />
                        </div>

                        {fixedProject ? (
                            <p className="m-0 text-sm">
                                <span className="font-semibold">{t('schedules.form.project')}:</span> {fixedProject.name}
                            </p>
                        ) : (
                            <SelectField
                                label={t('schedules.form.project')}
                                help={t('schedules.form.project_help')}
                                value={form.data.project_id}
                                onChange={(e) => form.setData('project_id', e.target.value)}
                                error={form.errors.project_id}
                            >
                                <option value="">{t('schedules.form.project_none')}</option>
                                {projects.map((project) => (
                                    <option key={project.id} value={project.id}>
                                        {project.code ? `${project.code} · ${project.name}` : project.name}
                                    </option>
                                ))}
                            </SelectField>
                        )}

                        <div className="grid gap-[18px] sm:grid-cols-2">
                            <TextField
                                label={type?.multi_day ? t('schedules.form.starts_on_period') : t('schedules.form.starts_on')}
                                type="date"
                                required
                                value={form.data.starts_on}
                                onChange={(e) => form.setData('starts_on', e.target.value)}
                                error={form.errors.starts_on}
                            />
                            {type?.multi_day && (
                                <TextField
                                    label={t('schedules.form.ends_on')}
                                    help={t('schedules.form.ends_on_help')}
                                    type="date"
                                    min={form.data.starts_on || undefined}
                                    value={form.data.ends_on}
                                    onChange={(e) => form.setData('ends_on', e.target.value)}
                                    error={form.errors.ends_on}
                                />
                            )}
                        </div>

                        {type?.uses_time && (
                            <div className="grid gap-[18px] sm:grid-cols-2">
                                <TextField
                                    label={t('schedules.form.start_time')}
                                    type="time"
                                    required
                                    value={form.data.start_time}
                                    onChange={(e) => form.setData('start_time', e.target.value)}
                                    error={form.errors.start_time}
                                />
                                <TextField
                                    label={t('schedules.form.end_time')}
                                    help={t('schedules.form.end_time_help')}
                                    type="time"
                                    value={form.data.end_time}
                                    onChange={(e) => form.setData('end_time', e.target.value)}
                                    error={form.errors.end_time}
                                />
                            </div>
                        )}

                        {type?.uses_time && (
                            <>
                                <SelectField
                                    label={t('rooms.form.place')}
                                    help={t('rooms.form.place_help')}
                                    value={place}
                                    onChange={(e) => {
                                        setPlace(e.target.value);
                                        form.clearErrors('meeting_room_id', 'meeting_url');
                                    }}
                                    error={form.errors.meeting_room_id}
                                >
                                    <option value="">{t('rooms.form.none')}</option>
                                    {rooms.map((room) => (
                                        <option key={room.id} value={room.id}>
                                            {t('rooms.form.room', { name: room.name, service: room.service })}
                                        </option>
                                    ))}
                                    {/* Keep an entry's own room on offer when it was closed since */}
                                    {ownRoom && !rooms.some((room) => room.id === ownRoom.id) && <option value={ownRoom.id}>{t('rooms.form.room_closed', { name: ownRoom.name })}</option>}
                                    <option value={OWN_LINK}>{t('rooms.form.own')}</option>
                                </SelectField>
                                {ownRoom && place === String(ownRoom.id) && !schedule?.meeting?.usable && <Notice tone="info">{t('rooms.form.room_blocked')}</Notice>}
                                {place === OWN_LINK && (
                                    <>
                                        <TextField
                                            label={t('rooms.form.url')}
                                            help={`${t('rooms.form.url_help', { domains: options.domains.join(', ') })} ${t('rooms.form.url_private')}`}
                                            type="url"
                                            inputMode="url"
                                            required
                                            maxLength={500}
                                            autoComplete="off"
                                            spellCheck={false}
                                            value={form.data.meeting_url}
                                            onChange={(e) => form.setData('meeting_url', e.target.value)}
                                            error={form.errors.meeting_url}
                                        />
                                        {schedule?.meeting?.own_url && !schedule.meeting.usable && form.data.meeting_url === schedule.meeting.own_url && (
                                            <Notice tone="info">{t('rooms.form.url_blocked')}</Notice>
                                        )}
                                    </>
                                )}
                            </>
                        )}

                        <AssigneePicker
                            people={people}
                            value={form.data.people}
                            onChange={(ids) => form.setData('people', ids)}
                            max={MAX_PEOPLE}
                            error={peopleError}
                            textsFrom="schedules.form.pic"
                        />

                        <TextAreaField
                            label={t('schedules.form.note')}
                            help={t('schedules.form.note_help')}
                            rows={3}
                            maxLength={2000}
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                            error={form.errors.note}
                        />
                    </>
                )}
            </div>

            <footer className="flex flex-wrap items-center justify-between gap-2.5 border-t border-line px-5 py-3.5 sm:px-7">
                {editing ? (
                    <button type="button" className="btn btn-quiet" onClick={remove} disabled={deleting || form.processing}>
                        <Trash weight="bold" size={18} aria-hidden />
                        {t('schedules.form.delete')}
                    </button>
                ) : (
                    <span />
                )}
                <div className="flex flex-wrap justify-end gap-2.5">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>
                        {t('common.actions.cancel')}
                    </button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || deleting || options === null || noTypes}>
                        {form.processing ? t('common.actions.saving') : editing ? t('schedules.form.submit_edit') : t('schedules.form.submit_create')}
                    </button>
                </div>
            </footer>
        </form>
    );
}

/** Read-only details for people who do not set jadwal. */
function ScheduleView({ schedule, titleId, onClose }: { schedule: Schedule; titleId: string; onClose: () => void }) {
    const t = useT();
    const locale = useLocale();

    return (
        <div className="flex flex-col">
            <DialogHeader titleId={titleId} title={schedule.title} onClose={onClose} />
            {schedule.type && <p className="m-0 px-5 pt-4 text-sm text-muted sm:px-7">{schedule.type.name}</p>}
            <dl className="m-0 flex flex-col gap-4 px-5 py-5 sm:px-7">
                <Fact label={t('schedules.form.view.when')}>
                    <span className="num">{describeWhen(schedule, locale, t)}</span>
                </Fact>
                <Fact label={t('schedules.form.view.project')}>
                    {schedule.project && schedule.href ? (
                        <Link href={schedule.href} className="link">
                            {schedule.project.name}
                        </Link>
                    ) : (
                        t('schedules.item.no_project')
                    )}
                </Fact>
                <Fact label={t('schedules.form.view.pic')}>{schedule.everyone ? t('schedules.item.everyone') : schedule.people.map((p) => p.name).join(', ')}</Fact>
                {schedule.meeting && <Place schedule={schedule} meeting={schedule.meeting} />}
                {schedule.note && (
                    <Fact label={t('schedules.form.view.note')}>
                        <span className="whitespace-pre-line break-words">{schedule.note}</span>
                    </Fact>
                )}
            </dl>
            <footer className="flex justify-end border-t border-line px-5 py-3.5 sm:px-7">
                <button type="button" className="btn btn-secondary" onClick={onClose}>
                    {t('common.actions.close')}
                </button>
            </footer>
        </div>
    );
}

/** Where it meets, and either Masuk or why there is no Masuk yet. */
function Place({ schedule, meeting }: { schedule: Schedule; meeting: Meeting }) {
    const t = useT();
    const locale = useLocale();
    const placeName = usePlaceName();
    const moment = useMeetingMoment(meeting);
    const service = meeting.room && meeting.service ? ` (${meeting.service})` : '';

    const why = () => {
        if (!meeting.usable) return t(meeting.room ? 'rooms.join.room_closed' : 'rooms.join.link_blocked');
        if (meeting.url === null) return t('rooms.join.private');
        if (moment === 'early') return t('rooms.join.opens', { time: formatTime(meeting.opens_at, locale) });
        return moment === 'over' ? t('rooms.join.over') : null;
    };
    const reason = why();

    return (
        <Fact label={t('schedules.form.view.place')}>
            <span className="break-words">
                {placeName(meeting)}
                {service}
            </span>
            {reason && <span className="num block text-sm text-muted">{reason}</span>}
            <span className="mt-2 block empty:hidden">
                <JoinMeeting schedule={schedule} />
            </span>
        </Fact>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-sm font-semibold text-muted">{label}</dt>
            <dd className="m-0">{children}</dd>
        </div>
    );
}
