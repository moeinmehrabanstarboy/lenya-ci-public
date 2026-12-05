import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type Account = { id: number; name: string; currency: string; is_active: boolean };
type Transaction = {
    id: number;
    accountId: number;
    accountName: string;
    date: string;
    amount: string;
    currency: string;
    description: string | null;
    reference: string | null;
    status: string;
    matchedEntryId: number | null;
    matchedChequeNumber: string | null;
    matchedChequeAllocationCount: number | null;
    matchedAllocationCount: number;
    chequeMatchable: boolean;
};
type Paginator = { data: Transaction[]; links: { url: string | null; label: string; active: boolean }[]; current_page: number; last_page: number };
type Props = { workspace: { id: number; name: string }; canManage: boolean; accounts: Account[]; transactions: Paginator; filters: { account_id: string | number; status: string }; errors?: Record<string, string>; flash?: { success?: string } };

export default function BankReconciliationPage() {
    const props = usePage().props as unknown as Props;
    const upload = useForm<{ financial_account_id: string; file: File | null }>({ financial_account_id: '', file: null });
    const [entryIds, setEntryIds] = useState<Record<number, string>>({});
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const [busy, setBusy] = useState<number | null>(null);

    function importFile(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        upload.post('/workspaces/' + props.workspace.id + '/bank-reconciliation/import', {
            forceFormData: true, preserveScroll: true,
            onSuccess: () => { setNotice('فایل بانکی وارد شد.'); upload.reset('file'); },
            onError: () => setNotice('ورود فایل انجام نشد؛ قالب CSV و حساب بانکی را بررسی کنید.'),
        });
    }
    function match(item: Transaction) {
        const entryId = entryIds[item.id];
        if (!entryId || busy !== null) { setNotice('شناسه ثبت دفترکل را وارد کنید.'); return; }
        setBusy(item.id);
        router.post('/workspaces/' + props.workspace.id + '/bank-reconciliation/' + item.id + '/match', { ledger_entry_id: entryId }, {
            preserveScroll: true, onSuccess: () => setNotice('تراکنش بانکی تطبیق داده شد.'),
            onError: () => setNotice('تطبیق انجام نشد؛ حساب، مبلغ، جهت و تاریخ باید دقیقاً یکسان باشند.'),
            onFinish: () => setBusy(null),
        });
    }

    function matchCheque(item: Transaction) {
        if (!item.chequeMatchable || busy !== null) { return; }
        setBusy(item.id);
        router.post('/workspaces/' + props.workspace.id + '/bank-reconciliation/' + item.id + '/match-cheque', {}, {
            preserveScroll: true,
            onSuccess: () => setNotice('تراکنش بانکی با پرداخت چک تطبیق داده شد.'),
            onError: () => setNotice('تطبیق خودکار چک انجام نشد؛ مرجع، حساب، مبلغ، ارز و تاریخ پرداخت را بررسی کنید.'),
            onFinish: () => setBusy(null),
        });
    }

    return (
        <>
            <Head title={'تطبیق بانکی ـ ' + props.workspace.name} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="space-y-2"><Link href={'/workspaces/' + props.workspace.id + '/ledger'} className="text-sm text-muted-foreground hover:underline">بازگشت به دفترکل</Link><h1 className="text-2xl font-bold">تطبیق بانکی و ورود تراکنش‌ها</h1><p className="text-sm text-muted-foreground">فایل CSV را با ستون‌های date, amount, currency و در صورت نیاز description, reference وارد کنید.</p></header>
                {notice && <p role="status" className="rounded-lg border p-3 text-sm">{notice}</p>}
                {Object.values(props.errors ?? {}).filter(Boolean).map((error, index) => <p role="alert" key={index} className="text-sm text-destructive">{error}</p>)}
                {props.canManage && (
                <form onSubmit={importFile} className="grid gap-3 rounded-xl border p-4 md:grid-cols-3">
                    <label className="space-y-1 text-sm">حساب بانکی<select required className="h-10 w-full rounded-md border bg-background px-3" value={upload.data.financial_account_id} onChange={(e) => upload.setData('financial_account_id', e.target.value)}><option value="">انتخاب حساب</option>{props.accounts.filter((a) => a.is_active).map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}</select></label>
                    <label className="space-y-1 text-sm">فایل CSV<input required type="file" accept=".csv,.txt,text/csv,text/plain" className="block h-10 w-full rounded-md border bg-background p-2 text-sm" onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)} /></label>
                    <button disabled={upload.processing || !upload.data.file || !upload.data.financial_account_id} className="self-end rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50">{upload.processing ? 'در حال ورود…' : 'ورود تراکنش‌ها'}</button>
                </form>
                )}
                <form onSubmit={(e) => { e.preventDefault(); router.get('/workspaces/' + props.workspace.id + '/bank-reconciliation', { account_id: props.filters.account_id, status: props.filters.status }, { preserveScroll: true }); }} className="flex flex-wrap gap-3 rounded-xl border p-4">
                    <select className="h-10 rounded-md border bg-background px-3" value={String(props.filters.account_id ?? '')} onChange={(e) => router.get('/workspaces/' + props.workspace.id + '/bank-reconciliation', { account_id: e.target.value, status: props.filters.status }, { preserveScroll: true })}><option value="">همه حساب‌ها</option>{props.accounts.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select>
                    <select className="h-10 rounded-md border bg-background px-3" value={props.filters.status} onChange={(e) => router.get('/workspaces/' + props.workspace.id + '/bank-reconciliation', { account_id: props.filters.account_id, status: e.target.value }, { preserveScroll: true })}><option value="">همه وضعیت‌ها</option><option value="unmatched">تطبیق‌نیافته</option><option value="matched">تطبیق‌شده</option><option value="ignored">نادیده‌گرفته‌شده</option></select>
                </form>
                <section className="space-y-3">
                    {props.transactions.data.length === 0 && <div className="rounded-xl border p-8 text-center text-muted-foreground">تراکنشی برای نمایش وجود ندارد.</div>}
                    {props.transactions.data.map((item) => <article key={item.id} className="flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-center md:justify-between">
                        <div><p className="font-semibold">{item.accountName} · <span className="tabular-nums">{item.amount} {item.currency}</span></p><p className="text-sm text-muted-foreground">{item.date} · {item.description ?? 'بدون شرح'} · {item.reference ?? 'بدون مرجع'}</p><p className="text-xs text-muted-foreground">{item.status === 'matched' ? (item.matchedChequeNumber ? 'تطبیق‌شده با چک ' + item.matchedChequeNumber + (item.matchedChequeAllocationCount && item.matchedChequeAllocationCount > 1 ? ' · ' + item.matchedChequeAllocationCount + ' تخصیص' : '') : item.matchedAllocationCount > 0 ? 'تطبیق‌شده با ' + item.matchedAllocationCount + ' سند دفترکل' : 'تطبیق‌شده با سند #' + (item.matchedEntryId ?? '—')) : item.status === 'ignored' ? 'نادیده‌گرفته‌شده' : 'در انتظار تطبیق'}</p></div>
                        {props.canManage && item.status === 'unmatched' && <div className="flex flex-wrap gap-2">
                            {item.chequeMatchable && <button disabled={busy !== null} onClick={() => matchCheque(item)} className="rounded-md border px-3 text-sm disabled:opacity-50">{busy === item.id ? '…' : 'تطبیق با چک'}</button>}
                            <input aria-label="شناسه ثبت دفترکل" inputMode="numeric" placeholder="شناسه سند دفترکل" className="h-10 w-40 rounded-md border bg-background px-3 text-sm" value={entryIds[item.id] ?? ''} onChange={(e) => setEntryIds((v) => ({ ...v, [item.id]: e.target.value }))} />
                            <button disabled={busy !== null} onClick={() => match(item)} className="rounded-md border px-3 text-sm disabled:opacity-50">{busy === item.id ? '…' : 'تطبیق دفترکل'}</button>
                            <BankMultiAllocationForm
                                workspaceId={props.workspace.id}
                                transactionId={item.id}
                                amount={item.amount}
                                currency={item.currency}
                                busy={busy !== null}
                                onStarted={() => setBusy(item.id)}
                                onFinished={() => setBusy(null)}
                                onNotice={setNotice}
                            />
                        </div>}
                    </article>)}
                </section>
                <nav aria-label="صفحه‌بندی" className="flex flex-wrap gap-2">{props.transactions.links.map((link, index) => <button key={index} disabled={!link.url} onClick={() => link.url && router.visit(link.url, { preserveScroll: true })} className={'rounded-md border px-3 py-2 text-sm ' + (link.active ? 'bg-muted font-semibold' : '')}>{link.label.replace(/<[^>]*>/g, '').replaceAll('&laquo;', '«').replaceAll('&raquo;', '»')}</button>)}</nav>
            </main>
        </>
    );
}

