import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';

type Party = { id: number; name: string; phone: string | null };
type Consent = {
    party_id: number;
    category: string;
    status: string;
    created_at: string;
};
type Template = {
    id: number;
    code: string;
    name: string;
    category: string;
    event_key: string | null;
    body: string;
    is_active: boolean;
};
type Message = {
    id: number;
    provider_message_id: string | null;
    category: string;
    event_key: string | null;
    status: string;
    attempts: number;
    provider_status_code: number | null;
    last_error: string | null;
    sent_at: string | null;
    delivered_at: string | null;
    created_at: string;
    party_name: string | null;
};
type DeliveryCategoryAnalytics = {
    category: string;
    total: number;
    delivered: number;
    failed: number;
    unknown: number;
    pending: number;
};
type Props = {
    workspace: { id: number; name: string };
    settings: {
        sender_id: string | null;
        enabled: boolean;
        transactional_enabled: boolean;
        marketing_enabled: boolean;
        daily_message_limit: number;
    } | null;
    templates: Template[];
    messages: Message[];
    consentParties: Party[];
    consents: Consent[];
    summary: { queued: number; sent: number; failed: number; unknown: number };
    analytics: { deliveryByCategory: DeliveryCategoryAnalytics[] };
    environmentProviderConfigured: boolean;
    flash?: { success?: string };
};

const statusLabel: Record<string, string> = {
    queued: 'در صف',
    sending: 'در حال ارسال',
    retrying: 'در تلاش مجدد',
    sent: 'ارسال‌شده',
    delivered: 'تحویل‌شده',
    failed: 'ناموفق',
    unknown: 'نتیجه نامشخص؛ بررسی وضعیت در Provider لازم است',
};

function SmsTemplateCard({
    template,
    workspaceId,
}: {
    template: Template;
    workspaceId: number;
}) {
    const form = useForm({
        name: template.name,
        category: template.category,
        event_key: template.event_key ?? '',
        body: template.body,
        is_active: template.is_active,
    });
    const prefix = 'sms-template-' + template.id;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(
            '/workspaces/' + workspaceId + '/sms/templates/' + template.id,
            {
                preserveScroll: true,
            },
        );
    }

    return (
        <TaskDisclosure
            title={template.name}
            description={'کد قالب: ' + template.code}
            meta={template.is_active ? 'قالب فعال' : 'قالب غیرفعال'}
            className="sms-template-edit-card"
        >
            <form onSubmit={submit} className="grid gap-3 md:grid-cols-2">
                <div className="space-y-1">
                    <Label htmlFor={prefix + '-name'}>نام قالب</Label>
                    <Input
                        id={prefix + '-name'}
                        value={form.data.name}
                        maxLength={120}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </div>
                <div className="space-y-1">
                    <Label htmlFor={prefix + '-category'}>دسته پیام</Label>
                    <select
                        id={prefix + '-category'}
                        value={form.data.category}
                        onChange={(event) =>
                            form.setData('category', event.target.value)
                        }
                        className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="transactional">تراکنشی</option>
                        <option value="marketing">بازاریابی</option>
                    </select>
                </div>
                <div className="space-y-1 md:col-span-2">
                    <Label htmlFor={prefix + '-event'}>
                        کلید رویداد (اختیاری)
                    </Label>
                    <Input
                        id={prefix + '-event'}
                        value={form.data.event_key}
                        maxLength={80}
                        onChange={(event) =>
                            form.setData('event_key', event.target.value)
                        }
                        placeholder="مثلاً loyalty.member.enrolled"
                    />
                </div>
                <div className="space-y-1 md:col-span-2">
                    <Label htmlFor={prefix + '-body'}>متن قالب</Label>
                    <textarea
                        id={prefix + '-body'}
                        value={form.data.body}
                        maxLength={4000}
                        rows={3}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        className="w-full rounded-md border border-input bg-background p-3 text-sm"
                    />
                </div>
                <label className="flex items-center gap-2 text-sm md:col-span-2">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />
                    قالب برای رویدادهای جدید فعال باشد
                </label>
                {Object.values(form.errors).length ? (
                    <div
                        className="text-sm text-destructive md:col-span-2"
                        role="alert"
                    >
                        {Object.values(form.errors).join(' · ')}
                    </div>
                ) : null}
                <div className="flex flex-wrap gap-2 md:col-span-2">
                    <Button type="submit" size="sm" disabled={form.processing}>
                        ذخیره تغییرات
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() =>
                            router.patch(
                                '/workspaces/' +
                                    workspaceId +
                                    '/sms/templates/' +
                                    template.id +
                                    '/status',
                                { is_active: !template.is_active },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {template.is_active ? 'غیرفعال‌سازی فوری' : 'فعال‌سازی'}
                    </Button>
                </div>
            </form>
        </TaskDisclosure>
    );
}

