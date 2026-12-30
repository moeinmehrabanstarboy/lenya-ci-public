import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import type { FormEvent } from 'react';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDate } from '@/lib/persian-calendar';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type AgingBucket = {
    direction: 'incoming' | 'outgoing';
    currency: string;
    status: 'registered' | 'deposited' | 'issued' | 'returned';
    bucket: 'overdue' | 'due_today' | 'due_7_days' | 'due_30_days' | 'later';
    count: number;
    amount: string;
};

type WeightedMaturity = {
    direction: 'incoming' | 'outgoing';
    currency: string;
    count: number;
    amount: string;
    weightedDayOffset: number;
    weightedDate: string;
};

type WorkingCalendarOverride = {
    id: number;
    calendarDate: string;
    isWorkingDay: boolean;
    label: string;
};

type CalendarEventSnapshot = {
    working_days?: number[];
    calendar_date?: string;
    is_working_day?: boolean;
    label?: string;
    is_active?: boolean;
};

type WorkingCalendarEvent = {
    id: number;
    overrideId: number | null;
    eventKey: string;
    before: CalendarEventSnapshot | null;
    after: CalendarEventSnapshot | null;
    metadata: Record<string, unknown> | null;
    occurredAt: string;
    actorName: string | null;
};

type WorkingCalendar = {
    configured: boolean;
    workingDays: number[];
    overrides: WorkingCalendarOverride[];
    events: WorkingCalendarEvent[];
    updatedAt: string | null;
    canManage: boolean;
    scope: 'workspace';
    defaultPolicy: string;
    adjustmentPolicy: string;
};

type AdjustedMaturity = {
    direction: 'incoming' | 'outgoing';
    currency: string;
    adjustedDueDate: string;
    businessDayOffset: number;
    count: number;
    amount: string;
    shiftedCount: number;
    maxCalendarShiftDays: number;
};

type Props = {
    workspace: { id: number; name: string; timezone: string };
    asOf: string;
    workingCalendar: WorkingCalendar;
    adjustedMaturities: {
        rows: AdjustedMaturity[];
        totalOpenCheques: number;
        includedCheques: number;
        truncated: boolean;
        basis: string;
        shiftPolicy: string;
    };
    dayCountBasis: 'calendar_days';
    roundingPolicy: 'half_up_to_whole_day';
    excludedStatuses: string[];
    buckets: AgingBucket[];
    weightedMaturities: WeightedMaturity[];
};

function formatWorkspaceDateTime(
    value: string | null,
    timezone: string,
): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    }).format(date);
}

const statusLabels: Record<AgingBucket['status'], string> = {
    registered: 'ثبت‌شده',
    deposited: 'واگذار به بانک',
    issued: 'صادرشده',
    returned: 'برگشتی و تعیین‌تکلیف‌نشده',
};

const labels: Record<AgingBucket['bucket'], string> = {
    overdue: 'سررسید گذشته',
    due_today: 'سررسید امروز',
    due_7_days: 'تا ۷ روز آینده',
    due_30_days: 'تا ۳۰ روز آینده',
    later: 'بیش از ۳۰ روز',
};

