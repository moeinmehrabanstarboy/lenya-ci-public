import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { MoneyInput } from '@/components/ui/money-input';
import { formatPersianDate } from '@/lib/persian-calendar';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type Account = { id: number; code: string; name: string; account_type: string };
type Item = {
    id: number;
    kind: 'asset' | 'liability';
    name: string;
    reference: string | null;
    amount: string;
    currency: string;
    effective_date: string;
    status: string;
    journal_entry_id: number;
    account_code: string;
    account_name: string;
};
type Props = {
    workspace: { id: number; name: string; currency: string; timezone: string };
    canManage: boolean;
    accounts: Account[];
    items: Item[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};
const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'balance-' + Date.now() + '-' + Math.random().toString(36).slice(2);

export default function FinancialBalancesPage() {
    const props = usePage().props as unknown as Props;
    const form = useForm({
        kind: 'asset' as 'asset' | 'liability',
        name: '',
        reference: '',
        account_id: '',
        counter_chart_account_id: '',
        amount: '',
        effective_date: new Date().toLocaleDateString('en-CA', {
            timeZone: props.workspace.timezone,
        }),
        idempotency_key: key(),
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/workspaces/' + props.workspace.id + '/financial-balances', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('name', 'reference', 'amount');
                form.setData('idempotency_key', key());
            },
        });
    }
    return (
        <>
            <Head title={'دارایی‌ها و بدهی‌ها ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--balances mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header className="space-y-2">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/ledger'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به دفترکل
                    </Link>
                    <h1 className="text-2xl font-bold">
                        دارایی‌های غیرنقدی و بدهی‌ها
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        ثبت مانده افتتاحیه همراه با سند دوطرفه در دفترکل{' '}
                        {props.workspace.currency}
                    </p>
                </header>
                {!props.canManage && (
                    <p className="finance-permission-notice" role="status">
                        مانده‌های ثبت‌شده قابل مشاهده‌اند؛ برای ثبت دارایی، بدهی یا
                        سند افتتاحیه، مجوز مدیریت مالی لازم است.
                    </p>
                )}
                {props.flash?.success && (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {props.flash.success}
                    </p>
                )}
                {Object.values(form.errors)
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
                        className="financial-opening-balance-card"
                        title="ثبت مانده افتتاحیه"
                        description="مانده افتتاحیه حساب را با ارز و شعبه صحیح ثبت کنید."
                    >
                        <form
                            onSubmit={submit}
                            className="grid gap-3 md:grid-cols-2"
                        >
                            <label className="space-y-1 text-sm">
                                نوع مانده
                                <select
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={form.data.kind}
                                    onChange={(e) =>
                                        form.setData(
                                            'kind',
                                            e.target.value as
                                                | 'asset'
                                                | 'liability',
                                        )
                                    }
                                >
                                    <option value="asset">
                                        دارایی غیرنقدی
                                    </option>
                                    <option value="liability">بدهی</option>
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                نام
                                <input
                                    required
                                    maxLength={180}
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                حساب سرفصل
                                <select
                                    required
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={form.data.account_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'account_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب حساب</option>
                                    {props.accounts
                                        .filter(
                                            (a) =>
                                                a.account_type ===
                                                form.data.kind,
                                        )
                                        .map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.code} · {a.name}
                                            </option>
                                        ))}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                حساب مقابل افتتاحیه
                                <select
                                    required
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={form.data.counter_chart_account_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'counter_chart_account_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب حساب مقابل</option>
                                    {props.accounts
                                        .filter(
                                            (a) =>
                                                a.id.toString() !==
                                                form.data.account_id,
                                        )
                                        .map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.code} · {a.name}
                                            </option>
                                        ))}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                مبلغ
                                <MoneyInput
                                    required
                                    value={form.data.amount}
                                    onValueChange={(value) =>
                                        form.setData('amount', value)
                                    }
                                    currency={props.workspace.currency}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                تاریخ مؤثر ({props.workspace.timezone})
                                <PersianDateInput
                                    required
                                    type="date"
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={form.data.effective_date}
                                    onChange={(e) =>
                                        form.setData(
                                            'effective_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                مرجع
                                <input
                                    maxLength={100}
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                    value={form.data.reference}
                                    onChange={(e) =>
                                        form.setData(
                                            'reference',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <button
                                disabled={form.processing}
                                className="self-end rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'در حال ثبت…'
                                    : 'ثبت دارایی / بدهی'}
                            </button>
                        </form>
                    </BusinessTaskSection>
                )}
                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">سوابق ثبت‌شده</h2>
                    {props.items.length === 0 && (
                        <p className="rounded-xl border p-6 text-center text-muted-foreground">
                            هنوز دارایی یا بدهی ثبت نشده است.
                        </p>
                    )}
                    {props.items.map((item) => (
                        <article
                            key={item.id}
                            className="flex flex-wrap justify-between gap-3 rounded-xl border p-4"
                        >
                            <div>
                                <p className="font-semibold">
                                    {item.name} ·{' '}
                                    {item.kind === 'asset' ? 'دارایی' : 'بدهی'}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {item.account_code} · {item.account_name} ·{' '}
                                    {formatPersianDate(item.effective_date)}
                                </p>
                                {item.reference && (
                                    <p className="text-xs text-muted-foreground">
                                        {item.reference}
                                    </p>
                                )}
                            </div>
                            <div className="text-left">
                                <p className="font-semibold tabular-nums">
                                    {item.amount} {item.currency}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    سند #{item.journal_entry_id}
                                </p>
                            </div>
                        </article>
                    ))}
                </section>
            </div>
        </>
    );
}