function UnknownOutcomeResolutionForm({
    workspaceId,
    messageId,
    providerMessageId,
}: {
    workspaceId: number;
    messageId: number;
    providerMessageId: string | null;
}) {
    const form = useForm({
        resolution: 'failed' as 'sent' | 'delivered' | 'failed',
        provider_message_id: providerMessageId ?? '',
        reason: '',
    });
    const needsProviderId = form.data.resolution !== 'failed';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(
            '/workspaces/' +
                workspaceId +
                '/sms/messages/' +
                messageId +
                '/outcome',
            {
                preserveScroll: true,
            },
        );
    }

    return (
        <form onSubmit={submit} className="min-w-64 space-y-2">
            <select
                aria-label="نتیجه بررسی پیامک"
                value={form.data.resolution}
                onChange={(event) =>
                    form.setData(
                        'resolution',
                        event.target.value as 'sent' | 'delivered' | 'failed',
                    )
                }
                className="h-9 w-full rounded-md border border-input bg-background px-2 text-xs"
            >
                <option value="failed">Provider پیام را نپذیرفته است</option>
                <option value="sent">Provider ارسال را پذیرفته است</option>
                <option value="delivered">
                    تحویل در Provider تأیید شده است
                </option>
            </select>
            {needsProviderId ? (
                <div className="space-y-1">
                    <Input
                        aria-label="شناسه پیام در Provider"
                        placeholder="شناسه پیام در Provider"
                        value={form.data.provider_message_id}
                        maxLength={120}
                        onChange={(event) =>
                            form.setData(
                                'provider_message_id',
                                event.target.value,
                            )
                        }
                    />
                    {form.errors.provider_message_id ? (
                        <p className="text-xs text-destructive">
                            {form.errors.provider_message_id}
                        </p>
                    ) : null}
                </div>
            ) : null}
            <div className="space-y-1">
                <Input
                    aria-label="شرح بررسی نتیجه پیامک"
                    placeholder="شرح بررسی (حداقل ۱۰ نویسه)"
                    value={form.data.reason}
                    maxLength={500}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                />
                {form.errors.reason ? (
                    <p className="text-xs text-destructive">
                        {form.errors.reason}
                    </p>
                ) : null}
                {form.errors.resolution ? (
                    <p className="text-xs text-destructive">
                        {form.errors.resolution}
                    </p>
                ) : null}
                {(form.errors as unknown as Record<string, string | undefined>)
                    .message ? (
                    <p className="text-xs text-destructive">
                        {
                            (
                                form.errors as unknown as Record<
                                    string,
                                    string | undefined
                                >
                            ).message
                        }
                    </p>
                ) : null}
            </div>
            <Button type="submit" size="sm" disabled={form.processing}>
                {form.processing ? 'در حال ثبت…' : 'ثبت نتیجه بررسی‌شده'}
            </Button>
            <p className="text-xs text-muted-foreground">
                این کار فقط وضعیت و Audit را ثبت می‌کند و پیامک جدیدی ارسال
                نمی‌کند.
            </p>
        </form>
    );
}