function BankMultiAllocationForm({
    workspaceId,
    transactionId,
    amount,
    currency,
    busy,
    onStarted,
    onFinished,
    onNotice,
}: {
    workspaceId: number;
    transactionId: number;
    amount: string;
    currency: string;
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

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.data.allocations.some((allocation) => !allocation.ledger_entry_id || !allocation.amount)) {
            onNotice('شناسه دفترکل و مبلغ تمام ردیف‌ها را تکمیل کنید.');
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
                onError: () => onNotice('تخصیص انجام نشد؛ شناسه‌ها، شعبه، جهت، تاریخ و جمع دقیق مبالغ را بررسی کنید.'),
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
                    مبلغ تراکنش: {amount} {currency}. جمع مبالغ تخصیص باید دقیقاً برابر قدرمطلق مبلغ بانکی باشد.
                    هر سند باید به همین حساب، ارز، جهت و تاریخ محلی تعلق داشته باشد.
                </p>
                {form.data.allocations.map((allocation, index) => (
                    <div
                        key={index}
                        className="grid gap-2 rounded-lg bg-muted/30 p-2 sm:grid-cols-[minmax(10rem,1fr)_10rem_auto]"
                    >
                        <label className="space-y-1">
                            <span className="block text-xs text-muted-foreground">شناسه سند دفترکل</span>
                            <input
                                required
                                inputMode="numeric"
                                value={allocation.ledger_entry_id}
                                onChange={(event) => updateAllocation(index, 'ledger_entry_id', event.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                placeholder="مثلاً 125"
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="block text-xs text-muted-foreground">مبلغ تخصیص ({currency})</span>
                            <input
                                required
                                type="number"
                                min="0.0001"
                                step="0.0001"
                                value={allocation.amount}
                                onChange={(event) => updateAllocation(index, 'amount', event.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            />
                        </label>
                        {form.data.allocations.length > 2 ? (
                            <button
                                type="button"
                                onClick={() => form.setData('allocations', form.data.allocations.filter((_, rowIndex) => rowIndex !== index))}
                                className="self-end rounded-md border px-3 py-2 text-xs"
                            >
                                حذف ردیف
                            </button>
                        ) : null}
                    </div>
                ))}
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        disabled={form.data.allocations.length >= 20}
                        onClick={() => form.setData('allocations', [...form.data.allocations, { ledger_entry_id: '', amount: '' }])}
                        className="rounded-md border px-3 py-2 text-xs disabled:opacity-50"
                    >
                        افزودن سند
                    </button>
                    <button
                        type="submit"
                        disabled={busy || form.processing}
                        className="rounded-md bg-primary px-3 py-2 text-xs text-primary-foreground disabled:opacity-50"
                    >
                        {form.processing ? 'در حال تخصیص…' : 'ثبت تخصیص‌های بانکی'}
                    </button>
                </div>
                {form.errors.allocations ? (
                    <p className="text-xs text-destructive">{form.errors.allocations}</p>
                ) : null}
                {Object.entries(form.errors)
                    .filter(([field]) => field.startsWith('allocations.'))
                    .map(([field, message]) => (
                        <p key={field} className="text-xs text-destructive">{message}</p>
                    ))}
            </form>
        </details>
    );
}

