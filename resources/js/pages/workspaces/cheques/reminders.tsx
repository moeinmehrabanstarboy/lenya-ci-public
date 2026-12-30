import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { Label } from '@/components/ui/label';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';

type Cheque = {
    id: number;
    number: string;
    direction: 'incoming' | 'outgoing';
    partyName: string;
    amount: string;
    currency: string;
    dueDate: string;
    branchId: number | null;
    status: string;
};

type Reminder = {
    id: number;
    branchId: number | null;
    chequeId: number;
    chequeNumber: string;
    direction: 'incoming' | 'outgoing';
    partyName: string;
    amount: string;
    currency: string;
    dueDate: string;
    chequeStatus: string;
    remindOn: string;
    note: string | null;
    status: 'pending' | 'completed' | 'cancelled';
    notifiedAt: string | null;
    completedAt: string | null;
};

type InboxItem = {
    id: number;
    reminderId: number;
    title: string;
    body: string;
    readAt: string | null;
    createdAt: string;
    remindOn: string;
};

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    today: string;
    reminders: Reminder[];
    inbox: InboxItem[];
    openCheques: Cheque[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};

export default function WorkspaceChequeRemindersPage(props: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const [busyReminderAction, setBusyReminderAction] = useState<{
        id: number;
        action: 'complete' | 'cancel';
    } | null>(null);
    const [busyInboxId, setBusyInboxId] = useState<number | null>(null);
    const [notice, setNotice] = useState('');
    const form = useForm({
        cheque_id: '',
        remind_on: props.today,
        note: '',
    });
    const validation = useSmartFormValidation(
        form.data,
        {
            cheque_id: {
                label: translate(locale, 'chequeReminders.field.cheque'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            remind_on: {
                label: translate(locale, 'chequeReminders.field.remindOn'),
                type: 'date',
                required: true,
            },
            note: {
                label: translate(locale, 'chequeReminders.field.note'),
                maxLength: 255,
            },
        },
        locale,
    );

    function createReminder(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#cheque-reminder-create-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.post('/workspaces/' + props.workspace.id + '/cheque-reminders', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.cheque.reminder.create',
                );
                setNotice(translate(locale, 'chequeReminders.create.success'));
                form.reset('note');
                validation.clearErrors();
            },
            onError: () => {
                setNotice(translate(locale, 'chequeReminders.create.failed'));
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#cheque-reminder-create-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    }

    function changeReminder(id: number, action: 'complete' | 'cancel') {
        if (busyReminderAction !== null) return;

        const reminder = props.reminders.find((item) => item.id === id);
        if (!reminder || reminder.status !== 'pending') return;

        const confirmation = translate(
            locale,
            action === 'complete'
                ? 'chequeReminders.confirm.complete'
                : 'chequeReminders.confirm.cancel',
            { cheque: reminder.chequeNumber },
        );
        if (!window.confirm(confirmation)) return;

        setBusyReminderAction({ id, action });
        setNotice('');
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheque-reminders/' +
                id +
                '/' +
                action,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        action === 'complete'
                            ? 'workspace.cheque.reminder.complete'
                            : 'workspace.cheque.reminder.cancel',
                    );
                    setNotice(
                        translate(
                            locale,
                            action === 'complete'
                                ? 'chequeReminders.action.completed'
                                : 'chequeReminders.action.cancelled',
                            { cheque: reminder.chequeNumber },
                        ),
                    );
                },
                onError: () =>
                    setNotice(
                        translate(locale, 'chequeReminders.action.failed'),
                    ),
                onFinish: () => setBusyReminderAction(null),
            },
        );
    }

    function markRead(id: number) {
        if (busyInboxId !== null) return;

        setBusyInboxId(id);
        setNotice('');
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheque-reminder-inbox/' +
                id +
                '/read',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.reminder.read',
                    );
                    setNotice(
                        translate(locale, 'chequeReminders.inbox.readSuccess'),
                    );
                },
                onError: () =>
                    setNotice(
                        translate(locale, 'chequeReminders.inbox.readFailed'),
                    ),
                onFinish: () => setBusyInboxId(null),
            },
        );
    }

    return (
        <>
            <Head title={'یادآوری چک‌ها ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--cheques mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>یادآوری سررسید چک‌ها</>}
                    description={
                        <>
                            {props.workspace.name} · اعلان‌های داخلی برای کاربران
                            مجاز همان شعبه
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
                ></PageContextHeader>

                {notice || props.flash?.success ? (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {notice || props.flash?.success}
                    </p>
                ) : null}

                <section className="rounded-xl border p-4 text-sm leading-7">
                    <h2 className="font-semibold">نحوه کار</h2>
                    <p className="text-muted-foreground">
                        یادآوری‌ها در تاریخ انتخاب‌شده به صندوق داخلی کاربران
                        دارای مجوز مشاهده چک همان شعبه اضافه می‌شوند. فرمان
                        زمان‌بندی‌شده هر ۳۰ دقیقه موارد سررسیدشده را بررسی می‌کند.
                        پیامک یا ایمیل از این صفحه ارسال نمی‌شود.
                    </p>
                </section>

                {props.canManage ? (
                    <BusinessTaskSection
                        className="cheque-reminder-create-card"
                        title="ثبت یادآوری جدید"
                        description="یادآوری سررسید چک را در صندوق داخلی کاربران دارای مجوز برنامه‌ریزی کنید."
                    >
                        <form
                            id="cheque-reminder-create-form"
                            noValidate
                            onSubmit={createReminder}
                            className="grid gap-4 shadow-sm md:grid-cols-3 dark:border-slate-800 dark:bg-slate-900/70"
                        >
                            <div className="space-y-2 md:col-span-3">
                                <Label htmlFor="reminder-cheque">
                                    {translate(
                                        locale,
                                        'chequeReminders.field.cheque',
                                    )}
                                </Label>
                                <select
                                    id="reminder-cheque"
                                    required
                                    value={form.data.cheque_id}
                                    onChange={(event) => {
                                        form.setData(
                                            'cheque_id',
                                            event.target.value,
                                        );
                                        form.clearErrors('cheque_id');
                                        validation.clearFieldError('cheque_id');
                                    }}
                                    onBlur={() =>
                                        validation.validateField('cheque_id')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.cheque_id ??
                                        validation.errors.cheque_id,
                                    )}
                                    aria-describedby={
                                        form.errors.cheque_id ||
                                        validation.errors.cheque_id
                                            ? 'reminder-cheque-error'
                                            : undefined
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">انتخاب چک باز</option>
                                    {props.openCheques.map((cheque) => (
                                        <option
                                            key={cheque.id}
                                            value={cheque.id}
                                        >
                                            {cheque.number} ·{' '}
                                            {cheque.direction === 'incoming'
                                                ? 'دریافتی'
                                                : 'صادره'}
                                            {' · '}
                                            {cheque.partyName} · {cheque.amount}{' '}
                                            {cheque.currency}
                                            {' · '}
                                            {formatPersianDate(cheque.dueDate)}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="reminder-cheque-error"
                                    role="alert"
                                    message={
                                        form.errors.cheque_id ??
                                        validation.errors.cheque_id
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="reminder-date">
                                    {translate(
                                        locale,
                                        'chequeReminders.field.remindOn',
                                    )}
                                </Label>
                                <PersianDateInput
                                    id="reminder-date"
                                    type="date"
                                    required
                                    min={props.today}
                                    value={form.data.remind_on}
                                    onChange={(event) => {
                                        form.setData(
                                            'remind_on',
                                            event.target.value,
                                        );
                                        form.clearErrors('remind_on');
                                        validation.clearFieldError('remind_on');
                                    }}
                                    onBlur={() =>
                                        validation.validateField('remind_on')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.remind_on ??
                                        validation.errors.remind_on,
                                    )}
                                    aria-describedby={
                                        form.errors.remind_on ||
                                        validation.errors.remind_on
                                            ? 'reminder-date-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="reminder-date-error"
                                    role="alert"
                                    message={
                                        form.errors.remind_on ??
                                        validation.errors.remind_on
                                    }
                                />
                            </div>
                            <div className="space-y-2 md:col-span-2">
                                <Label htmlFor="reminder-note">
                                    {translate(
                                        locale,
                                        'chequeReminders.field.note',
                                    )}{' '}
                                    (اختیاری)
                                </Label>
                                <Input
                                    id="reminder-note"
                                    maxLength={255}
                                    value={form.data.note}
                                    onChange={(event) => {
                                        form.setData(
                                            'note',
                                            event.target.value,
                                        );
                                        form.clearErrors('note');
                                        validation.clearFieldError('note');
                                    }}
                                    onBlur={() =>
                                        validation.validateField('note')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.note ??
                                        validation.errors.note,
                                    )}
                                    aria-describedby={
                                        form.errors.note ||
                                        validation.errors.note
                                            ? 'reminder-note-error'
                                            : undefined
                                    }
                                    placeholder="مثلاً پیگیری با بانک یا طرف حساب"
                                />
                                <InputError
                                    id="reminder-note-error"
                                    role="alert"
                                    message={
                                        form.errors.note ??
                                        validation.errors.note
                                    }
                                />
                            </div>
                            <div className="md:col-span-3">
                                {(Object.keys(form.errors).length > 0 ||
                                    Object.keys(validation.errors).length >
                                        0) && (
                                    <p
                                        role="alert"
                                        className="mb-3 text-sm text-destructive"
                                    >
                                        {translate(
                                            locale,
                                            'forms.validation.summary',
                                        )}
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        props.openCheques.length === 0
                                    }
                                >
                                    {form.processing
                                        ? translate(
                                              locale,
                                              'chequeReminders.create.saving',
                                          )
                                        : translate(
                                              locale,
                                              'chequeReminders.create.submit',
                                          )}
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        صندوق یادآوری‌های من
                    </h2>
                    {props.inbox.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            اعلان جدیدی برای شما ثبت نشده است.
                        </p>
                    ) : (
                        <div className="space-y-2">
                            {props.inbox.map((item) => (
                                <article
                                    key={item.id}
                                    className="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div>
                                        <p className="font-semibold">
                                            {item.title}
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {item.body}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            تاریخ یادآوری:{' '}
                                            {formatPersianDate(item.remindOn)} ·
                                            ثبت:{' '}
                                            {formatPersianDateTime(
                                                item.createdAt,
                                            )}
                                        </p>
                                    </div>
                                    {item.readAt ? (
                                        <span className="text-xs text-muted-foreground">
                                            خوانده‌شده
                                        </span>
                                    ) : (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={busyInboxId !== null}
                                            aria-busy={busyInboxId === item.id}
                                            onClick={() => markRead(item.id)}
                                        >
                                            {translate(
                                                locale,
                                                'chequeReminders.inbox.markRead',
                                            )}
                                        </Button>
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">برنامه یادآوری‌ها</h2>
                    {props.reminders.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            یادآوری‌ای ثبت نشده است.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="جدول یادآورهای چک؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto rounded-xl border"
                        >
                            <table className="w-full min-w-[56rem] text-sm">
                                <thead className="bg-muted/50 text-right">
                                    <tr>
                                        <th className="p-3">شماره چک</th>
                                        <th className="p-3">طرف حساب</th>
                                        <th className="p-3">مبلغ</th>
                                        <th className="p-3">سررسید چک</th>
                                        <th className="p-3">تاریخ یادآوری</th>
                                        <th className="p-3">وضعیت</th>
                                        <th className="p-3">عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.reminders.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="border-t align-top"
                                        >
                                            <td className="p-3">
                                                {item.chequeNumber}
                                            </td>
                                            <td className="p-3">
                                                {item.partyName}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.amount} {item.currency}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {formatPersianDate(
                                                    item.dueDate,
                                                )}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {formatPersianDate(
                                                    item.remindOn,
                                                )}
                                            </td>
                                            <td className="p-3">
                                                {translate(
                                                    locale,
                                                    'chequeReminders.status.' +
                                                        item.status,
                                                )}
                                            </td>
                                            <td className="p-3">
                                                {props.canManage &&
                                                item.status === 'pending' ? (
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            size="sm"
                                                            disabled={
                                                                busyReminderAction !==
                                                                null
                                                            }
                                                            aria-busy={
                                                                busyReminderAction?.id ===
                                                                    item.id &&
                                                                busyReminderAction.action ===
                                                                    'complete'
                                                            }
                                                            onClick={() =>
                                                                changeReminder(
                                                                    item.id,
                                                                    'complete',
                                                                )
                                                            }
                                                        >
                                                            {busyReminderAction?.id ===
                                                                item.id &&
                                                            busyReminderAction.action ===
                                                                'complete'
                                                                ? translate(
                                                                      locale,
                                                                      'chequeReminders.action.saving',
                                                                  )
                                                                : translate(
                                                                      locale,
                                                                      'chequeReminders.action.complete',
                                                                  )}
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                busyReminderAction !==
                                                                null
                                                            }
                                                            aria-busy={
                                                                busyReminderAction?.id ===
                                                                    item.id &&
                                                                busyReminderAction.action ===
                                                                    'cancel'
                                                            }
                                                            onClick={() =>
                                                                changeReminder(
                                                                    item.id,
                                                                    'cancel',
                                                                )
                                                            }
                                                        >
                                                            {busyReminderAction?.id ===
                                                                item.id &&
                                                            busyReminderAction.action ===
                                                                'cancel'
                                                                ? translate(
                                                                      locale,
                                                                      'chequeReminders.action.saving',
                                                                  )
                                                                : translate(
                                                                      locale,
                                                                      'chequeReminders.action.cancel',
                                                                  )}
                                                        </Button>
                                                    </div>
                                                ) : item.notifiedAt ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        اعلان:{' '}
                                                        {formatPersianDateTime(
                                                            item.notifiedAt,
                                                        )}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