export default function SmsIndex({
    workspace,
    settings,
    templates,
    messages,
    consentParties,
    consents,
    summary,
    analytics,
    environmentProviderConfigured,
    flash,
}: Props) {
    const settingsForm = useForm({
        sender_id: settings?.sender_id ?? '',
        enabled: settings?.enabled ?? false,
        transactional_enabled: settings?.transactional_enabled ?? true,
        marketing_enabled: settings?.marketing_enabled ?? false,
        daily_message_limit: String(settings?.daily_message_limit ?? 100),
    });
    const templateForm = useForm({
        code: '',
        name: '',
        category: 'transactional',
        event_key: '',
        body: '',
        is_active: true,
    });
    const sendForm = useForm({
        party_id: '',
        category: 'transactional',
        body: '',
        idempotency_key: '',
    });
    const bulkForm = useForm({
        party_ids: [] as number[],
        category: 'marketing',
        body: '',
        batch_key: '',
    });

    function submitSettings(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        settingsForm.transform((data) => ({
            ...data,
            daily_message_limit: Number(data.daily_message_limit),
        }));
        settingsForm.patch('/workspaces/' + workspace.id + '/sms/settings', {
            preserveScroll: true,
        });
    }
    function submitTemplate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        templateForm.post('/workspaces/' + workspace.id + '/sms/templates', {
            preserveScroll: true,
            onSuccess: () =>
                templateForm.reset('code', 'name', 'event_key', 'body'),
        });
    }
    function submitMessage(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        sendForm.transform((data) => ({
            ...data,
            party_id: Number(data.party_id),
            idempotency_key:
                data.idempotency_key ||
                (globalThis.crypto?.randomUUID?.() ?? 'sms-' + Date.now()),
        }));
        sendForm.post('/workspaces/' + workspace.id + '/sms/send', {
            preserveScroll: true,
            onSuccess: () => sendForm.reset('body', 'idempotency_key'),
        });
    }
    function submitBulk(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bulkForm.transform((data) => ({
            ...data,
            batch_key:
                data.batch_key ||
                (globalThis.crypto?.randomUUID?.() ?? 'sms-bulk-' + Date.now()),
        }));
        bulkForm.post('/workspaces/' + workspace.id + '/sms/send-bulk', {
            preserveScroll: true,
            onSuccess: () => bulkForm.reset('body', 'party_ids', 'batch_key'),
        });
    }
    function latestConsent(partyId: number, category: string): string {
        return (
            consents.find(
                (item) =>
                    item.party_id === partyId && item.category === category,
            )?.status ?? 'not_recorded'
        );
    }

    function updateConsent(partyId: number, category: string, status: string) {
        router.post(
            '/workspaces/' +
                workspace.id +
                '/sms/parties/' +
                partyId +
                '/consent',
            { category, status },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={'پنل پیامک ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--sms mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>پنل پیامک</>}
                                    description={<>{workspace.name}</>}
                                    actions={<>
                <Link
                                        href={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/integrations/health'
                                        }
                                        className="inline-flex items-center rounded-lg border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        سلامت یکپارچگی‌ها
                                    </Link>
                </>}
                                ></PageContextHeader>
                {flash?.success ? (
                    <p
                        role="status"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {flash.success}
                    </p>
                ) : null}
                {!environmentProviderConfigured ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm"
                    >
                        Provider در Environment پیکربندی نشده؛ ارسال واقعی تا
                        تکمیل Secretها غیرفعال است.
                    </p>
                ) : null}
                <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">در صف</p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.queued}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            ارسال‌شده / تحویل‌شده
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.sent}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">ناموفق</p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.failed}
                        </p>
                    </article>
                    <article className="rounded-xl border border-amber-500/40 p-4">
                        <p className="text-sm text-muted-foreground">
                            نتیجه نامشخص
                        </p>
                        <p className="mt-2 text-2xl font-semibold tabular-nums">
                            {summary.unknown}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            پیش از ارسال دوباره، وضعیت را در پنل Provider بررسی
                            کنید.
                        </p>
                    </article>
                </section>
                <section className="space-y-3 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">گزارش تحویل پیامک</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            تفکیک پیام‌های ثبت‌شده بر اساس نوع و آخرین وضعیت تحویل
                            Provider
                        </p>
                    </div>
                    {analytics.deliveryByCategory.length > 0 ? (
                        <div
                            role="region"
                            aria-label="جدول تحویل پیامک بر اساس دسته؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="w-full min-w-[560px] text-right text-sm">
                                <thead className="bg-muted/50">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">
                                            نوع پیام
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            کل
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            تحویل‌شده
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            ناموفق
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            نتیجه نامشخص
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            در انتظار
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {analytics.deliveryByCategory.map((row) => (
                                        <tr key={row.category}>
                                            <td className="px-3 py-2">
                                                {row.category === 'marketing'
                                                    ? 'بازاریابی'
                                                    : 'تراکنشی'}
                                            </td>
                                            <td className="px-3 py-2 tabular-nums">
                                                {Number(
                                                    row.total,
                                                ).toLocaleString('fa-IR')}
                                            </td>
                                            <td className="px-3 py-2 tabular-nums">
                                                {Number(
                                                    row.delivered,
                                                ).toLocaleString('fa-IR')}
                                            </td>
                                            <td className="px-3 py-2 tabular-nums">
                                                {Number(
                                                    row.failed,
                                                ).toLocaleString('fa-IR')}
                                            </td>
                                            <td className="px-3 py-2 tabular-nums">
                                                {Number(
                                                    row.unknown,
                                                ).toLocaleString('fa-IR')}
                                            </td>
                                            <td className="px-3 py-2 tabular-nums">
                                                {Number(
                                                    row.pending,
                                                ).toLocaleString('fa-IR')}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            هنوز پیامی برای گزارش ثبت نشده است.
                        </p>
                    )}
                </section>
                <div className="grid gap-5 xl:grid-cols-2">
                    <BusinessTaskSection
                        className="sms-settings-card"
                        title="تنظیمات Workspace"
                        description="تنظیمات ارسال پیامک، رضایت کاربران و سقف روزانه را مدیریت کنید."
                    >
                        <form
                            onSubmit={submitSettings}
                            className="mt-4 space-y-3"
                        >
                            <div>
                                <Label htmlFor="sms-sender">
                                    شماره / شناسه ارسال
                                </Label>
                                <Input
                                    id="sms-sender"
                                    value={settingsForm.data.sender_id}
                                    onChange={(e) =>
                                        settingsForm.setData(
                                            'sender_id',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={settingsForm.data.enabled}
                                        onChange={(e) =>
                                            settingsForm.setData(
                                                'enabled',
                                                e.target.checked,
                                            )
                                        }
                                    />{' '}
                                    فعال‌سازی پیامک
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={
                                            settingsForm.data
                                                .transactional_enabled
                                        }
                                        onChange={(e) =>
                                            settingsForm.setData(
                                                'transactional_enabled',
                                                e.target.checked,
                                            )
                                        }
                                    />{' '}
                                    پیامک‌های تراکنشی
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={
                                            settingsForm.data.marketing_enabled
                                        }
                                        onChange={(e) =>
                                            settingsForm.setData(
                                                'marketing_enabled',
                                                e.target.checked,
                                            )
                                        }
                                    />{' '}
                                    پیامک تبلیغاتی (فقط با رضایت)
                                </label>
                            </div>
                            <div>
                                <Label htmlFor="sms-limit">
                                    سقف روزانه پیامک
                                </Label>
                                <Input
                                    id="sms-limit"
                                    type="number"
                                    min="1"
                                    max="10000"
                                    value={
                                        settingsForm.data.daily_message_limit
                                    }
                                    onChange={(e) =>
                                        settingsForm.setData(
                                            'daily_message_limit',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <Button disabled={settingsForm.processing}>
                                ذخیره تنظیمات
                            </Button>
                        </form>
                        <p className="mt-3 text-xs text-muted-foreground">
                            کلید Provider در دیتابیس ذخیره نمی‌شود و فقط از
                            Environment خوانده می‌شود.
                        </p>
                    </BusinessTaskSection>
                    <BusinessTaskSection
                        className="sms-template-create-card"
                        title="ساخت قالب پیامک"
                        description="قالب پیامک را برای رویدادها و دسته‌های مجاز تعریف کنید."
                    >
                        <form
                            onSubmit={submitTemplate}
                            className="mt-4 space-y-3"
                        >
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="sms-code">کد قالب</Label>
                                    <Input
                                        id="sms-code"
                                        value={templateForm.data.code}
                                        onChange={(e) =>
                                            templateForm.setData(
                                                'code',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="sms-name">نام قالب</Label>
                                    <Input
                                        id="sms-name"
                                        value={templateForm.data.name}
                                        onChange={(e) =>
                                            templateForm.setData(
                                                'name',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <div>
                                <Label htmlFor="sms-category">دسته</Label>
                                <select
                                    id="sms-category"
                                    value={templateForm.data.category}
                                    onChange={(e) =>
                                        templateForm.setData(
                                            'category',
                                            e.target.value,
                                        )
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="transactional">
                                        تراکنشی
                                    </option>
                                    <option value="marketing">تبلیغاتی</option>
                                </select>
                            </div>
                            <div>
                                <Label htmlFor="sms-event">
                                    کلید رویداد (اختیاری)
                                </Label>
                                <Input
                                    id="sms-event"
                                    value={templateForm.data.event_key}
                                    onChange={(e) =>
                                        templateForm.setData(
                                            'event_key',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="sale.posted"
                                />
                            </div>
                            <div>
                                <Label htmlFor="sms-body">متن قالب</Label>
                                <textarea
                                    id="sms-body"
                                    rows={4}
                                    maxLength={4000}
                                    value={templateForm.data.body}
                                    onChange={(e) =>
                                        templateForm.setData(
                                            'body',
                                            e.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border bg-background p-3"
                                    required
                                />
                            </div>
                            <Button disabled={templateForm.processing}>
                                ثبت قالب
                            </Button>
                        </form>
                    </BusinessTaskSection>
                </div>
                <BusinessTaskSection
                    className="sms-manual-send-card"
                    title="ارسال دستی"
                    description="پیام را فقط برای مخاطبی با رضایت معتبر در صف قرار دهید."
                >
                    <form
                        onSubmit={submitMessage}
                        className="mt-4 grid gap-3 md:grid-cols-3"
                    >
                        <div>
                            <Label htmlFor="sms-party">مشتری</Label>
                            <select
                                id="sms-party"
                                value={sendForm.data.party_id}
                                onChange={(e) =>
                                    sendForm.setData('party_id', e.target.value)
                                }
                                className="h-11 w-full rounded-md border bg-background px-3"
                                required
                            >
                                <option value="">انتخاب مشتری</option>
                                {consentParties
                                    .filter((party) => party.phone)
                                    .map((party) => (
                                        <option key={party.id} value={party.id}>
                                            {party.name} · {party.phone}
                                        </option>
                                    ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="sms-send-category">دسته</Label>
                            <select
                                id="sms-send-category"
                                value={sendForm.data.category}
                                onChange={(e) =>
                                    sendForm.setData('category', e.target.value)
                                }
                                className="h-11 w-full rounded-md border bg-background px-3"
                            >
                                <option value="transactional">تراکنشی</option>
                                <option value="marketing">تبلیغاتی</option>
                            </select>
                        </div>
                        <div className="md:col-span-3">
                            <Label htmlFor="sms-send-body">متن پیامک</Label>
                            <textarea
                                id="sms-send-body"
                                rows={3}
                                value={sendForm.data.body}
                                onChange={(e) =>
                                    sendForm.setData('body', e.target.value)
                                }
                                className="w-full rounded-md border bg-background p-3"
                                maxLength={4000}
                                required
                            />
                        </div>
                        <Button disabled={sendForm.processing}>
                            قرار دادن در صف
                        </Button>
                    </form>
                </BusinessTaskSection>
                <BusinessTaskSection
                    className="sms-bulk-send-card"
                    title="ارسال گروهی"
                    description="رضایت هر مخاطب به‌صورت جداگانه بررسی می‌شود؛ ارسال خارج از صف مستقیم انجام نمی‌شود."
                >
                    <form onSubmit={submitBulk} className="mt-4 space-y-3">
                        <div>
                            <Label htmlFor="sms-bulk-parties">
                                مخاطبان (حداکثر ۱۰۰ نفر)
                            </Label>
                            <select
                                id="sms-bulk-parties"
                                multiple
                                value={bulkForm.data.party_ids.map(String)}
                                onChange={(e) =>
                                    bulkForm.setData(
                                        'party_ids',
                                        Array.from(
                                            e.target.selectedOptions,
                                        ).map((option) => Number(option.value)),
                                    )
                                }
                                className="min-h-36 w-full rounded-md border bg-background p-2"
                            >
                                {consentParties
                                    .filter((party) => party.phone)
                                    .map((party) => (
                                        <option key={party.id} value={party.id}>
                                            {party.name} · {party.phone}
                                        </option>
                                    ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="sms-bulk-category">دسته</Label>
                            <select
                                id="sms-bulk-category"
                                value={bulkForm.data.category}
                                onChange={(e) =>
                                    bulkForm.setData('category', e.target.value)
                                }
                                className="h-11 w-full rounded-md border bg-background px-3"
                            >
                                <option value="marketing">تبلیغاتی</option>
                                <option value="transactional">تراکنشی</option>
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="sms-bulk-body">متن پیام</Label>
                            <textarea
                                id="sms-bulk-body"
                                rows={3}
                                value={bulkForm.data.body}
                                onChange={(e) =>
                                    bulkForm.setData('body', e.target.value)
                                }
                                className="w-full rounded-md border bg-background p-3"
                                required
                                maxLength={4000}
                            />
                        </div>
                        <Button
                            disabled={
                                bulkForm.processing ||
                                bulkForm.data.party_ids.length === 0
                            }
                        >
                            ارسال به صف
                        </Button>
                    </form>
                    <p className="mt-2 text-xs text-muted-foreground">
                        برای هر مخاطب به‌صورت جداگانه رضایت بررسی می‌شود؛ مخاطب
                        بدون رضایت تبلیغاتی پیام دریافت نمی‌کند.
                    </p>
                </BusinessTaskSection>
                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">رضایت و لغو دریافت</h2>
                    </div>
                    <div className="divide-y">
                        {consentParties.map((party) => (
                            <div
                                key={party.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3"
                            >
                                <div>
                                    <p className="text-sm font-medium">
                                        {party.name}
                                    </p>
                                    <p
                                        dir="ltr"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {party.phone}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        تبلیغاتی:{' '}
                                        {latestConsent(
                                            party.id,
                                            'marketing',
                                        ) === 'granted'
                                            ? 'مجاز'
                                            : latestConsent(
                                                    party.id,
                                                    'marketing',
                                                ) === 'revoked'
                                              ? 'لغوشده'
                                              : 'ثبت‌نشده'}
                                        {' · '}
                                        تراکنشی:{' '}
                                        {latestConsent(
                                            party.id,
                                            'transactional',
                                        ) === 'granted'
                                            ? 'مجاز'
                                            : latestConsent(
                                                    party.id,
                                                    'transactional',
                                                ) === 'revoked'
                                              ? 'لغوشده'
                                              : 'ثبت‌نشده'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            updateConsent(
                                                party.id,
                                                'marketing',
                                                'granted',
                                            )
                                        }
                                    >
                                        اجازه تبلیغاتی
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            updateConsent(
                                                party.id,
                                                'marketing',
                                                'revoked',
                                            )
                                        }
                                    >
                                        لغو تبلیغاتی
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            updateConsent(
                                                party.id,
                                                'transactional',
                                                'granted',
                                            )
                                        }
                                    >
                                        اجازه تراکنشی
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            updateConsent(
                                                party.id,
                                                'transactional',
                                                'revoked',
                                            )
                                        }
                                    >
                                        لغو تراکنشی
                                    </Button>
                                </div>
                            </div>
                        ))}
                        {!consentParties.length ? (
                            <p className="p-6 text-center text-sm text-muted-foreground">
                                مشتری فعالی با شماره ثبت‌شده وجود ندارد.
                            </p>
                        ) : null}
                    </div>
                </section>
                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">قالب‌ها و گزارش پیامک</h2>
                    </div>
                    <div className="divide-y">
                        {templates.map((template) => (
                            <SmsTemplateCard
                                key={template.id}
                                template={template}
                                workspaceId={workspace.id}
                            />
                        ))}
                    </div>
                    <div
                        role="region"
                        aria-label="جدول تاریخچه پیامک‌ها؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto border-t"
                    >
                        <table className="w-full min-w-[720px] text-right text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    {[
                                        'گیرنده',
                                        'دسته',
                                        'رویداد',
                                        'وضعیت',
                                        'تلاش',
                                        'کد Provider',
                                        'خطا',
                                        'زمان',
                                        'تعیین نتیجه',
                                    ].map((h) => (
                                        <th key={h} className="px-3 py-3">
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {messages.map((message) => (
                                    <tr key={message.id}>
                                        <td className="px-3 py-3">
                                            {message.party_name ??
                                                'مخاطب حذف شده'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {message.category}
                                        </td>
                                        <td className="px-3 py-3">
                                            {message.event_key ?? 'دستی'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {statusLabel[message.status] ??
                                                message.status}
                                        </td>
                                        <td className="px-3 py-3">
                                            {message.attempts}
                                        </td>
                                        <td className="px-3 py-3">
                                            {message.provider_status_code ??
                                                '—'}
                                        </td>
                                        <td className="max-w-52 px-3 py-3 text-xs">
                                            {message.last_error ?? '—'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {message.delivered_at ??
                                                message.sent_at ??
                                                message.created_at}
                                        </td>
                                        <td className="px-3 py-3 align-top">
                                            {message.status === 'unknown' ? (
                                                <UnknownOutcomeResolutionForm
                                                    workspaceId={workspace.id}
                                                    messageId={message.id}
                                                    providerMessageId={
                                                        message.provider_message_id
                                                    }
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {!messages.length ? (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="p-8 text-center text-muted-foreground"
                                        >
                                            پیامی ثبت نشده است.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}
