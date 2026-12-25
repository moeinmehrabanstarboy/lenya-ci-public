import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDate } from '@/lib/persian-calendar';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type Account = {
    id: number;
    name: string;
    currency: string;
    is_active: boolean;
};
type Transaction = {
    id: number;
    accountId: number;
    accountName: string;
    date: string;
    amount: string;
    currency: string;
    currencyPrecision: number;
    description: string | null;
    reference: string | null;
    status: string;
    matchedEntryId: number | null;
    matchedChequeNumber: string | null;
    matchedChequeAllocationCount: number | null;
    matchedAllocationCount: number;
    lastIgnoredBy: number | null;
    lastIgnoredAt: string | null;
    lastIgnoreReason: string | null;
    chequeMatchable: boolean;
    chequeMatchAmbiguous: boolean;
};
type Paginator = {
    data: Transaction[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
};
type ReconciliationRun = {
    id: number;
    financial_account_id: number;
    account_name: string;
    period_start: string;
    period_end: string;
    currency: string;
    opening_statement_balance: string;
    statement_movement: string;
    calculated_statement_balance: string;
    closing_statement_balance: string;
    statement_difference: string;
    ledger_balance: string;
    ledger_difference: string;
    transaction_count: number;
    matched_count: number;
    unmatched_count: number;
    ignored_count: number;
    status: 'closed_balanced' | 'closed_with_discrepancy';
    discrepancy_reason: string | null;
    closed_at: string;
    created_by_name: string | null;
};
type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    accounts: Account[];
    transactions: Paginator;
    reconciliationRuns: ReconciliationRun[];
    filters: { account_id: string | number; status: string };
    errors?: Record<string, string>;
    flash?: { success?: string };
};