export default function ChequeAgingPage() {
    const page = usePage<{ locale?: string }>();
    const props = page.props as unknown as Props;
    const locale = normalizeLocale(page.props.locale);
    const workingDaysForm = useForm({
        working_days: props.workingCalendar.workingDays.map(String),
    });
    const overrideForm = useForm({
        calendar_date: props.asOf,
        is_working_day: false,
        label: '',
    });
    const workingDaysValidation = useSmartFormValidation(
        workingDaysForm.data,
        {
            working_days: {
                label: translate(locale, 'cheques.field.workingDays'),
                required: true,
                minItems: 1,
                maxItems: 7,
            },
        },
        locale,
    );
    const overrideValidation = useSmartFormValidation(
        overrideForm.data,
        {
            calendar_date: {
                label: translate(locale, 'cheques.field.calendarDate'),
                type: 'date',
                required: true,
            },
            is_working_day: {
                label: translate(locale, 'cheques.field.calendarStatus'),
                required: true,
            },
            label: {
                label: translate(locale, 'cheques.field.calendarLabel'),
                required: true,
                minLength: 1,
                maxLength: 120,
            },
        },
        locale,
    );

    function focusInvalid(formId: string): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(`#${formId} [aria-invalid="true"]`)
                ?.focus();
        });
    }

    const weekdayLabels: Record<number, string> = {
        1: 'دوشنبه',
        2: 'سه‌شنبه',
        3: 'چهارشنبه',
        4: 'پنجشنبه',
        5: 'جمعه',
        6: 'شنبه',
        7: 'یکشنبه',
    };

    function toggleWorkingDay(day: number, checked: boolean) {
        const current = workingDaysForm.data.working_days;
        workingDaysForm.setData(
            'working_days',
            checked
                ? [...current, String(day)].sort(
                      (left, right) => Number(left) - Number(right),
                  )
                : current.filter((value) => Number(value) !== day),
        );
        workingDaysForm.clearErrors('working_days');
        workingDaysValidation.clearFieldError('working_days');
    }

    function saveWorkingDays(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (workingDaysForm.processing) return;

        if (!workingDaysValidation.validate()) {
            focusInvalid('cheque-working-days-form');
            return;
        }

        const selectedDays = workingDaysForm.data.working_days.map(Number);
        if (
            selectedDays.some(
                (day) => !Number.isInteger(day) || day < 1 || day > 7,
            ) ||
            new Set(selectedDays).size !== selectedDays.length
        ) {
            workingDaysForm.setError(
                'working_days',
                translate(locale, 'forms.validation.summary'),
            );
            focusInvalid('cheque-working-days-form');
            return;
        }

        workingDaysForm.post(
            '/workspaces/' + props.workspace.id + '/cheques/working-calendar',
            {
                preserveScroll: true,
                onSuccess: () => workingDaysValidation.clearErrors(),
                onError: () => focusInvalid('cheque-working-days-form'),
            },
        );
    }

    function saveOverride(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (overrideForm.processing) return;

        if (!overrideValidation.validate()) {
            focusInvalid('cheque-calendar-override-form');
            return;
        }

        overrideForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheques/working-calendar/overrides',
            {
                preserveScroll: true,
                onSuccess: () => {
                    overrideForm.reset('label');
                    overrideValidation.clearErrors();
                },
                onError: () => focusInvalid('cheque-calendar-override-form'),
            },
        );
    }

    function disableOverride(overrideId: number) {
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheques/working-calendar/overrides/' +
                overrideId +
                '/disable',
            {},
            { preserveScroll: true },
        );
    }

    const groups = props.buckets.reduce<Record<string, AgingBucket[]>>(
        (result, item) => {
            const key =
                item.direction + ':' + item.currency + ':' + item.status;
            (result[key] ??= []).push(item);
            return result;
        },
        {},
    );

    return (
        <>
            <Head title={'گزارش سررسید چک‌ها ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--cheques mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>گزارش سررسید و مطالبات چک</>}
                    description={
                        <>
                            مبنای گزارش: {props.asOf} · مبالغ هر ارز جداگانه
                            محاسبه شده‌اند.
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/cheques'
                                }
                                className="text-sm text-muted-foreground hover:underline"
                            >
                                بازگشت به دفتر چک‌ها
                            </Link>
                        </>
                    }
                >
                    <div className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50/90 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                        <Link
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/cheques/aging/export'
                            }
                            className="inline-flex rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                        >
                            دریافت گزارش CSV
                        </Link>
                    </div>
                </PageContextHeader>
                <BusinessTaskSection
                    className="cheque-working-calendar-card"
                    title="تقویم کاری و تعطیلات فضای کاری"
                    description="روزهای کاری و استثناهای تقویم را برای محاسبه سررسید چک‌ها تعیین کنید."
                >
                    <div className="space-y-1">
                        {!props.workingCalendar.configured ? (
                            <p className="rounded-lg bg-muted/40 p-3 text-xs leading-5">
                                هنوز تقویم ثبت نشده است؛ فعلاً همه روزهای هفته روز
                                کاری محسوب می‌شوند و تاریخ سررسید جابه‌جا نمی‌شود.
                            </p>
                        ) : (
                            <p className="text-xs text-muted-foreground">
                                آخرین تغییر:{' '}
                                {formatWorkspaceDateTime(
                                    props.workingCalendar.updatedAt,
                                    props.workspace.timezone,
                                )}
                            </p>
                        )}
                    </div>

                    {props.workingCalendar.canManage ? (
                        <>
                            <form
                                id="cheque-working-days-form"
                                noValidate
                                onSubmit={saveWorkingDays}
                                className="space-y-3"
                            >
                                <p className="text-sm font-medium">
                                    {translate(
                                        locale,
                                        'cheques.field.workingDays',
                                    )}
                                </p>
                                <fieldset
                                    id="cheque-working-days-group"
                                    tabIndex={
                                        workingDaysForm.errors.working_days ||
                                        workingDaysValidation.errors
                                            .working_days
                                            ? -1
                                            : undefined
                                    }
                                    aria-invalid={Boolean(
                                        workingDaysForm.errors.working_days ??
                                        workingDaysValidation.errors
                                            .working_days,
                                    )}
                                    aria-describedby={
                                        workingDaysForm.errors.working_days ||
                                        workingDaysValidation.errors
                                            .working_days
                                            ? 'cheque-working-days-error'
                                            : undefined
                                    }
                                    className="flex flex-wrap gap-3"
                                >
                                    {Object.entries(weekdayLabels).map(
                                        ([key, label]) => {
                                            const day = Number(key);
                                            return (
                                                <label
                                                    key={day}
                                                    className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={workingDaysForm.data.working_days.includes(
                                                            String(day),
                                                        )}
                                                        onChange={(event) =>
                                                            toggleWorkingDay(
                                                                day,
                                                                event.target
                                                                    .checked,
                                                            )
                                                        }
                                                    />
                                                    {label}
                                                </label>
                                            );
                                        },
                                    )}
                                </fieldset>
                                <InputError
                                    id="cheque-working-days-error"
                                    role="alert"
                                    message={
                                        workingDaysForm.errors.working_days ??
                                        workingDaysValidation.errors
                                            .working_days
                                    }
                                />
                                <button
                                    type="submit"
                                    disabled={workingDaysForm.processing}
                                    className="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                                >
                                    {workingDaysForm.processing
                                        ? 'در حال ذخیره…'
                                        : 'ذخیره روزهای کاری'}
                                </button>
                            </form>

                            <form
                                id="cheque-calendar-override-form"
                                noValidate
                                onSubmit={saveOverride}
                                className="grid gap-3 rounded-lg bg-muted/30 p-3 md:grid-cols-[10rem_minmax(12rem,1fr)_12rem_auto]"
                            >
                                <label className="space-y-1">
                                    <span className="block text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'cheques.field.calendarDate',
                                        )}
                                    </span>
                                    <PersianDateInput
                                        id="cheque-calendar-override-date"
                                        type="date"
                                        required
                                        value={overrideForm.data.calendar_date}
                                        onChange={(event) => {
                                            overrideForm.setData(
                                                'calendar_date',
                                                event.target.value,
                                            );
                                            overrideForm.clearErrors(
                                                'calendar_date',
                                            );
                                            overrideValidation.clearFieldError(
                                                'calendar_date',
                                            );
                                        }}
                                        onBlur={() =>
                                            overrideValidation.validateField(
                                                'calendar_date',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            overrideForm.errors.calendar_date ??
                                            overrideValidation.errors
                                                .calendar_date,
                                        )}
                                        aria-describedby={
                                            overrideForm.errors.calendar_date ||
                                            overrideValidation.errors
                                                .calendar_date
                                                ? 'cheque-calendar-override-date-error'
                                                : undefined
                                        }
                                        className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                    />
                                    <InputError
                                        id="cheque-calendar-override-date-error"
                                        role="alert"
                                        message={
                                            overrideForm.errors.calendar_date ??
                                            overrideValidation.errors
                                                .calendar_date
                                        }
                                    />
                                </label>
                                <label className="space-y-1">
                                    <span className="block text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'cheques.field.calendarLabel',
                                        )}
                                    </span>
                                    <input
                                        id="cheque-calendar-override-label"
                                        required
                                        maxLength={120}
                                        value={overrideForm.data.label}
                                        onChange={(event) => {
                                            overrideForm.setData(
                                                'label',
                                                event.target.value,
                                            );
                                            overrideForm.clearErrors('label');
                                            overrideValidation.clearFieldError(
                                                'label',
                                            );
                                        }}
                                        onBlur={() =>
                                            overrideValidation.validateField(
                                                'label',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            overrideForm.errors.label ??
                                            overrideValidation.errors.label,
                                        )}
                                        aria-describedby={
                                            overrideForm.errors.label ||
                                            overrideValidation.errors.label
                                                ? 'cheque-calendar-override-label-error'
                                                : undefined
                                        }
                                        placeholder="مثلاً تعطیلی اعلام‌شده سازمان"
                                        className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                    />
                                    <InputError
                                        id="cheque-calendar-override-label-error"
                                        role="alert"
                                        message={
                                            overrideForm.errors.label ??
                                            overrideValidation.errors.label
                                        }
                                    />
                                </label>
                                <label className="space-y-1">
                                    <span className="block text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'cheques.field.calendarStatus',
                                        )}
                                    </span>
                                    <select
                                        id="cheque-calendar-override-status"
                                        required
                                        value={
                                            overrideForm.data.is_working_day
                                                ? 'true'
                                                : 'false'
                                        }
                                        onChange={(event) => {
                                            overrideForm.setData(
                                                'is_working_day',
                                                event.target.value === 'true',
                                            );
                                            overrideForm.clearErrors(
                                                'is_working_day',
                                            );
                                            overrideValidation.clearFieldError(
                                                'is_working_day',
                                            );
                                        }}
                                        onBlur={() =>
                                            overrideValidation.validateField(
                                                'is_working_day',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            overrideForm.errors
                                                .is_working_day ??
                                            overrideValidation.errors
                                                .is_working_day,
                                        )}
                                        aria-describedby={
                                            overrideForm.errors
                                                .is_working_day ||
                                            overrideValidation.errors
                                                .is_working_day
                                                ? 'cheque-calendar-override-status-error'
                                                : undefined
                                        }
                                        className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                    >
                                        <option value="false">
                                            تعطیل / غیرکاری
                                        </option>
                                        <option value="true">
                                            روز کاری استثنایی
                                        </option>
                                    </select>
                                    <InputError
                                        id="cheque-calendar-override-status-error"
                                        role="alert"
                                        message={
                                            overrideForm.errors
                                                .is_working_day ??
                                            overrideValidation.errors
                                                .is_working_day
                                        }
                                    />
                                </label>
                                {(Object.keys(overrideForm.errors).length > 0 ||
                                    Object.keys(overrideValidation.errors)
                                        .length > 0) && (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive md:col-span-4"
                                    >
                                        {translate(
                                            locale,
                                            'forms.validation.summary',
                                        )}
                                    </p>
                                )}
                                <button
                                    type="submit"
                                    disabled={overrideForm.processing}
                                    className="self-end rounded-lg border px-3 py-2 text-sm disabled:opacity-50"
                                >
                                    {overrideForm.processing
                                        ? 'در حال ثبت…'
                                        : 'ثبت استثنا'}
                                </button>
                            </form>
                        </>
                    ) : (
                        <p className="text-xs text-muted-foreground">
                            برای تغییر تقویم مشترک، مجوز مدیریت مالی و چک در سطح
                            کل فضای کاری لازم است.
                        </p>
                    )}

                    {props.workingCalendar.overrides.length > 0 ? (
                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                استثناهای فعال تقویم
                            </h3>
                            <div className="divide-y rounded-lg border">
                                {props.workingCalendar.overrides.map(
                                    (override) => (
                                        <div
                                            key={override.id}
                                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {formatPersianDate(
                                                        override.calendarDate,
                                                    )}{' '}
                                                    · {override.label}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {override.isWorkingDay
                                                        ? 'روز کاری استثنایی'
                                                        : 'تعطیل / غیرکاری'}
                                                </p>
                                            </div>
                                            {props.workingCalendar.canManage ? (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        disableOverride(
                                                            override.id,
                                                        )
                                                    }
                                                    className="rounded-md border px-3 py-1.5 text-xs hover:bg-muted"
                                                >
                                                    غیرفعال‌کردن استثنا
                                                </button>
                                            ) : null}
                                        </div>
                                    ),
                                )}
                            </div>
                        </div>
                    ) : (
                        <p className="text-xs text-muted-foreground">
                            استثنای فعالی برای تقویم ثبت نشده است.
                        </p>
                    )}

                    <details className="rounded-lg border p-3">
                        <summary className="cursor-pointer text-sm font-semibold">
                            تاریخچه تغییرات تقویم ·{' '}
                            {props.workingCalendar.events.length} رویداد اخیر
                        </summary>
                        {props.workingCalendar.events.length === 0 ? (
                            <p className="mt-3 text-xs text-muted-foreground">
                                هنوز تغییری در تقویم ثبت نشده است.
                            </p>
                        ) : (
                            <ol className="mt-3 space-y-3">
                                {props.workingCalendar.events.map((event) => (
                                    <li
                                        key={event.id}
                                        className="space-y-2 border-r-2 pr-3"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="text-sm font-medium">
                                                {{
                                                    created: 'ایجاد تقویم کاری',
                                                    working_days_updated:
                                                        'تغییر روزهای کاری هفته',
                                                    override_created:
                                                        'ثبت استثنای تقویم',
                                                    override_updated:
                                                        'ویرایش استثنای تقویم',
                                                    override_reactivated:
                                                        'فعال‌سازی مجدد استثنا',
                                                    override_disabled:
                                                        'غیرفعال‌سازی استثنای تقویم',
                                                }[event.eventKey] ??
                                                    event.eventKey}
                                            </p>
                                            <span className="text-xs text-muted-foreground">
                                                {formatWorkspaceDateTime(
                                                    event.occurredAt,
                                                    props.workspace.timezone,
                                                )}
                                            </span>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            ثبت‌کننده:{' '}
                                            {event.actorName ?? 'کاربر حذف‌شده'}
                                            {event.overrideId
                                                ? ' · استثنا #' +
                                                  event.overrideId
                                                : ''}
                                        </p>
                                        {event.before || event.after ? (
                                            <div className="grid gap-2 text-xs sm:grid-cols-2">
                                                <div className="rounded-md bg-muted/30 p-2">
                                                    <p className="font-medium">
                                                        قبل
                                                    </p>
                                                    <p className="mt-1 whitespace-pre-wrap">
                                                        {event.before
                                                            ?.working_days
                                                            ? 'روزهای کاری: ' +
                                                              event.before.working_days
                                                                  .map(
                                                                      (day) =>
                                                                          weekdayLabels[
                                                                              day
                                                                          ],
                                                                  )
                                                                  .join('، ')
                                                            : event.before
                                                                    ?.calendar_date
                                                              ? event.before
                                                                    .calendar_date +
                                                                ' · ' +
                                                                (event.before
                                                                    .is_working_day
                                                                    ? 'کاری'
                                                                    : 'غیرکاری') +
                                                                ' · ' +
                                                                (event.before
                                                                    .label ??
                                                                    '')
                                                              : '—'}
                                                    </p>
                                                </div>
                                                <div className="rounded-md bg-muted/30 p-2">
                                                    <p className="font-medium">
                                                        بعد
                                                    </p>
                                                    <p className="mt-1 whitespace-pre-wrap">
                                                        {event.after
                                                            ?.working_days
                                                            ? 'روزهای کاری: ' +
                                                              event.after.working_days
                                                                  .map(
                                                                      (day) =>
                                                                          weekdayLabels[
                                                                              day
                                                                          ],
                                                                  )
                                                                  .join('، ')
                                                            : event.after
                                                                    ?.calendar_date
                                                              ? event.after
                                                                    .calendar_date +
                                                                ' · ' +
                                                                (event.after
                                                                    .is_working_day
                                                                    ? 'کاری'
                                                                    : 'غیرکاری') +
                                                                ' · ' +
                                                                (event.after
                                                                    .label ??
                                                                    '') +
                                                                (event.after
                                                                    .is_active ===
                                                                false
                                                                    ? ' · غیرفعال'
                                                                    : '')
                                                              : '—'}
                                                    </p>
                                                </div>
                                            </div>
                                        ) : null}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </details>
                </BusinessTaskSection>

                <section className="space-y-3 rounded-xl border p-4">
                    <div className="space-y-1">
                        <h2 className="text-lg font-semibold">
                            راس‌گیری وزنی سررسید چک‌های باز
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            مبنا: روز تقویمی از {props.asOf} · گردکردن فاصله
                            روزها: نیم به بالا · چک‌های تسویه‌شده، برگشتی و باطل‌شده
                            در راس‌گیری منظور نمی‌شوند. هر جهت و ارز مستقل محاسبه
                            می‌شود و تبدیل ارزی انجام نمی‌گیرد.
                        </p>
                    </div>
                    {props.weightedMaturities.length === 0 ? (
                        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                            چک بازِ واجد شرایطی برای راس‌گیری وجود ندارد.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="جدول راس‌گیری سررسید چک‌های باز"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="w-full min-w-[42rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-3">جهت</th>
                                        <th className="p-3">ارز</th>
                                        <th className="p-3">تعداد</th>
                                        <th className="p-3">مبلغ مبنا</th>
                                        <th className="p-3">تاریخ راس</th>
                                        <th className="p-3">فاصله از مبنا</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.weightedMaturities.map((item) => (
                                        <tr
                                            key={
                                                item.direction +
                                                ':' +
                                                item.currency
                                            }
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3">
                                                {item.direction === 'incoming'
                                                    ? 'دریافتی'
                                                    : 'صادره'}
                                            </td>
                                            <td className="p-3">
                                                {item.currency}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.count}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.amount}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {formatPersianDate(
                                                    item.weightedDate,
                                                )}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.weightedDayOffset > 0
                                                    ? '+'
                                                    : ''}
                                                {item.weightedDayOffset} روز
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-3 rounded-xl border p-4">
                    <div className="space-y-1">
                        <h2 className="text-lg font-semibold">
                            پیش‌بینی سررسید تعدیل‌شده با روز کاری
                        </h2>
                        <p className="text-sm leading-6 text-muted-foreground">
                            تاریخ‌های این فهرست با تقویم کاری ثبت‌شده و قاعده
                            انتقال به روز کاری بعد محاسبه می‌شوند. مبالغ بر اساس
                            جهت و ارز جدا هستند و هیچ تبدیل ارزی انجام نمی‌شود.
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {props.adjustedMaturities.includedCheques} از{' '}
                            {props.adjustedMaturities.totalOpenCheques} چک باز
                            در این پیش‌بینی لحاظ شده‌اند.
                        </p>
                    </div>
                    {props.adjustedMaturities.truncated ? (
                        <p className="rounded-lg bg-muted/40 p-3 text-xs text-muted-foreground">
                            تعداد چک‌های باز بیش از سقف نمایش ۵۰۰۰ مورد است؛ برای
                            گزارش کامل‌تر، بازه یا فیلترهای دفتر چک را محدود
                            کنید.
                        </p>
                    ) : null}
                    {props.adjustedMaturities.rows.length === 0 ? (
                        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                            چک باز واجد شرایطی برای پیش‌بینی سررسید وجود ندارد.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="جدول پیش‌بینی سررسید کاری چک‌ها"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="w-full min-w-[46rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-3">
                                            تاریخ سررسید کاری
                                        </th>
                                        <th className="p-3">فاصله کاری</th>
                                        <th className="p-3">جهت</th>
                                        <th className="p-3">ارز</th>
                                        <th className="p-3">تعداد</th>
                                        <th className="p-3">مبلغ</th>
                                        <th className="p-3">تعدیل تقویم</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.adjustedMaturities.rows.map(
                                        (row) => (
                                            <tr
                                                key={
                                                    formatPersianDate(
                                                        row.adjustedDueDate,
                                                    ) +
                                                    ':' +
                                                    row.direction +
                                                    ':' +
                                                    row.currency
                                                }
                                                className="border-b last:border-0"
                                            >
                                                <td className="p-3 tabular-nums">
                                                    {formatPersianDate(
                                                        row.adjustedDueDate,
                                                    )}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.businessDayOffset > 0
                                                        ? '+'
                                                        : ''}
                                                    {row.businessDayOffset}
                                                </td>
                                                <td className="p-3">
                                                    {row.direction ===
                                                    'incoming'
                                                        ? 'دریافتی'
                                                        : 'صادره'}
                                                </td>
                                                <td className="p-3">
                                                    {row.currency}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.count}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.amount} {row.currency}
                                                </td>
                                                <td className="p-3 text-xs">
                                                    {row.shiftedCount > 0
                                                        ? row.shiftedCount +
                                                          ' چک · حداکثر ' +
                                                          row.maxCalendarShiftDays +
                                                          ' روز تقویمی'
                                                        : 'بدون جابه‌جایی'}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
                {Object.entries(groups).length === 0 ? (
                    <div className="rounded-xl border p-8 text-center text-muted-foreground">
                        چک باز و مشمول گزارش سررسید وجود ندارد.
                    </div>
                ) : (
                    Object.entries(groups).map(([key, rows]) => (
                        <section
                            key={key}
                            className="space-y-3 rounded-xl border p-4"
                        >
                            <h2 className="font-semibold">
                                {rows[0].direction === 'incoming'
                                    ? 'چک‌های دریافتی'
                                    : 'چک‌های صادره'}{' '}
                                · {rows[0].currency} ·{' '}
                                {statusLabels[rows[0].status]}
                            </h2>
                            <div
                                role="region"
                                aria-label="جدول بازه‌های سررسید چک‌ها"
                                tabIndex={0}
                                className="overflow-x-auto"
                            >
                                <table className="w-full min-w-[32rem] text-sm">
                                    <thead>
                                        <tr className="border-b text-right">
                                            <th className="p-3">بازه سررسید</th>
                                            <th className="p-3">تعداد</th>
                                            <th className="p-3">مبلغ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((row) => (
                                            <tr
                                                key={row.bucket}
                                                className="border-b last:border-0"
                                            >
                                                <td className="p-3">
                                                    {labels[row.bucket]}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.count}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.amount} {row.currency}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    ))
                )}
            </div>
        </>
    );
}
