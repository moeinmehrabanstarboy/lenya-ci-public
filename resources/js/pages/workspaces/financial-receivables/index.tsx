import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { MoneyInput } from '@/components/ui/money-input';

type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type Payment = {
    id: number;
    amount: string;
    currency: string;
    receivedAt: string;
    note: string | null;
    journalEntryId: number;
};
type Receivable = {
    id: number;
    number: string;
    customer: string;
    saleOrderId: number;
    issueDate: string;
    dueDate: string;
    currency: string;
    exchangeRate: string | null;
    total: string;
    baseTotal: string;
    received: string;
    remaining: string;
    status: string;
    journalEntryId: number | null;
    payments: Payment[];
};
type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    policy: {
        currency: string;
        timezone: string;
        currencyPrecision: number;
        roundingMode: string;
    };
    receivables: Receivable[];
    accounts: Account[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};
const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'receive-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const labels: Record<string, string> = {
    open: 'باز',
    partially_paid: 'پرداخت جزئی',
    paid: 'تسویه‌شده',
};

export default function FinancialReceivablesPage() {
    const props = usePage().props as unknown as Props;
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [accounts, setAccounts] = useState<Record<number, string>>({});
    const [rates, setRates] = useState<Record<number, string>>({});
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState<number | null>(null);
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const errors = Object.values(props.errors ?? {}).filter(Boolean);

    function receive(item: Receivable) {
        const accountId = accounts[item.id] ?? '';
        const amount = amounts[item.id] ?? item.remaining;
        if (!accountId || !amount || busy !== null) {
            setNotice('مبلغ و حساب دریافت را انتخاب کنید.');
            return;
        }
        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-receivables/' +
                item.id +
                '/payments',
            {
                amount,
                financial_account_id: accountId,
                exchange_rate:
                    rates[item.id] ??
                    (item.currency === props.policy.currency ? '1' : ''),
                note: notes[item.id] ?? '',
                idempotency_key: key(),
            },
            {
                preserveScroll: true,
                onSuccess: () => setNotice('دریافت و سند تسویه ثبت شد.'),
                onError: () =>
                    setNotice(
                        'ثبت دریافت انجام نشد؛ مبلغ، ارز و حساب را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    return (
        <>
            <Head title={'حساب‌های دریافتنی ـ ' + props.workspace.name} />
            <main
                dir="rtl"
                className="financial-command-page financial-command-page--receivables mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header className="space-y-2">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/ledger'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به دفترکل
                    </Link>
                    <h1 className="text-2xl font-bold">حساب‌های دریافتنی</h1>
                    <p className="text-sm text-muted-foreground">
                        {props.workspace.name} · ثبت دریافت‌های مشتری و پیگیری
                        مانده مطالبات
                    </p>
                </header>
                {!props.canManage ? (
                    <p className="finance-permission-notice" role="status">
                        مشاهده مطالبات فعال است؛ برای ثبت دریافت، مجوز مدیریت
                        مالی و دسترسی نوشتن این فضای کاری لازم است.
                    </p>
                ) : props.accounts.length === 0 ? (
                    <div className="finance-prerequisite-notice" role="status">
                        <div>
                            <p className="font-semibold">
                                حساب فعالی برای ثبت دریافت وجود ندارد.
                            </p>
                            <p className="mt-1 text-sm">
                                ابتدا حساب بانکی یا صندوق را در همین فضای کاری
                                ایجاد کنید.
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
                {errors.map((error, index) => (
                    <p
                        role="alert"
                        key={index}
                        className="text-sm text-destructive"
                    >
                        {error}
                    </p>
                ))}
                <section className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            تعداد مطالبات
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {props.receivables.length}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            ارز مبنا
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {props.policy.currency}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            منطقه زمانی
                        </p>
                        <p className="mt-1 text-sm font-medium">
                            {props.policy.timezone}
                        </p>
                    </div>
                </section>
                <section className="space-y-4">
                    {props.receivables.length === 0 && (
                        <div className="rounded-xl border border-dashed p-8 text-center">
                            <p className="font-semibold">
                                مطالبه‌ای برای نمایش وجود ندارد.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                مطالبات پس از ثبت و نهایی‌شدن فروش اعتباری ایجاد
                                می‌شوند.
                            </p>
                            <Link
                                className="mt-4 inline-flex h-10 items-center rounded-lg border px-4 text-sm font-semibold hover:bg-muted"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/operations/sales'
                                }
                            >
                                رفتن به بخش فروش
                            </Link>
                        </div>
                    )}
                    {props.receivables.map((item) => (
                        <article
                            key={item.id}
                            className="space-y-4 rounded-xl border p-4 md:p-5"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="font-semibold">
                                        {item.number} · {item.customer}
                                    </h2>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        فروش #{item.saleOrderId} · سررسید{' '}
                                        {formatPersianDate(item.dueDate)}
                                    </p>
                                </div>
                                <span className="rounded-full border px-3 py-1 text-xs">
                                    {labels[item.status] ?? item.status}
                                </span>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        مبلغ کل
                                    </p>
                                    <p className="font-semibold tabular-nums">
                                        {item.total} {item.currency}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        دریافت‌شده
                                    </p>
                                    <p className="font-semibold tabular-nums">
                                        {item.received} {item.currency}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        مانده
                                    </p>
                                    <p className="font-semibold tabular-nums">
                                        {item.remaining} {item.currency}
                                    </p>
                                </div>
                            </div>
                            {props.canManage && item.status !== 'paid' && (
                                <div className="grid gap-3 rounded-lg bg-muted/40 p-3 md:grid-cols-2">
                                    <label className="space-y-1 text-sm">
                                        مبلغ دریافت
                                        <MoneyInput
                                            value={
                                                amounts[item.id] ??
                                                item.remaining
                                            }
                                            onValueChange={(value) =>
                                                setAmounts((current) => ({
                                                    ...current,
                                                    [item.id]: value,
                                                }))
                                            }
                                            currency={item.currency}
                                            min="0.0001"
                                            max={item.remaining}
                                            density="compact"
                                        />
                                    </label>
                                    <label className="space-y-1 text-sm">
                                        حساب مقصد
                                        <select
                                            className="h-10 w-full rounded-md border bg-background px-3"
                                            value={accounts[item.id] ?? ''}
                                            onChange={(e) =>
                                                setAccounts((v) => ({
                                                    ...v,
                                                    [item.id]: e.target.value,
                                                }))
                                            }
                                        >
                                            <option value="">
                                                انتخاب حساب
                                            </option>
                                            {props.accounts
                                                .filter(
                                                    (a) =>
                                                        a.currency ===
                                                            item.currency ||
                                                        a.currency ===
                                                            props.policy
                                                                .currency,
                                                )
                                                .map((a) => (
                                                    <option
                                                        key={a.id}
                                                        value={a.id}
                                                    >
                                                        {a.name} · {a.currency}
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                    {item.currency !==
                                        props.policy.currency && (
                                        <label className="space-y-1 text-sm">
                                            نرخ تبدیل به {props.policy.currency}
                                            <input
                                                required
                                                className="h-10 w-full rounded-md border bg-background px-3"
                                                inputMode="decimal"
                                                value={rates[item.id] ?? ''}
                                                onChange={(e) =>
                                                    setRates((v) => ({
                                                        ...v,
                                                        [item.id]:
                                                            e.target.value,
                                                    }))
                                                }
                                            />
                                        </label>
                                    )}
                                    <label className="space-y-1 text-sm">
                                        یادداشت
                                        <input
                                            className="h-10 w-full rounded-md border bg-background px-3"
                                            value={notes[item.id] ?? ''}
                                            onChange={(e) =>
                                                setNotes((v) => ({
                                                    ...v,
                                                    [item.id]: e.target.value,
                                                }))
                                            }
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        disabled={busy !== null}
                                        onClick={() => receive(item)}
                                        className="h-10 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                    >
                                        {busy === item.id
                                            ? 'در حال ثبت…'
                                            : 'ثبت دریافت'}
                                    </button>
                                </div>
                            )}
                            {item.payments.length > 0 && (
                                <details className="text-sm">
                                    <summary className="cursor-pointer font-medium">
                                        تاریخچه دریافت‌ها ({item.payments.length}
                                        )
                                    </summary>
                                    <ul className="mt-2 space-y-2">
                                        {item.payments.map((payment) => (
                                            <li
                                                key={payment.id}
                                                className="flex flex-wrap justify-between gap-2 border-t pt-2"
                                            >
                                                <span>
                                                    {formatPersianDateTime(
                                                        payment.receivedAt,
                                                        props.policy.timezone,
                                                    )}{' '}
                                                    ·{' '}
                                                    {payment.note ??
                                                        'بدون یادداشت'}
                                                </span>
                                                <span className="tabular-nums">
                                                    {payment.amount}{' '}
                                                    {payment.currency}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </article>
                    ))}
                </section>
            </main>
        </>
    );
}
