import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import MediaDropzone from '@/components/media/media-dropzone';
import { MoneyInput } from '@/components/ui/money-input';

type SpendReceipt = {
    id: number;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    description: string | null;
    created_at: string | null;
    download_url: string;
};
type CampaignSpend = {
    id: number;
    amount_minor: number;
    currency: string;
    spent_at: string | null;
    description: string | null;
    reference: string | null;
    reversed_minor: number;
    remaining_minor: number;
    receipts: SpendReceipt[];
};
type Campaign = {
    id: number;
    name: string;
    slug: string;
    industry: string | null;
    channel: string;
    objective: string;
    status: string;
    budget_minor: number | null;
    currency: string;
    leads_count: number;
    events_count: number;
    conversions_count: number;
    starts_at: string | null;
    ends_at: string | null;
    actual_spend_minor: number;
    spends: CampaignSpend[];
};
type Industry = { id: number; name_fa: string };
type Props = {
    campaigns: { data: Campaign[]; total: number };
    industries: Industry[];
};

const statuses: Record<string, string> = {
    draft: 'پیش‌نویس',
    active: 'فعال',
    paused: 'متوقف',
    completed: 'پایان‌یافته',
    archived: 'بایگانی',
};

export default function GrowthCampaigns({ campaigns, industries }: Props) {
    const [spendCampaign, setSpendCampaign] = useState<Campaign | null>(null);
    const [spendHistoryCampaign, setSpendHistoryCampaign] =
        useState<Campaign | null>(null);
    const [reversalSpend, setReversalSpend] = useState<CampaignSpend | null>(
        null,
    );
    const [receiptSpend, setReceiptSpend] = useState<CampaignSpend | null>(
        null,
    );
    const spendForm = useForm({
        amount_minor: '',
        spent_at: new Date().toISOString().slice(0, 10),
        description: '',
        reference: '',
    });
    const reversalForm = useForm({
        amount_minor: '',
        reason: '',
        reference: '',
    });
    const receiptForm = useForm({
        receipt: null as File | null,
        description: '',
    });
    const [pendingReceiptFiles, setPendingReceiptFiles] = useState<File[]>([]);
    const [receiptBatchProgress, setReceiptBatchProgress] = useState<
        number | null
    >(null);
    const form = useForm({
        name: '',
        industry_id: '',
        objective: 'lead_generation',
        channel: 'website',
        budget_minor: '',
        currency: 'IRR',
        starts_at: '',
        ends_at: '',
        utm_source: '',
        utm_medium: '',
        utm_campaign: '',
    });

    function submitSpend(event: React.FormEvent) {
        event.preventDefault();
        if (!spendCampaign) return;
        spendForm.transform((data) => ({
            ...data,
            idempotency_key: crypto.randomUUID(),
        }));
        spendForm.post(
            '/admin/growth/campaigns/' + spendCampaign.id + '/spends',
            {
                preserveScroll: true,
                onSuccess: () => {
                    spendForm.reset();
                    setSpendCampaign(null);
                },
            },
        );
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post('/admin/growth/campaigns', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function submitReversal(event: React.FormEvent) {
        event.preventDefault();
        if (!spendHistoryCampaign || !reversalSpend) return;

        reversalForm.transform((data) => ({
            ...data,
            idempotency_key: crypto.randomUUID(),
        }));
        reversalForm.post(
            '/admin/growth/campaigns/' +
                spendHistoryCampaign.id +
                '/spends/' +
                reversalSpend.id +
                '/reversals',
            {
                preserveScroll: true,
                onSuccess: () => {
                    reversalForm.reset();
                    setReversalSpend(null);
                    setSpendHistoryCampaign(null);
                },
            },
        );
    }

    async function submitReceipt(event: React.FormEvent) {
        event.preventDefault();
        if (
            !spendHistoryCampaign ||
            !receiptSpend ||
            receiptForm.processing ||
            pendingReceiptFiles.length === 0
        ) {
            return;
        }

        const files = pendingReceiptFiles;
        const totalBytes = files.reduce((total, file) => total + file.size, 0);
        let uploadedBytes = 0;
        const endpoint =
            '/admin/growth/campaigns/' +
            spendHistoryCampaign.id +
            '/spends/' +
            receiptSpend.id +
            '/receipts';
        setReceiptBatchProgress(0);

        try {
            for (let index = 0; index < files.length; index += 1) {
                const file = files[index];
                let succeeded = false;
                receiptForm.clearErrors();
                receiptForm.transform((data) => ({
                    ...data,
                    receipt: file,
                }));

                await new Promise<void>((resolve) => {
                    receiptForm.post(endpoint, {
                        forceFormData: true,
                        preserveScroll: true,
                        onProgress: (progress) => {
                            const currentBytes =
                                uploadedBytes +
                                (file.size * (progress?.percentage ?? 0)) / 100;
                            setReceiptBatchProgress(
                                totalBytes > 0
                                    ? Math.min(
                                          100,
                                          Math.round(
                                              (currentBytes / totalBytes) * 100,
                                          ),
                                      )
                                    : 0,
                            );
                        },
                        onSuccess: () => {
                            succeeded = true;
                        },
                        onFinish: () => resolve(),
                    });
                });

                if (!succeeded) {
                    setPendingReceiptFiles(files.slice(index));
                    return;
                }

                uploadedBytes += file.size;
                setPendingReceiptFiles(files.slice(index + 1));
                setReceiptBatchProgress(
                    totalBytes > 0
                        ? Math.min(
                              100,
                              Math.round((uploadedBytes / totalBytes) * 100),
                          )
                        : 100,
                );
            }

            receiptForm.reset();
            setPendingReceiptFiles([]);
            setReceiptSpend(null);
        } finally {
            setReceiptBatchProgress(null);
        }
    }

    return (
        <>
            <Head title="مدیریت کمپین‌ها | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--campaigns space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-4"
                    data-lenya-tour-target="admin-growth-campaigns-overview"
                >
                    <div>
                        <p className="text-sm font-bold text-emerald-600">
                            LENYA GROWTH / CAMPAIGNS
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            مدیریت کمپین‌ها
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            ساخت کمپین، ثبت UTM و پایش عملکرد واقعی کانال‌ها.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                <form
                    onSubmit={submit}
                    data-lenya-tour-target="admin-growth-campaigns-create"
                    className="grid gap-4 rounded-2xl border bg-card p-5 md:grid-cols-2 xl:grid-cols-4"
                >
                    <div className="md:col-span-2">
                        <h2 className="font-bold">ایجاد کمپین جدید</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            کمپین ابتدا به‌صورت پیش‌نویس ذخیره می‌شود.
                        </p>
                    </div>
                    <label className="grid gap-1 text-sm">
                        نام کمپین
                        <input
                            required
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        صنعت
                        <select
                            value={form.data.industry_id}
                            onChange={(e) =>
                                form.setData('industry_id', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        >
                            <option value="">عمومی</option>
                            {industries.map((industry) => (
                                <option key={industry.id} value={industry.id}>
                                    {industry.name_fa}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm">
                        هدف
                        <input
                            required
                            value={form.data.objective}
                            onChange={(e) =>
                                form.setData('objective', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        کانال
                        <input
                            required
                            value={form.data.channel}
                            onChange={(e) =>
                                form.setData('channel', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        بودجه (واحد خرد پول)
                        <MoneyInput
                            value={form.data.budget_minor}
                            onValueChange={(value) =>
                                form.setData('budget_minor', value)
                            }
                            currency={form.data.currency}
                            showTomanEquivalent={false}
                            maximumFractionDigits={0}
                            min="0"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        واحد پول
                        <input
                            maxLength={3}
                            value={form.data.currency}
                            onChange={(e) =>
                                form.setData(
                                    'currency',
                                    e.target.value.toUpperCase(),
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        شروع
                        <Input
                            type="date"
                            value={form.data.starts_at}
                            onChange={(e) =>
                                form.setData('starts_at', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        پایان
                        <Input
                            type="date"
                            value={form.data.ends_at}
                            onChange={(e) =>
                                form.setData('ends_at', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <details className="rounded-xl border bg-muted/20 p-3 md:col-span-2 xl:col-span-4">
                        <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-lg px-2 text-sm font-semibold transition-colors outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 [&::-webkit-details-marker]:hidden">
                            <span>تنظیمات پیشرفته ردیابی (UTM)</span>
                            <span className="text-xs font-normal text-muted-foreground">
                                اختیاری · برای تحلیل منبع ورودی
                            </span>
                        </summary>
                        <p className="px-2 pt-2 text-xs leading-6 text-muted-foreground">
                            این فیلدها برای دسته‌بندی ترافیک کمپین هستند و برای
                            ایجاد پیش‌نویس الزامی نیستند.
                        </p>
                        <div className="mt-3 grid gap-4 md:grid-cols-3">
                            <label className="grid gap-1 text-sm">
                                UTM Source
                                <input
                                    value={form.data.utm_source}
                                    onChange={(e) =>
                                        form.setData(
                                            'utm_source',
                                            e.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                UTM Medium
                                <input
                                    value={form.data.utm_medium}
                                    onChange={(e) =>
                                        form.setData(
                                            'utm_medium',
                                            e.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                UTM Campaign
                                <input
                                    value={form.data.utm_campaign}
                                    onChange={(e) =>
                                        form.setData(
                                            'utm_campaign',
                                            e.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                        </div>
                    </details>
                    <div className="flex items-end">
                        <button
                            disabled={form.processing}
                            className="h-11 w-full rounded-lg bg-primary px-5 font-bold text-primary-foreground disabled:opacity-50"
                        >
                            {form.processing ? 'در حال ثبت…' : 'ایجاد پیش‌نویس'}
                        </button>
                    </div>
                    {Object.values(form.errors).length > 0 && (
                        <p className="text-sm text-rose-600 md:col-span-2 xl:col-span-4">
                            {Object.values(form.errors).join(' · ')}
                        </p>
                    )}
                </form>

                {spendCampaign && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                        <form
                            onSubmit={submitSpend}
                            className="w-full max-w-lg space-y-4 rounded-2xl border bg-card p-6 shadow-2xl"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="spend-title"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h2 id="spend-title" className="font-black">
                                        ثبت هزینه واقعی کمپین
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {spendCampaign.name} · واحد پول{' '}
                                        {spendCampaign.currency}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setSpendCampaign(null)}
                                    className="text-sm text-muted-foreground"
                                >
                                    بستن
                                </button>
                            </div>
                            <label className="grid gap-1 text-sm">
                                مبلغ هزینه (واحد خرد پول)
                                <MoneyInput
                                    required
                                    value={spendForm.data.amount_minor}
                                    onValueChange={(value) =>
                                        spendForm.setData('amount_minor', value)
                                    }
                                    currency={spendCampaign.currency}
                                    showTomanEquivalent={false}
                                    maximumFractionDigits={0}
                                    min="1"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                تاریخ هزینه
                                <Input
                                    required
                                    type="date"
                                    value={spendForm.data.spent_at}
                                    onChange={(event) =>
                                        spendForm.setData(
                                            'spent_at',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                شناسه رسید یا مرجع (اختیاری)
                                <input
                                    value={spendForm.data.reference}
                                    onChange={(event) =>
                                        spendForm.setData(
                                            'reference',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={160}
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                توضیحات (اختیاری)
                                <textarea
                                    value={spendForm.data.description}
                                    onChange={(event) =>
                                        spendForm.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={500}
                                    rows={3}
                                    className="rounded-lg border bg-background p-3"
                                />
                            </label>
                            {Object.values(spendForm.errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm text-rose-600"
                                >
                                    {Object.values(spendForm.errors).join(
                                        ' · ',
                                    )}
                                </p>
                            )}
                            <button
                                disabled={spendForm.processing}
                                className="w-full rounded-lg bg-primary px-4 py-3 font-bold text-primary-foreground disabled:opacity-50"
                            >
                                {spendForm.processing
                                    ? 'در حال ثبت…'
                                    : 'ثبت هزینه'}
                            </button>
                        </form>
                    </div>
                )}

                {spendHistoryCampaign && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                        <section
                            className="max-h-[85vh] w-full max-w-3xl space-y-4 overflow-y-auto rounded-2xl border bg-card p-6 shadow-2xl"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="spend-history-title"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h2
                                        id="spend-history-title"
                                        className="font-black"
                                    >
                                        سوابق و اصلاح هزینه‌ها
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {spendHistoryCampaign.name} · هزینه خالص{' '}
                                        {spendHistoryCampaign.actual_spend_minor.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        {spendHistoryCampaign.currency}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSpendHistoryCampaign(null);
                                        setReversalSpend(null);
                                    }}
                                    className="text-sm text-muted-foreground"
                                >
                                    بستن
                                </button>
                            </div>
                            <div className="space-y-3">
                                {spendHistoryCampaign.spends.map((spend) => (
                                    <article
                                        key={spend.id}
                                        className="rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="font-bold">
                                                    {spend.amount_minor.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    {spend.currency}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {spend.spent_at
                                                        ? new Date(
                                                              spend.spent_at,
                                                          ).toLocaleString(
                                                              'fa-IR',
                                                          )
                                                        : ''}{' '}
                                                    ·{' '}
                                                    {spend.reference ??
                                                        'بدون مرجع'}
                                                </p>
                                                {spend.description && (
                                                    <p className="mt-2 text-sm text-muted-foreground">
                                                        {spend.description}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="text-left text-xs">
                                                <p>
                                                    برگشت‌شده:{' '}
                                                    {spend.reversed_minor.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    {spend.currency}
                                                </p>
                                                <p className="mt-1 font-bold">
                                                    مانده:{' '}
                                                    {spend.remaining_minor.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    {spend.currency}
                                                </p>
                                            </div>
                                        </div>
                                        {spend.remaining_minor > 0 && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setReversalSpend(spend);
                                                    reversalForm.reset();
                                                    reversalForm.clearErrors();
                                                }}
                                                className="mt-3 rounded-lg border px-3 py-2 text-xs font-bold"
                                            >
                                                ثبت برگشت / اصلاح مستند
                                            </button>
                                        )}

                                        <div className="mt-3 flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setReceiptSpend(spend);
                                                    receiptForm.reset();
                                                    receiptForm.clearErrors();
                                                }}
                                                className="rounded-lg border px-3 py-2 text-xs font-bold"
                                            >
                                                افزودن رسید خصوصی
                                            </button>
                                            <span className="text-xs text-muted-foreground">
                                                {spend.receipts.length.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                پیوست
                                            </span>
                                        </div>
                                        {spend.receipts.length > 0 && (
                                            <ul className="mt-3 space-y-2 border-t pt-3">
                                                {spend.receipts.map(
                                                    (receipt) => (
                                                        <li
                                                            key={receipt.id}
                                                            className="flex flex-wrap items-center justify-between gap-2 text-xs"
                                                        >
                                                            <span className="min-w-0 break-all text-muted-foreground">
                                                                {
                                                                    receipt.original_name
                                                                }{' '}
                                                                ·{' '}
                                                                {(
                                                                    receipt.size_bytes /
                                                                    1024
                                                                ).toLocaleString(
                                                                    'fa-IR',
                                                                    {
                                                                        maximumFractionDigits: 0,
                                                                    },
                                                                )}{' '}
                                                                KB
                                                                {receipt.description
                                                                    ? ' · ' +
                                                                      receipt.description
                                                                    : ''}
                                                            </span>
                                                            <a
                                                                href={
                                                                    receipt.download_url
                                                                }
                                                                download
                                                                className="shrink-0 rounded-lg border px-3 py-2 font-bold"
                                                            >
                                                                دریافت امن
                                                            </a>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                    </article>
                                ))}
                                {spendHistoryCampaign.spends.length === 0 && (
                                    <p className="py-8 text-center text-sm text-muted-foreground">
                                        برای این کمپین هنوز هزینه‌ای ثبت نشده
                                        است.
                                    </p>
                                )}
                            </div>
                        </section>
                    </div>
                )}

                {receiptSpend && spendHistoryCampaign && (
                    <div className="fixed inset-0 z-[60] flex items-center justify-center bg-black/60 p-4">
                        <form
                            onSubmit={submitReceipt}
                            className="w-full max-w-lg space-y-4 rounded-2xl border bg-card p-6 shadow-2xl"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="receipt-upload-title"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h2
                                        id="receipt-upload-title"
                                        className="font-black"
                                    >
                                        افزودن رسید خصوصی
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        فایل به‌صورت خصوصی ذخیره می‌شود و فقط
                                        مدیران مجاز Growth به آن دسترسی دارند.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setReceiptSpend(null)}
                                    disabled={receiptForm.processing}
                                    className="text-sm text-muted-foreground disabled:opacity-50"
                                >
                                    بستن
                                </button>
                            </div>
                            <MediaDropzone
                                id="growth-receipt-file"
                                title="انتخاب رسیدهای خصوصی"
                                description="تا ۱۰ رسید PDF، JPG یا PNG را هم‌زمان انتخاب کنید؛ حداکثر ۱۰ مگابایت برای هر فایل."
                                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                files={pendingReceiptFiles}
                                onFilesChange={setPendingReceiptFiles}
                                multiple
                                maxFiles={10}
                                maxFileSize={10 * 1024 * 1024}
                                disabled={receiptForm.processing}
                                uploading={receiptForm.processing}
                                progress={
                                    receiptBatchProgress ??
                                    receiptForm.progress?.percentage ??
                                    null
                                }
                                error={receiptForm.errors.receipt ?? null}
                            />
                            <label className="grid gap-1 text-sm">
                                توضیح (اختیاری)
                                <textarea
                                    rows={2}
                                    maxLength={500}
                                    value={receiptForm.data.description}
                                    onChange={(event) =>
                                        receiptForm.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    className="rounded-lg border bg-background p-3"
                                />
                            </label>
                            {receiptForm.errors.description && (
                                <p
                                    role="alert"
                                    className="text-sm text-rose-600"
                                >
                                    {receiptForm.errors.description}
                                </p>
                            )}
                            <button
                                disabled={
                                    receiptForm.processing ||
                                    pendingReceiptFiles.length === 0
                                }
                                className="w-full rounded-lg bg-primary px-4 py-3 font-bold text-primary-foreground disabled:opacity-50"
                            >
                                {receiptForm.processing
                                    ? 'در حال بارگذاری رسیدها…'
                                    : 'افزودن ' +
                                      pendingReceiptFiles.length.toLocaleString(
                                          'fa-IR',
                                      ) +
                                      ' رسید'}
                            </button>
                        </form>
                    </div>
                )}

                {reversalSpend && spendHistoryCampaign && (
                    <div className="fixed inset-0 z-[60] flex items-center justify-center bg-black/60 p-4">
                        <form
                            onSubmit={submitReversal}
                            className="w-full max-w-lg space-y-4 rounded-2xl border bg-card p-6 shadow-2xl"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="reversal-title"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h2
                                        id="reversal-title"
                                        className="font-black"
                                    >
                                        اصلاح / برگشت هزینه
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        حداکثر مبلغ قابل برگشت:{' '}
                                        {reversalSpend.remaining_minor.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        {reversalSpend.currency}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setReversalSpend(null)}
                                    className="text-sm text-muted-foreground"
                                >
                                    بستن
                                </button>
                            </div>
                            <label className="grid gap-1 text-sm">
                                مبلغ برگشت (واحد خرد پول)
                                <MoneyInput
                                    required
                                    value={reversalForm.data.amount_minor}
                                    onValueChange={(value) =>
                                        reversalForm.setData(
                                            'amount_minor',
                                            value,
                                        )
                                    }
                                    currency={reversalSpend.currency}
                                    showTomanEquivalent={false}
                                    maximumFractionDigits={0}
                                    min="1"
                                    max={reversalSpend.remaining_minor}
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                دلیل اصلاح (الزامی)
                                <textarea
                                    required
                                    minLength={5}
                                    maxLength={500}
                                    rows={3}
                                    value={reversalForm.data.reason}
                                    onChange={(event) =>
                                        reversalForm.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    className="rounded-lg border bg-background p-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                شناسه سند اصلاحی (اختیاری)
                                <input
                                    maxLength={160}
                                    value={reversalForm.data.reference}
                                    onChange={(event) =>
                                        reversalForm.setData(
                                            'reference',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            {Object.values(reversalForm.errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm text-rose-600"
                                >
                                    {Object.values(reversalForm.errors).join(
                                        ' · ',
                                    )}
                                </p>
                            )}
                            <button
                                disabled={reversalForm.processing}
                                className="w-full rounded-lg bg-primary px-4 py-3 font-bold text-primary-foreground disabled:opacity-50"
                            >
                                {reversalForm.processing
                                    ? 'در حال ثبت…'
                                    : 'ثبت برگشت حسابرسی‌پذیر'}
                            </button>
                        </form>
                    </div>
                )}

                <section
                    className="overflow-hidden rounded-2xl border bg-card"
                    data-lenya-tour-target="admin-growth-campaigns-list"
                >
                    <div className="border-b p-4">
                        <h2 className="font-bold">
                            کمپین‌های ثبت‌شده{' '}
                            <span className="text-muted-foreground">
                                ({campaigns.total.toLocaleString('fa-IR')})
                            </span>
                        </h2>
                    </div>
                    <div
                        role="region"
                        aria-label="جدول کمپین‌ها؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[850px] text-right text-sm">
                            <thead className="bg-muted/40 text-muted-foreground">
                                <tr>
                                    <th className="p-4">نام کمپین</th>
                                    <th className="p-4">صنعت</th>
                                    <th className="p-4">کانال</th>
                                    <th className="p-4">بازدید رویدادی</th>
                                    <th className="p-4">سرنخ</th>
                                    <th className="p-4">تبدیل</th>
                                    <th className="p-4">هزینه واقعی</th>
                                    <th className="p-4">وضعیت</th>
                                    <th className="p-4">عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                {campaigns.data.map((campaign) => (
                                    <tr key={campaign.id} className="border-t">
                                        <td className="p-4 font-bold">
                                            {campaign.name}
                                            <p className="mt-1 text-xs font-normal text-muted-foreground">
                                                {campaign.slug}
                                            </p>
                                        </td>
                                        <td className="p-4">
                                            {campaign.industry ?? 'عمومی'}
                                        </td>
                                        <td className="p-4">
                                            {campaign.channel}
                                        </td>
                                        <td className="p-4 tabular-nums">
                                            {campaign.events_count.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="p-4 tabular-nums">
                                            {campaign.leads_count.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="p-4 tabular-nums">
                                            {campaign.conversions_count.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="p-4 tabular-nums">
                                            {campaign.actual_spend_minor.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            {campaign.currency}
                                        </td>
                                        <td className="p-4">
                                            <select
                                                aria-label={
                                                    'وضعیت کمپین ' +
                                                    campaign.name
                                                }
                                                value={campaign.status}
                                                onChange={(e) =>
                                                    router.patch(
                                                        '/admin/growth/campaigns/' +
                                                            campaign.id +
                                                            '/status',
                                                        {
                                                            status: e.target
                                                                .value,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                className="h-9 rounded-lg border bg-background px-2"
                                            >
                                                {Object.entries(statuses).map(
                                                    ([key, label]) => (
                                                        <option
                                                            key={key}
                                                            value={key}
                                                        >
                                                            {label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </td>
                                        <td className="p-4">
                                            <div className="flex flex-col items-start gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setSpendCampaign(
                                                            campaign,
                                                        );
                                                        spendForm.reset();
                                                        spendForm.clearErrors();
                                                    }}
                                                    className="rounded-lg border px-3 py-2 text-xs font-bold"
                                                >
                                                    ثبت هزینه
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setSpendHistoryCampaign(
                                                            campaign,
                                                        );
                                                        setReversalSpend(null);
                                                    }}
                                                    className="rounded-lg border px-3 py-2 text-xs"
                                                >
                                                    سوابق هزینه (
                                                    {campaign.spends.length})
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {campaigns.data.length === 0 && (
                            <p className="py-12 text-center text-sm text-muted-foreground">
                                هنوز کمپینی ساخته نشده است.
                            </p>
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