export default function BankReconciliationPage() {
    const props = usePage().props as unknown as Props;
    const upload = useForm<{ financial_account_id: string; file: File | null }>(
        { financial_account_id: '', file: null },
    );
    const reconciliationForm = useForm({
        financial_account_id: '',
        period_start: '',
        period_end: '',
        opening_statement_balance: '',
        closing_statement_balance: '',
        discrepancy_reason: '',
        idempotency_key: '',
    });
    const [entryIds, setEntryIds] = useState<Record<number, string>>({});
    const [ignoreReasons, setIgnoreReasons] = useState<Record<number, string>>(
        {},
    );
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const [busy, setBusy] = useState<number | null>(null);

    function importFile(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        upload.post(
            '/workspaces/' + props.workspace.id + '/bank-reconciliation/import',
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('فایل بانکی وارد شد.');
                    upload.reset('file');
                },
                onError: () =>
                    setNotice(
                        'ورود فایل انجام نشد؛ قالب CSV و حساب بانکی را بررسی کنید.',
                    ),
            },
        );
    }
    function closeReconciliationPeriod(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !reconciliationForm.data.financial_account_id ||
            !reconciliationForm.data.period_start ||
            !reconciliationForm.data.period_end ||
            reconciliationForm.data.opening_statement_balance.trim() === '' ||
            reconciliationForm.data.closing_statement_balance.trim() === ''
        ) {
            setNotice('حساب، بازه و هر دو مانده صورت‌حساب را وارد کنید.');
            return;
        }

        reconciliationForm.transform((data) => ({
            ...data,
            financial_account_id: Number(data.financial_account_id),
            idempotency_key:
                data.idempotency_key ||
                (globalThis.crypto?.randomUUID?.() ??
                    'bank-recon-' + Date.now()),
        }));
        reconciliationForm.post(
            '/workspaces/' + props.workspace.id + '/bank-reconciliation/runs',
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'دوره تطبیق بانکی با ثبت snapshot و نتیجه مغایرت بسته شد.',
                    );
                    reconciliationForm.reset();
                },
                onError: () =>
                    setNotice(
                        'تطبیق دوره ثبت نشد؛ مانده‌ها و توضیح مغایرت را بررسی کنید.',
                    ),
            },
        );
    }

    function match(item: Transaction) {
        const entryId = entryIds[item.id];
        if (!entryId || busy !== null) {
            setNotice('شناسه ثبت دفترکل را وارد کنید.');
            return;
        }
        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/bank-reconciliation/' +
                item.id +
                '/match',
            { ledger_entry_id: entryId },
            {
                preserveScroll: true,
                onSuccess: () => setNotice('تراکنش بانکی تطبیق داده شد.'),
                onError: () =>
                    setNotice(
                        'تطبیق انجام نشد؛ حساب، مبلغ، جهت و تاریخ باید دقیقاً یکسان باشند.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function matchCheque(item: Transaction) {
        if (!item.chequeMatchable || busy !== null) {
            return;
        }
        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/bank-reconciliation/' +
                item.id +
                '/match-cheque',
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice('تراکنش بانکی با پرداخت چک تطبیق داده شد.'),
                onError: () =>
                    setNotice(
                        'تطبیق خودکار چک انجام نشد؛ مرجع، حساب، مبلغ، ارز و تاریخ پرداخت را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function ignore(item: Transaction) {
        const reason = (ignoreReasons[item.id] ?? '').trim();
        if (reason.length < 5 || reason.length > 500 || busy !== null) {
            setNotice(
                'برای نادیده‌گرفتن تراکنش، دلیل ۵ تا ۵۰۰ نویسه‌ای وارد کنید.',
            );
            return;
        }

        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/bank-reconciliation/' +
                item.id +
                '/ignore',
            { reason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('تراکنش با ثبت دلیل از صف تطبیق خارج شد.');
                    setIgnoreReasons((values) => ({
                        ...values,
                        [item.id]: '',
                    }));
                },
                onError: () =>
                    setNotice(
                        'نادیده‌گرفتن انجام نشد؛ وضعیت و دسترسی تراکنش را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function restore(item: Transaction) {
        if (busy !== null) {
            return;
        }

        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/bank-reconciliation/' +
                item.id +
                '/restore',
            {},
            {
                preserveScroll: true,
                onSuccess: () => setNotice('تراکنش به صف تطبیق بازگردانده شد.'),
                onError: () =>
                    setNotice(
                        'بازگردانی انجام نشد؛ وضعیت و دسترسی تراکنش را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    return (
        <>
            <Head title={'تطبیق بانکی ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--bank mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header className="space-y-2">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/ledger'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به دفترکل
                    </Link>
                    <h1 className="text-2xl font-bold">
                        تطبیق بانکی و ورود تراکنش‌ها
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        فایل CSV را با ستون‌های date, amount, currency و در صورت
                        نیاز description, reference وارد کنید.
                    </p>
                </header>
                {!props.canManage ? (
                    <p className="finance-permission-notice" role="status">
                        تراکنش‌های بانکی قابل مشاهده‌اند؛ برای ورود فایل، تطبیق یا
                        اصلاح وضعیت، مجوز مدیریت مالی و دسترسی نوشتن لازم است.
                    </p>
                ) : props.accounts.filter((account) => account.is_active)
                      .length === 0 ? (
                    <div className="finance-prerequisite-notice" role="status">
                        <div>
                            <p className="font-semibold">
                                حساب بانکی فعالی در این فضای کاری ثبت نشده است.
                            </p>
                            <p className="mt-1 text-sm">
                                برای ورود صورت‌حساب، ابتدا یک حساب از نوع بانکی
                                بسازید.
                            </p>
                        </div>
                        <Link
                            className="finance-prerequisite-link"
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/financial-accounts'
                            }
                        >
                            مدیریت حساب‌های مالی
                        </Link>
                    </div>
                ) : null}
                {notice && (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {notice}
                    </p>
                )}
                {Object.values(props.errors ?? {})
                    .filter(Boolean)
                    .map((error, index) => (
                        <p
                            role="alert"
                            key={index}
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ))}
                {props.canManage && (
                    <BusinessTaskSection
                        className="bank-reconciliation-import-card"
                        title="ورود تراکنش بانکی"
                        description="فایل صورت‌حساب را بارگذاری کنید تا تراکنش‌ها برای تطبیق آماده شوند."
                    >
                        <form
                            onSubmit={importFile}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <label className="space-y-1 text-sm">
                                حساب بانکی
                                <select
                                    required
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={upload.data.financial_account_id}
                                    onChange={(e) =>
                                        upload.setData(
                                            'financial_account_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب حساب</option>
                                    {props.accounts
                                        .filter((a) => a.is_active)
                                        .map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.name} · {a.currency}
                                            </option>
                                        ))}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                فایل CSV
                                <input
                                    required
                                    type="file"
                                    accept=".csv,.txt,text/csv,text/plain"
                                    className="block h-10 w-full rounded-md border bg-background p-2 text-sm"
                                    onChange={(e) =>
                                        upload.setData(
                                            'file',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </label>
                            <button
                                disabled={
                                    upload.processing ||
                                    !upload.data.file ||
                                    !upload.data.financial_account_id
                                }
                                className="self-end rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                {upload.processing
                                    ? 'در حال ورود…'
                                    : 'ورود تراکنش‌ها'}
                            </button>
                        </form>
                    </BusinessTaskSection>
                )}
                {props.canManage &&
                props.accounts.some((account) => account.is_active) ? (
                    <BusinessTaskSection
                        className="bank-reconciliation-period-card"
                        title="بستن دوره تطبیق بانکی"
                        description="مانده اول و آخر صورت‌حساب را ثبت کنید. سامانه گردش واردشده، مانده دفترکل، تراکنش‌های باز و اختلاف‌ها را محاسبه و نتیجه را به‌صورت snapshot تغییرناپذیر نگهداری می‌کند."
                    >
                        <form
                            onSubmit={closeReconciliationPeriod}
                            className="space-y-3"
                        >
                            <div className="grid gap-3 md:grid-cols-3">
                                <label className="space-y-1 text-sm">
                                    حساب بانکی
                                    <select
                                        required
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                        value={
                                            reconciliationForm.data
                                                .financial_account_id
                                        }
                                        onChange={(event) =>
                                            reconciliationForm.setData(
                                                'financial_account_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">انتخاب حساب</option>
                                        {props.accounts
                                            .filter(
                                                (account) => account.is_active,
                                            )
                                            .map((account) => (
                                                <option
                                                    key={account.id}
                                                    value={account.id}
                                                >
                                                    {account.name} ·{' '}
                                                    {account.currency}
                                                </option>
                                            ))}
                                    </select>
                                </label>
                                <label className="space-y-1 text-sm">
                                    شروع دوره
                                    <PersianDateInput
                                        id="reconciliation-period-start"
                                        required
                                        type="date"
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                        value={
                                            reconciliationForm.data.period_start
                                        }
                                        onChange={(event) =>
                                            reconciliationForm.setData(
                                                'period_start',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    پایان دوره
                                    <PersianDateInput
                                        id="reconciliation-period-end"
                                        required
                                        type="date"
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                        value={
                                            reconciliationForm.data.period_end
                                        }
                                        onChange={(event) =>
                                            reconciliationForm.setData(
                                                'period_end',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    مانده ابتدای صورت‌حساب
                                    <input
                                        required
                                        inputMode="decimal"
                                        className="h-10 w-full rounded-md border bg-background px-3 tabular-nums"
                                        value={
                                            reconciliationForm.data
                                                .opening_statement_balance
                                        }
                                        onChange={(event) =>
                                            reconciliationForm.setData(
                                                'opening_statement_balance',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="0.0000"
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    مانده پایان صورت‌حساب
                                    <input
                                        required
                                        inputMode="decimal"
                                        className="h-10 w-full rounded-md border bg-background px-3 tabular-nums"
                                        value={
                                            reconciliationForm.data
                                                .closing_statement_balance
                                        }
                                        onChange={(event) =>
                                            reconciliationForm.setData(
                                                'closing_statement_balance',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="0.0000"
                                    />
                                </label>
                                <label className="space-y-1 text-sm md:col-span-3">
                                    توضیح اختلاف یا موارد باز (در صورت وجود)
                                    <textarea
                                        rows={2}
                                        maxLength={1000}
                                        className="w-full rounded-md border bg-background px-3 py-2"
                                        value={
                                            reconciliationForm.data
                                                .discrepancy_reason
                                        }
                                        onChange={(event) =>
                                            reconciliationForm.setData(
                                                'discrepancy_reason',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="توضیح مستند اختلاف مانده، ردیف‌های تطبیق‌نیافته یا نادیده‌گرفته‌شده"
                                    />
                                </label>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-xs text-muted-foreground">
                                    دوره حداکثر ۳۶۶ روز است. وجود اختلاف یا
                                    تراکنش باز بدون توضیح مستند مانع بستن دوره
                                    می‌شود.
                                </p>
                                <button
                                    type="submit"
                                    disabled={reconciliationForm.processing}
                                    className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                >
                                    {reconciliationForm.processing
                                        ? 'در حال محاسبه و ثبت…'
                                        : 'محاسبه و بستن دوره'}
                                </button>
                            </div>
                            {Object.entries(reconciliationForm.errors).map(
                                ([field, message]) => (
                                    <p
                                        key={field}
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {message}
                                    </p>
                                ),
                            )}
                        </form>
                    </BusinessTaskSection>
                ) : null}
                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="font-semibold">سوابق دوره‌های بسته‌شده</h2>
                    {props.reconciliationRuns.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            هنوز دوره‌ای برای این حساب‌ها بسته نشده است.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[980px] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-2">حساب</th>
                                        <th className="p-2">دوره</th>
                                        <th className="p-2">مانده صورت‌حساب</th>
                                        <th className="p-2">مانده دفترکل</th>
                                        <th className="p-2">اختلاف</th>
                                        <th className="p-2">تراکنش‌ها</th>
                                        <th className="p-2">وضعیت</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.reconciliationRuns.map((run) => (
                                        <tr
                                            key={run.id}
                                            className="border-b align-top"
                                        >
                                            <td className="p-2">
                                                {run.account_name} ·{' '}
                                                {run.currency}
                                            </td>
                                            <td className="p-2 whitespace-nowrap">
                                                {formatPersianDate(
                                                    run.period_start,
                                                )}{' '}
                                                تا{' '}
                                                {formatPersianDate(
                                                    run.period_end,
                                                )}
                                            </td>
                                            <td className="p-2 tabular-nums">
                                                {run.closing_statement_balance}
                                            </td>
                                            <td className="p-2 tabular-nums">
                                                {run.ledger_balance}
                                            </td>
                                            <td className="p-2 tabular-nums">
                                                <div>
                                                    صورت‌حساب:{' '}
                                                    {run.statement_difference}
                                                </div>
                                                <div>
                                                    دفترکل:{' '}
                                                    {run.ledger_difference}
                                                </div>
                                            </td>
                                            <td className="p-2">
                                                <div>
                                                    {run.transaction_count} کل
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {run.matched_count} تطبیق ·{' '}
                                                    {run.unmatched_count} باز ·{' '}
                                                    {run.ignored_count} نادیده
                                                </div>
                                            </td>
                                            <td className="p-2">
                                                <span
                                                    className={
                                                        run.status ===
                                                        'closed_balanced'
                                                            ? 'font-medium text-emerald-700'
                                                            : 'font-medium text-amber-700'
                                                    }
                                                >
                                                    {run.status ===
                                                    'closed_balanced'
                                                        ? 'متوازن'
                                                        : 'بسته‌شده با مغایرت'}
                                                </span>
                                                {run.discrepancy_reason ? (
                                                    <p className="mt-1 max-w-xs text-xs whitespace-normal text-muted-foreground">
                                                        {run.discrepancy_reason}
                                                    </p>
                                                ) : null}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            '/workspaces/' +
                                props.workspace.id +
                                '/bank-reconciliation',
                            {
                                account_id: props.filters.account_id,
                                status: props.filters.status,
                            },
                            { preserveScroll: true },
                        );
                    }}
                    className="flex flex-wrap gap-3 rounded-xl border p-4"
                >
                    <select
                        aria-label="فیلتر بر اساس حساب بانکی"
                        className="h-10 rounded-md border bg-background px-3"
                        value={String(props.filters.account_id ?? '')}
                        onChange={(e) =>
                            router.get(
                                '/workspaces/' +
                                    props.workspace.id +
                                    '/bank-reconciliation',
                                {
                                    account_id: e.target.value,
                                    status: props.filters.status,
                                },
                                { preserveScroll: true },
                            )
                        }
                    >
                        <option value="">همه حساب‌ها</option>
                        {props.accounts.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="فیلتر بر اساس وضعیت تطبیق"
                        className="h-10 rounded-md border bg-background px-3"
                        value={props.filters.status}
                        onChange={(e) =>
                            router.get(
                                '/workspaces/' +
                                    props.workspace.id +
                                    '/bank-reconciliation',
                                {
                                    account_id: props.filters.account_id,
                                    status: e.target.value,
                                },
                                { preserveScroll: true },
                            )
                        }
                    >
                        <option value="">همه وضعیت‌ها</option>
                        <option value="unmatched">تطبیق‌نیافته</option>
                        <option value="matched">تطبیق‌شده</option>
                        <option value="ignored">نادیده‌گرفته‌شده</option>
                    </select>
                </form>
                <section className="space-y-3">
                    {props.transactions.data.length === 0 && (
                        <div className="rounded-xl border p-8 text-center text-muted-foreground">
                            تراکنشی برای نمایش وجود ندارد.
                        </div>
                    )}
                    {props.transactions.data.map((item) => (
                        <article
                            key={item.id}
                            className="flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-center md:justify-between"
                        >
                            <div>
                                <p className="font-semibold">
                                    {item.accountName} ·{' '}
                                    <span className="tabular-nums">
                                        {item.amount} {item.currency}
                                    </span>
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {formatPersianDate(item.date)} ·{' '}
                                    {item.description ?? 'بدون شرح'} ·{' '}
                                    {item.reference ?? 'بدون مرجع'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {item.status === 'matched'
                                        ? item.matchedChequeNumber
                                            ? 'تطبیق‌شده با چک ' +
                                              item.matchedChequeNumber +
                                              (item.matchedChequeAllocationCount &&
                                              item.matchedChequeAllocationCount >
                                                  1
                                                  ? ' · ' +
                                                    item.matchedChequeAllocationCount +
                                                    ' تخصیص'
                                                  : '')
                                            : item.matchedAllocationCount > 0
                                              ? 'تطبیق‌شده با ' +
                                                item.matchedAllocationCount +
                                                ' سند دفترکل'
                                              : 'تطبیق‌شده با سند #' +
                                                (item.matchedEntryId ?? '—')
                                        : item.status === 'ignored'
                                          ? 'نادیده‌گرفته‌شده'
                                          : 'در انتظار تطبیق'}
                                </p>
                                {item.status === 'ignored' &&
                                item.lastIgnoreReason ? (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        دلیل: {item.lastIgnoreReason}
                                    </p>
                                ) : null}
                                {item.chequeMatchAmbiguous &&
                                item.status === 'unmatched' ? (
                                    <p className="mt-1 text-xs text-amber-700 dark:text-amber-400">
                                        شماره مرجع با بیش از یک چک تسویه‌شده
                                        تطبیق دارد؛ برای جلوگیری از انتخاب
                                        اشتباه، تطبیق خودکار غیرفعال است.
                                    </p>
                                ) : null}
                            </div>
                            {props.canManage && item.status === 'unmatched' && (
                                <div className="flex flex-wrap gap-2">
                                    {item.chequeMatchable && (
                                        <button
                                            type="button"
                                            aria-label={
                                                'تطبیق تراکنش بانکی ' +
                                                item.id +
                                                ' با چک'
                                            }
                                            disabled={busy !== null}
                                            onClick={() => matchCheque(item)}
                                            className="rounded-md border px-3 text-sm disabled:opacity-50"
                                        >
                                            {busy === item.id
                                                ? '…'
                                                : 'تطبیق با چک'}
                                        </button>
                                    )}
                                    <input
                                        aria-label="شناسه ثبت دفترکل"
                                        inputMode="numeric"
                                        placeholder="شناسه سند دفترکل"
                                        className="h-10 w-40 rounded-md border bg-background px-3 text-sm"
                                        value={entryIds[item.id] ?? ''}
                                        onChange={(e) =>
                                            setEntryIds((v) => ({
                                                ...v,
                                                [item.id]: e.target.value,
                                            }))
                                        }
                                    />
                                    <button
                                        type="button"
                                        aria-label={
                                            'تطبیق تراکنش بانکی ' +
                                            item.id +
                                            ' با سند دفترکل'
                                        }
                                        disabled={busy !== null}
                                        onClick={() => match(item)}
                                        className="rounded-md border px-3 text-sm disabled:opacity-50"
                                    >
                                        {busy === item.id
                                            ? '…'
                                            : 'تطبیق دفترکل'}
                                    </button>
                                    <BankMultiAllocationForm
                                        workspaceId={props.workspace.id}
                                        transactionId={item.id}
                                        amount={item.amount}
                                        currency={item.currency}
                                        currencyPrecision={
                                            item.currencyPrecision
                                        }
                                        busy={busy !== null}
                                        onStarted={() => setBusy(item.id)}
                                        onFinished={() => setBusy(null)}
                                        onNotice={setNotice}
                                    />
                                    <div className="flex w-full flex-wrap items-end gap-2">
                                        <label className="min-w-52 flex-1 space-y-1 text-xs">
                                            <span>دلیل نادیده‌گرفتن</span>
                                            <textarea
                                                value={
                                                    ignoreReasons[item.id] ?? ''
                                                }
                                                onChange={(event) =>
                                                    setIgnoreReasons(
                                                        (values) => ({
                                                            ...values,
                                                            [item.id]:
                                                                event.target
                                                                    .value,
                                                        }),
                                                    )
                                                }
                                                minLength={5}
                                                maxLength={500}
                                                rows={2}
                                                aria-label={
                                                    'دلیل نادیده‌گرفتن تراکنش ' +
                                                    item.id
                                                }
                                                className="w-full rounded-md border bg-background p-2 text-sm"
                                            />
                                        </label>
                                        <button
                                            type="button"
                                            aria-label={
                                                'نادیده‌گرفتن تراکنش بانکی ' +
                                                item.id
                                            }
                                            disabled={busy !== null}
                                            onClick={() => ignore(item)}
                                            className="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                                        >
                                            {busy === item.id
                                                ? '…'
                                                : 'نادیده‌گرفتن'}
                                        </button>
                                    </div>
                                </div>
                            )}
                            {props.canManage && item.status === 'ignored' ? (
                                <button
                                    type="button"
                                    aria-label={
                                        'بازگرداندن تراکنش بانکی ' +
                                        item.id +
                                        ' به صف تطبیق'
                                    }
                                    disabled={busy !== null}
                                    onClick={() => restore(item)}
                                    className="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                                >
                                    {busy === item.id
                                        ? '…'
                                        : 'بازگرداندن به صف تطبیق'}
                                </button>
                            ) : null}
                        </article>
                    ))}
                </section>
                <nav aria-label="صفحه‌بندی" className="flex flex-wrap gap-2">
                    {props.transactions.links.map((link, index) => (
                        <button
                            key={index}
                            disabled={!link.url}
                            onClick={() =>
                                link.url &&
                                router.visit(link.url, { preserveScroll: true })
                            }
                            className={
                                'rounded-md border px-3 py-2 text-sm ' +
                                (link.active ? 'bg-muted font-semibold' : '')
                            }
                        >
                            {link.label
                                .replace(/<[^>]*>/g, '')
                                .replaceAll('&laquo;', '«')
                                .replaceAll('&raquo;', '»')}
                        </button>
                    ))}
                </nav>
            </div>
        </>
    );
}

function BankMultiAllocationForm({
    workspaceId,
    transactionId,
    amount,
    currency,
    currencyPrecision,
    busy,
    onStarted,
    onFinished,
    onNotice,
}: {
    workspaceId: number;
    transactionId: number;
    amount: string;
    currency: string;
    currencyPrecision: number;
    busy: boolean;
    onStarted: () => void;
    onFinished: () => void;
    onNotice: (message: string) => void;
}) {
    const form = useForm({
        allocations: [
            { ledger_entry_id: '', amount: '' },
            { ledger_entry_id: '', amount: '' },
        ],
    });

    function updateAllocation(
        index: number,
        field: 'ledger_entry_id' | 'amount',
        value: string,
    ) {
        form.setData(
            'allocations',
            form.data.allocations.map((allocation, rowIndex) =>
                rowIndex === index
                    ? { ...allocation, [field]: value }
                    : allocation,
            ),
        );
    }

    const scale = 10n ** BigInt(currencyPrecision);
    const absoluteAmount = amount.startsWith('-') ? amount.slice(1) : amount;

    function toUnits(value: string): bigint | null {
        const match = /^(0|[1-9][0-9]*)(?:\.([0-9]+))?$/.exec(value.trim());
        if (!match) {
            return null;
        }

        const fraction = match[2] ?? '';
        if (fraction.length > currencyPrecision) {
            return null;
        }

        return (
            BigInt(match[1]) * scale +
            BigInt(
                (fraction + '0'.repeat(currencyPrecision)).slice(
                    0,
                    currencyPrecision,
                ) || '0',
            )
        );
    }

    function formatUnits(value: bigint): string {
        const whole = value / scale;
        if (currencyPrecision === 0) {
            return whole.toString();
        }

        return (
            whole.toString() +
            '.' +
            (value % scale).toString().padStart(currencyPrecision, '0')
        );
    }

    const bankUnits = toUnits(absoluteAmount) ?? 0n;
    const parsedAmounts = form.data.allocations.map((allocation) =>
        toUnits(allocation.amount),
    );
    const selectedEntryIds = form.data.allocations.map((allocation) =>
        allocation.ledger_entry_id.trim(),
    );
    const allFieldsPresent = form.data.allocations.every(
        (allocation) =>
            /^[1-9][0-9]*$/.test(allocation.ledger_entry_id.trim()) &&
            allocation.amount.trim() !== '',
    );
    const uniqueEntries =
        new Set(selectedEntryIds).size === selectedEntryIds.length;
    const validAmounts = parsedAmounts.every(
        (value) => value !== null && value > 0n,
    );
    const allocatedUnits = parsedAmounts.reduce<bigint>(
        (total, value) => total + (value ?? 0n),
        0n,
    );
    const remainingUnits = bankUnits - allocatedUnits;
    const exactAllocation =
        allFieldsPresent &&
        uniqueEntries &&
        validAmounts &&
        form.data.allocations.length >= 2 &&
        form.data.allocations.length <= 20 &&
        remainingUnits === 0n;
    const amountStep =
        currencyPrecision === 0
            ? '1'
            : '0.' + '0'.repeat(currencyPrecision - 1) + '1';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!exactAllocation) {
            onNotice(
                'شناسه‌ها باید یکتا باشند و جمع تخصیص‌ها با دقت اعشار ارز دقیقاً برابر مبلغ بانکی شود.',
            );
            return;
        }

        onStarted();
        form.post(
            '/workspaces/' +
                workspaceId +
                '/bank-reconciliation/' +
                transactionId +
                '/allocate',
            {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    onNotice('تراکنش بانکی به چند سند دفترکل تخصیص داده شد.');
                },
                onError: () =>
                    onNotice(
                        'تخصیص انجام نشد؛ شناسه‌ها، شعبه، جهت، تاریخ و جمع دقیق مبالغ را بررسی کنید.',
                    ),
                onFinish: onFinished,
            },
        );
    }

    return (
        <details className="w-full rounded-lg border p-3">
            <summary className="cursor-pointer text-sm font-medium">
                تخصیص به چند سند دفترکل
            </summary>
            <form onSubmit={submit} className="mt-3 space-y-3">
                <p className="text-xs leading-6 text-muted-foreground">
                    مبلغ تراکنش: {amount} {currency}. جمع مبالغ تخصیص باید دقیقاً
                    برابر قدرمطلق مبلغ بانکی باشد. هر سند باید به همین حساب،
                    ارز، جهت و تاریخ محلی تعلق داشته باشد. دقت ارز:{' '}
                    {currencyPrecision} رقم اعشار.
                </p>
                {form.data.allocations.map((allocation, index) => (
                    <div
                        key={index}
                        className="grid gap-2 rounded-lg bg-muted/30 p-2 sm:grid-cols-[minmax(10rem,1fr)_10rem_auto]"
                    >
                        <label className="space-y-1">
                            <span className="block text-xs text-muted-foreground">
                                شناسه سند دفترکل
                            </span>
                            <input
                                required
                                inputMode="numeric"
                                value={allocation.ledger_entry_id}
                                onChange={(event) =>
                                    updateAllocation(
                                        index,
                                        'ledger_entry_id',
                                        event.target.value,
                                    )
                                }
                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                placeholder="مثلاً 125"
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="block text-xs text-muted-foreground">
                                مبلغ تخصیص ({currency})
                            </span>
                            <input
                                required
                                type="number"
                                min={currencyPrecision === 0 ? '1' : amountStep}
                                step={amountStep}
                                value={allocation.amount}
                                onChange={(event) =>
                                    updateAllocation(
                                        index,
                                        'amount',
                                        event.target.value,
                                    )
                                }
                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            />
                        </label>
                        {form.data.allocations.length > 2 ? (
                            <button
                                type="button"
                                onClick={() =>
                                    form.setData(
                                        'allocations',
                                        form.data.allocations.filter(
                                            (_, rowIndex) => rowIndex !== index,
                                        ),
                                    )
                                }
                                className="self-end rounded-md border px-3 py-2 text-xs"
                            >
                                حذف ردیف
                            </button>
                        ) : null}
                    </div>
                ))}
                <div className="grid gap-2 rounded-lg bg-muted/40 p-3 text-xs sm:grid-cols-3">
                    <p>
                        جمع تخصیص‌ها:{' '}
                        <strong className="tabular-nums">
                            {formatUnits(allocatedUnits)} {currency}
                        </strong>
                    </p>
                    <p>
                        مانده تخصیص:{' '}
                        <strong className="tabular-nums">
                            {formatUnits(remainingUnits)} {currency}
                        </strong>
                    </p>
                    <p>
                        {exactAllocation
                            ? 'مبالغ دقیقاً با تراکنش بانکی برابر است.'
                            : 'شناسه‌های یکتا و جمع دقیق تخصیص‌ها الزامی است.'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        disabled={form.data.allocations.length >= 20}
                        onClick={() =>
                            form.setData('allocations', [
                                ...form.data.allocations,
                                { ledger_entry_id: '', amount: '' },
                            ])
                        }
                        className="rounded-md border px-3 py-2 text-xs disabled:opacity-50"
                    >
                        افزودن سند
                    </button>
                    <button
                        type="submit"
                        disabled={busy || form.processing || !exactAllocation}
                        className="rounded-md bg-primary px-3 py-2 text-xs text-primary-foreground disabled:opacity-50"
                    >
                        {form.processing
                            ? 'در حال تخصیص…'
                            : 'ثبت تخصیص‌های بانکی'}
                    </button>
                </div>
                {form.errors.allocations ? (
                    <p className="text-xs text-destructive">
                        {form.errors.allocations}
                    </p>
                ) : null}
                {Object.entries(form.errors)
                    .filter(([field]) => field.startsWith('allocations.'))
                    .map(([field, message]) => (
                        <p key={field} className="text-xs text-destructive">
                            {message}
                        </p>
                    ))}
            </form>
        </details>
    );
}
