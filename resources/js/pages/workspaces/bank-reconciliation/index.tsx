import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';

type BankImport = {
    id: number;
    fileName: string;
    accountName: string;
    rows: number;
    imported: number;
    duplicates: number;
    importedAt: string;
    importedBy: string | null;
};
type Account = {
    id: number;
    name: string;
    currency: string;
    is_active: boolean;
};
type BankCandidateSuggestion = {
    ledgerEntryId: number;
    amount: string;
    difference: string;
    description: string | null;
    occurredAt: string;
};
type BankAllocationReversal = {
    allocationId: number;
    ledgerEntryId: number;
    amount: string;
    reason: string;
    reversedAt: string;
    reversedBy: string | null;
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
    reversedAllocations: BankAllocationReversal[];
    lastIgnoredBy: number | null;
    lastIgnoredAt: string | null;
    lastIgnoreReason: string | null;
    chequeMatchable: boolean;
    chequeMatchAmbiguous: boolean;
    candidateSuggestions: BankCandidateSuggestion[];
};
type Paginator = {
    data: Transaction[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
};
type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    policy: { timezone: string };
    accounts: Account[];
    imports: BankImport[];
    transactions: Paginator;
    filters: { account_id: string | number; status: string };
    errors?: Record<string, string>;
    flash?: { success?: string };
};

export default function BankReconciliationPage() {
    const props = usePage().props as unknown as Props;
    const upload = useForm<{ financial_account_id: string; file: File | null }>(
        { financial_account_id: '', file: null },
    );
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

    function unmatch(item: Transaction) {
        if (
            busy !== null ||
            (item.matchedEntryId === null && item.matchedAllocationCount === 0)
        ) {
            return;
        }

        const reason =
            window
                .prompt(
                    'دلیل بازگشایی تطبیق بانکی را وارد کنید (حداقل ۵ نویسه):',
                )
                ?.trim() ?? '';
        if (reason.length < 5 || reason.length > 500) {
            setNotice(
                'بازگشایی تطبیق انجام نشد؛ دلیل باید بین ۵ تا ۵۰۰ نویسه باشد.',
            );
            return;
        }

        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/bank-reconciliation/' +
                item.id +
                '/unmatch',
            { reason },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        'تطبیق بانکی بازگشایی شد؛ تراکنش به صف بررسی بازگشت.',
                    ),
                onError: () =>
                    setNotice(
                        'بازگشایی مجاز نیست؛ ممکن است تطبیق به تسویه چک وابسته باشد یا مجوز کافی نداشته باشید.',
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
            <main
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
                    <form
                        onSubmit={importFile}
                        className="grid gap-3 rounded-xl border p-4 md:grid-cols-3"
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
                )}
                {props.imports.length > 0 && (
                    <section
                        className="space-y-3"
                        aria-labelledby="bank-import-history-title"
                    >
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <h2
                                    id="bank-import-history-title"
                                    className="text-base font-semibold"
                                >
                                    تاریخچه ورود صورت‌حساب‌ها
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    ۵۰ فایل اخیر در حساب‌های بانکی قابل دسترس این
                                    فضای کاری
                                </p>
                            </div>
                            <span className="rounded-full border px-3 py-1 text-xs tabular-nums">
                                {props.imports.length} ورود
                            </span>
                        </div>
                        <div className="grid gap-3 xl:grid-cols-2">
                            {props.imports.map((item) => (
                                <article
                                    key={item.id}
                                    className="space-y-2 rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <h3 className="font-medium break-all">
                                                {item.fileName}
                                            </h3>
                                            <p className="text-xs text-muted-foreground">
                                                {item.accountName} ·{' '}
                                                {item.importedAt}
                                            </p>
                                        </div>
                                        <span className="rounded-md bg-muted px-2 py-1 text-xs">
                                            ورود #{item.id}
                                        </span>
                                    </div>
                                    <dl className="grid grid-cols-3 gap-2 text-sm">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                کل ردیف‌ها
                                            </dt>
                                            <dd className="mt-1 font-semibold tabular-nums">
                                                {item.rows}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                واردشده
                                            </dt>
                                            <dd className="mt-1 font-semibold tabular-nums">
                                                {item.imported}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                تکراری
                                            </dt>
                                            <dd className="mt-1 font-semibold tabular-nums">
                                                {item.duplicates}
                                            </dd>
                                        </div>
                                    </dl>
                                    {item.importedBy && (
                                        <p className="text-xs text-muted-foreground">
                                            ثبت‌کننده: {item.importedBy}
                                        </p>
                                    )}
                                </article>
                            ))}
                        </div>
                    </section>
                )}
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
                                {item.status === 'unmatched' &&
                                item.candidateSuggestions.length > 0 ? (
                                    <div className="mt-2 rounded-lg border border-dashed p-3 text-xs">
                                        <p className="font-semibold">
                                            پیشنهادهای احتمالی دفترکل — فقط برای
                                            بررسی
                                        </p>
                                        <ul className="mt-2 space-y-1">
                                            {item.candidateSuggestions.map(
                                                (candidate) => (
                                                    <li
                                                        key={
                                                            candidate.ledgerEntryId
                                                        }
                                                        className="flex flex-wrap gap-x-2"
                                                    >
                                                        <span>
                                                            سند #
                                                            {
                                                                candidate.ledgerEntryId
                                                            }
                                                        </span>
                                                        <span>
                                                            مبلغ{' '}
                                                            {candidate.amount}{' '}
                                                            {item.currency}
                                                        </span>
                                                        <span>
                                                            اختلاف{' '}
                                                            {
                                                                candidate.difference
                                                            }{' '}
                                                            {item.currency}
                                                        </span>
                                                        {candidate.description ? (
                                                            <span>
                                                                ·{' '}
                                                                {
                                                                    candidate.description
                                                                }
                                                            </span>
                                                        ) : null}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                        <p className="mt-2 text-muted-foreground">
                                            پیشنهاد نزدیک خودکار ثبت نمی‌شود.
                                            برای نهایی‌سازی، سهم این گردش و هر
                                            سند کارمزد یا اختلاف را در فرم تخصیص
                                            وارد کنید تا جمع مبالغ دقیقاً با گردش
                                            بانکی برابر شود.
                                        </p>
                                    </div>
                                ) : null}
                                {item.reversedAllocations.length > 0 && (
                                    <details className="mt-2 rounded-lg border border-dashed p-3 text-xs">
                                        <summary className="cursor-pointer font-semibold">
                                            تاریخچه بازگشایی تخصیص‌ها (
                                            {item.reversedAllocations.length})
                                        </summary>
                                        <ul className="mt-2 space-y-2">
                                            {item.reversedAllocations.map(
                                                (reversal) => (
                                                    <li
                                                        key={
                                                            reversal.allocationId
                                                        }
                                                        className="space-y-1 rounded-md bg-muted/40 p-2"
                                                    >
                                                        <div className="flex flex-wrap justify-between gap-2">
                                                            <span className="font-medium tabular-nums">
                                                                تخصیص #
                                                                {
                                                                    reversal.allocationId
                                                                }{' '}
                                                                · سند دفترکل #
                                                                {
                                                                    reversal.ledgerEntryId
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    reversal.amount
                                                                }{' '}
                                                                {item.currency}
                                                            </span>
                                                            <span className="text-muted-foreground">
                                                                {formatPersianDateTime(
                                                                    reversal.reversedAt,
                                                                    props.policy
                                                                        .timezone,
                                                                )}
                                                            </span>
                                                        </div>
                                                        <p className="text-muted-foreground">
                                                            دلیل:{' '}
                                                            {reversal.reason}
                                                        </p>
                                                        {reversal.reversedBy && (
                                                            <p className="text-muted-foreground">
                                                                ثبت‌کننده:{' '}
                                                                {
                                                                    reversal.reversedBy
                                                                }
                                                            </p>
                                                        )}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </details>
                                )}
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
                            {props.canManage &&
                            item.status === 'matched' &&
                            (item.matchedEntryId !== null ||
                                item.matchedAllocationCount > 0) &&
                            item.matchedChequeNumber === null &&
                            (item.matchedChequeAllocationCount ?? 0) === 0 ? (
                                <button
                                    type="button"
                                    aria-label={
                                        'بازگشایی تطبیق تراکنش بانکی ' + item.id
                                    }
                                    disabled={busy !== null}
                                    onClick={() => unmatch(item)}
                                    className="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                                >
                                    {busy === item.id ? '…' : 'بازگشایی تطبیق'}
                                </button>
                            ) : null}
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
            </main>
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
        allocations: [{ ledger_entry_id: '', amount: '' }],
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
        form.data.allocations.length >= 1 &&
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
                    onNotice('تخصیص گردش بانکی به سند(های) دفترکل ثبت شد.');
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
                تخصیص یک یا چند گردش بانکی / سند دفترکل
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
                        {form.data.allocations.length > 1 ? (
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
