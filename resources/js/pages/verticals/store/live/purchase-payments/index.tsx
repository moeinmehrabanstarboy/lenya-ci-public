import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useMemo, useState } from 'react';
import { ArrowRight, CreditCard, RefreshCw } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { MoneyInput } from '@/components/ui/money-input';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type Category = { id: number; name: string };
type Payment = {
    id: number;
    amount: string;
    currency: string;
    paidAt: string;
    note: string | null;
    ledgerEntryId: number;
    reversedAt: string | null;
    reversalJournalEntryId: number | null;
    reversalReason: string | null;
};
type PurchaseOrder = {
    id: number;
    number: string;
    status: string;
    totalAmount: string;
    paidAmount: string | null;
    remainingAmount: string | null;
    currency: string;
    supplierName: string | null;
    warehouseName: string;
    branchId: number | null;
    canRecordLedgerPayment: boolean;
    paymentBlockReason: string | null;
    payments: Payment[];
};
type Props = {
    workspace: { id: number; name: string };
    canPay: boolean;
    orders: PurchaseOrder[];
    financialAccounts: Account[];
    expenseCategories: Category[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'purchase-payment-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);
const amountLabel = (amount: string | null, currency: string) =>
    amount === null ? '—' : amount + ' ' + currency;

export default function StorePurchasePayments() {
    const page = usePage<{ locale?: string }>();
    const props = page.props as unknown as Props;
    const locale = normalizeLocale(page.props.locale);
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [accounts, setAccounts] = useState<Record<number, string>>({});
    const [categories, setCategories] = useState<Record<number, string>>({});
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState<number | null>(null);
    const [reversing, setReversing] = useState<number | null>(null);
    const [paymentKeys, setPaymentKeys] = useState<Record<number, string>>({});
    const [reversalKeys, setReversalKeys] = useState<Record<number, string>>(
        {},
    );
    const [reversalReasons, setReversalReasons] = useState<
        Record<number, string>
    >({});
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const [paymentErrors, setPaymentErrors] = useState<
        Record<number, Record<string, string>>
    >({});
    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const validationValues = useMemo(() => {
        const values: Record<string, unknown> = {};
        props.orders.forEach((order) => {
            const prefix = 'purchase-payment.' + order.id + '.';
            values[prefix + 'amount'] =
                amounts[order.id] ?? order.remainingAmount ?? '';
            values[prefix + 'financial_account_id'] = accounts[order.id] ?? '';
            values[prefix + 'category_id'] = categories[order.id] ?? '';
            values[prefix + 'note'] = notes[order.id] ?? '';
        });
        return values;
    }, [props.orders, amounts, accounts, categories, notes]);
    const validationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, unknown>> = {};
        props.orders.forEach((order) => {
            const prefix = 'purchase-payment.' + order.id + '.';
            schema[prefix + 'amount'] = {
                label: translate(locale, 'financialPayment.field.amount'),
                type: 'number',
                required: true,
                min: 0.0001,
                max: Number(order.remainingAmount ?? 0),
                decimalPlaces: 4,
            };
            schema[prefix + 'financial_account_id'] = {
                label: translate(locale, 'financialPayment.field.account'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[prefix + 'category_id'] = {
                label: 'دسته هزینه',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[prefix + 'note'] = {
                label: translate(locale, 'financialPayment.field.note'),
                maxLength: 255,
            };
        });
        return schema;
    }, [props.orders, locale]);
    const validation = useSmartFormValidation(
        validationValues,
        validationSchema,
        locale,
    );

    function fieldKey(order: PurchaseOrder, field: string): string {
        return 'purchase-payment.' + order.id + '.' + field;
    }

    function fieldError(
        order: PurchaseOrder,
        field: string,
    ): string | undefined {
        return (
            paymentErrors[order.id]?.[field] ??
            validation.errors[fieldKey(order, field)]
        );
    }

    function clearFieldError(order: PurchaseOrder, field: string): void {
        validation.clearFieldError(fieldKey(order, field));
        setPaymentErrors((current) => {
            if (!current[order.id]?.[field]) return current;
            const nextForOrder = { ...current[order.id] };
            delete nextForOrder[field];
            return { ...current, [order.id]: nextForOrder };
        });
    }

    function focusPaymentField(order: PurchaseOrder, field: string): void {
        window.requestAnimationFrame(() => {
            document
                .getElementById('purchase-payment-' + order.id + '-' + field)
                ?.focus();
        });
    }

    function pay(order: PurchaseOrder) {
        if (busy !== null) return;

        const fields = [
            'amount',
            'financial_account_id',
            'category_id',
            'note',
        ];
        const valid = fields
            .map((field) => validation.validateField(fieldKey(order, field)))
            .every(Boolean);

        if (!valid) {
            setNotice(translate(locale, 'forms.validation.summary'));
            const firstInvalid = fields.find((field) =>
                fieldError(order, field),
            );
            if (firstInvalid) focusPaymentField(order, firstInvalid);
            return;
        }

        const amount = amounts[order.id] ?? order.remainingAmount ?? '';
        const accountId = accounts[order.id] ?? '';
        const categoryId = categories[order.id] ?? '';

        if (
            !window.confirm(
                translate(locale, 'financialPayment.purchase.confirm', {
                    amount,
                    currency: order.currency,
                    order: order.number,
                }),
            )
        ) {
            return;
        }

        const idempotencyKey = paymentKeys[order.id] ?? requestKey();
        setPaymentKeys((current) => ({
            ...current,
            [order.id]: idempotencyKey,
        }));
        setBusy(order.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/store/purchases/' +
                order.id +
                '/payments',
            {
                amount,
                financial_account_id: Number(accountId),
                category_id: Number(categoryId),
                idempotency_key: idempotencyKey,
                note: notes[order.id] ?? '',
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPaymentKeys((current) => {
                        const next = { ...current };
                        delete next[order.id];
                        return next;
                    });
                    recordPlatformFeatureUse(
                        'store',
                        'store.purchase.payment.record',
                    );
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.purchase.result.saved',
                        ),
                    );
                    setPaymentErrors((current) => {
                        const next = { ...current };
                        delete next[order.id];
                        return next;
                    });
                    fields.forEach((field) =>
                        validation.clearFieldError(fieldKey(order, field)),
                    );
                },
                onError: (serverErrors) => {
                    setPaymentErrors((current) => ({
                        ...current,
                        [order.id]: serverErrors as Record<string, string>,
                    }));
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.purchase.result.failed',
                        ),
                    );
                    const firstInvalid = fields.find(
                        (field) =>
                            (serverErrors as Record<string, string>)[field],
                    );
                    if (firstInvalid) focusPaymentField(order, firstInvalid);
                },
                onFinish: () => setBusy(null),
            },
        );
    }

    function reverse(order: PurchaseOrder, payment: Payment) {
        const reason = (reversalReasons[payment.id] ?? '').trim();
        if (reason.length < 5 || reversing !== null) {
            setNotice('برای برگشت پرداخت، دلیل حداقل پنج نویسه‌ای وارد کنید.');
            return;
        }

        const idempotencyKey = reversalKeys[payment.id] ?? requestKey();
        setReversalKeys((current) => ({
            ...current,
            [payment.id]: idempotencyKey,
        }));
        setReversing(payment.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/store/purchases/' +
                order.id +
                '/payments/' +
                payment.id +
                '/reverse',
            {
                reason,
                idempotency_key: idempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('برگشت پرداخت در دفترکل ثبت شد.');
                    setReversalKeys((current) => {
                        const next = { ...current };
                        delete next[payment.id];
                        return next;
                    });
                },
                onError: () =>
                    setNotice(
                        'برگشت انجام نشد؛ وضعیت تطبیق بانکی، دوره مالی و خطاهای سرور را بررسی کنید.',
                    ),
                onFinish: () => setReversing(null),
            },
        );
    }

    return (
        <>
            <Head
                title={'پرداخت‌های خرید | ' + props.workspace.name + ' | لنیا'}
            />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--store-payments mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>پرداخت‌های خرید</>}
                                    description={<>{props.workspace.name} · ثبت پرداخت واقعی به
                                            تأمین‌کننده از حساب مالی انتخاب‌شده</>}
                                    backAction={<>
                <Link
                                            href={
                                                '/workspaces/' +
                                                props.workspace.id +
                                                '/store/purchases'
                                            }
                                            className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            <ArrowRight className="size-4" /> بازگشت به خریدها
                                        </Link>
                </>}
                                    dataTourTarget="purchase-payments-overview"
                                    actions={<>
                <div>
                                        
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="outline">دفترکل مشترک</Badge>
                                        </div>
                                        
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => router.reload()}
                                    >
                                        <RefreshCw className="size-4" /> تازه‌سازی
                                    </Button>
                </>}
                                ></PageContextHeader>

                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {notice}
                    </p>
                )}
                {errors.length > 0 && (
                    <div
                        role="alert"
                        className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                    >
                        {errors.map((error, index) => (
                            <p key={index}>{error}</p>
                        ))}
                    </div>
                )}

                {props.orders.length === 0 ? (
                    <div
                        className="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
                        data-lenya-tour-target="purchase-payments-orders"
                    >
                        سفارش خرید دریافت‌شده‌ای برای این محدوده وجود ندارد.
                    </div>
                ) : (
                    <section
                        className="space-y-4"
                        data-lenya-tour-target="purchase-payments-orders"
                    >
                        {props.orders.map((order) => {
                            const orderAccounts =
                                props.financialAccounts.filter(
                                    (account) =>
                                        account.currency === order.currency &&
                                        (account.branch_id === null ||
                                            account.branch_id ===
                                                order.branchId),
                                );
                            return (
                                <Card key={order.id}>
                                    <CardHeader>
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <CardTitle>
                                                    سفارش {order.number}
                                                </CardTitle>
                                                <CardDescription>
                                                    {order.supplierName ??
                                                        'بدون تأمین‌کننده'}{' '}
                                                    · انبار{' '}
                                                    {order.warehouseName}
                                                </CardDescription>
                                            </div>
                                            <Badge variant="outline">
                                                {order.status === 'received'
                                                    ? 'دریافت کامل'
                                                    : 'دریافت جزئی'}
                                            </Badge>
                                        </div>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    ارزش سفارش
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {amountLabel(
                                                        order.totalAmount,
                                                        order.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    پرداخت‌شده
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {amountLabel(
                                                        order.paidAmount,
                                                        order.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    مانده پرداخت
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {amountLabel(
                                                        order.remainingAmount,
                                                        order.currency,
                                                    )}
                                                </p>
                                            </div>
                                        </div>

                                        {order.payments.length > 0 && (
                                            <div className="space-y-2">
                                                <h3 className="text-sm font-semibold">
                                                    سوابق پرداخت
                                                </h3>
                                                {order.payments.map(
                                                    (payment) => (
                                                        <div
                                                            key={payment.id}
                                                            className="space-y-2 rounded-lg border p-3 text-sm"
                                                        >
                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                <span>
                                                                    {payment.paidAt
                                                                        ? new Date(
                                                                              payment.paidAt,
                                                                          ).toLocaleString(
                                                                              'fa-IR',
                                                                          )
                                                                        : '—'}
                                                                    {payment.note
                                                                        ? ' · ' +
                                                                          payment.note
                                                                        : ''}
                                                                </span>
                                                                <span className="font-medium tabular-nums">
                                                                    {amountLabel(
                                                                        payment.amount,
                                                                        payment.currency,
                                                                    )}{' '}
                                                                    · سند #
                                                                    {
                                                                        payment.ledgerEntryId
                                                                    }
                                                                </span>
                                                            </div>
                                                            {payment.reversedAt ? (
                                                                <div className="rounded-md bg-muted/50 p-2 text-xs text-muted-foreground">
                                                                    برگشت‌شده در{' '}
                                                                    {new Date(
                                                                        payment.reversedAt,
                                                                    ).toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    {payment.reversalJournalEntryId
                                                                        ? ' · سند برگشت #' +
                                                                          payment.reversalJournalEntryId
                                                                        : ''}
                                                                    {payment.reversalReason
                                                                        ? ' · دلیل: ' +
                                                                          payment.reversalReason
                                                                        : ''}
                                                                </div>
                                                            ) : props.canPay ? (
                                                                <form
                                                                    className="grid gap-2 sm:grid-cols-[1fr_auto]"
                                                                    onSubmit={(
                                                                        event,
                                                                    ) => {
                                                                        event.preventDefault();
                                                                        reverse(
                                                                            order,
                                                                            payment,
                                                                        );
                                                                    }}
                                                                >
                                                                    <input
                                                                        required
                                                                        minLength={
                                                                            5
                                                                        }
                                                                        maxLength={
                                                                            500
                                                                        }
                                                                        value={
                                                                            reversalReasons[
                                                                                payment
                                                                                    .id
                                                                            ] ??
                                                                            ''
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setReversalReasons(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [payment.id]:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                }),
                                                                            )
                                                                        }
                                                                        placeholder="دلیل برگشت پرداخت را بنویسید"
                                                                        className="h-9 rounded-md border bg-background px-3 text-xs"
                                                                    />
                                                                    <Button
                                                                        type="submit"
                                                                        variant="outline"
                                                                        disabled={
                                                                            reversing !==
                                                                            null
                                                                        }
                                                                    >
                                                                        {reversing ===
                                                                        payment.id
                                                                            ? 'در حال ثبت...'
                                                                            : 'برگشت پرداخت'}
                                                                    </Button>
                                                                </form>
                                                            ) : null}
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}

                                        {order.paymentBlockReason && (
                                            <p className="rounded-lg border border-dashed p-3 text-xs leading-5 text-muted-foreground">
                                                {order.paymentBlockReason}
                                            </p>
                                        )}
                                        {props.canPay &&
                                            order.canRecordLedgerPayment &&
                                            order.remainingAmount !== null &&
                                            order.remainingAmount !==
                                                '0.0000' && (
                                                <form
                                                    id={
                                                        'purchase-payment-form-' +
                                                        order.id
                                                    }
                                                    noValidate
                                                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 xl:grid-cols-4"
                                                    data-lenya-tour-target="purchase-payments-entry"
                                                    onSubmit={(event) => {
                                                        event.preventDefault();
                                                        pay(order);
                                                    }}
                                                >
                                                    <label className="grid gap-1 text-sm">
                                                        <span>
                                                            مبلغ پرداخت (
                                                            {order.currency})
                                                        </span>
                                                        <MoneyInput
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-amount'
                                                            }
                                                            required
                                                            aria-invalid={Boolean(
                                                                fieldError(
                                                                    order,
                                                                    'amount',
                                                                ),
                                                            )}
                                                            aria-describedby={
                                                                fieldError(
                                                                    order,
                                                                    'amount',
                                                                )
                                                                    ? 'purchase-payment-' +
                                                                      order.id +
                                                                      '-amount-error'
                                                                    : undefined
                                                            }
                                                            value={
                                                                amounts[
                                                                    order.id
                                                                ] ??
                                                                order.remainingAmount ??
                                                                ''
                                                            }
                                                            onValueChange={(
                                                                value,
                                                            ) => {
                                                                setAmounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [order.id]:
                                                                            value,
                                                                    }),
                                                                );
                                                                clearFieldError(
                                                                    order,
                                                                    'amount',
                                                                );
                                                            }}
                                                            onBlur={() =>
                                                                validation.validateField(
                                                                    fieldKey(
                                                                        order,
                                                                        'amount',
                                                                    ),
                                                                )
                                                            }
                                                            currency={
                                                                order.currency
                                                            }
                                                            min="0.0001"
                                                            max={
                                                                order.remainingAmount ??
                                                                undefined
                                                            }
                                                            density="compact"
                                                        />
                                                        <InputError
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-amount-error'
                                                            }
                                                            message={fieldError(
                                                                order,
                                                                'amount',
                                                            )}
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-sm">
                                                        <span>حساب پرداخت</span>
                                                        <select
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-financial_account_id'
                                                            }
                                                            required
                                                            aria-invalid={Boolean(
                                                                fieldError(
                                                                    order,
                                                                    'financial_account_id',
                                                                ),
                                                            )}
                                                            aria-describedby={
                                                                fieldError(
                                                                    order,
                                                                    'financial_account_id',
                                                                )
                                                                    ? 'purchase-payment-' +
                                                                      order.id +
                                                                      '-financial_account_id-error'
                                                                    : undefined
                                                            }
                                                            value={
                                                                accounts[
                                                                    order.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(
                                                                event,
                                                            ) => {
                                                                setAccounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [order.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                );
                                                                clearFieldError(
                                                                    order,
                                                                    'financial_account_id',
                                                                );
                                                            }}
                                                            onBlur={() =>
                                                                validation.validateField(
                                                                    fieldKey(
                                                                        order,
                                                                        'financial_account_id',
                                                                    ),
                                                                )
                                                            }
                                                            className="h-11 rounded-md border bg-background px-3"
                                                        >
                                                            <option value="">
                                                                انتخاب حساب
                                                            </option>
                                                            {orderAccounts.map(
                                                                (account) => (
                                                                    <option
                                                                        key={
                                                                            account.id
                                                                        }
                                                                        value={
                                                                            account.id
                                                                        }
                                                                    >
                                                                        {
                                                                            account.name
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                        <InputError
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-financial_account_id-error'
                                                            }
                                                            message={fieldError(
                                                                order,
                                                                'financial_account_id',
                                                            )}
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-sm">
                                                        <span>دسته هزینه</span>
                                                        <select
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-category_id'
                                                            }
                                                            required
                                                            aria-invalid={Boolean(
                                                                fieldError(
                                                                    order,
                                                                    'category_id',
                                                                ),
                                                            )}
                                                            aria-describedby={
                                                                fieldError(
                                                                    order,
                                                                    'category_id',
                                                                )
                                                                    ? 'purchase-payment-' +
                                                                      order.id +
                                                                      '-category_id-error'
                                                                    : undefined
                                                            }
                                                            value={
                                                                categories[
                                                                    order.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(
                                                                event,
                                                            ) => {
                                                                setCategories(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [order.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                );
                                                                clearFieldError(
                                                                    order,
                                                                    'category_id',
                                                                );
                                                            }}
                                                            onBlur={() =>
                                                                validation.validateField(
                                                                    fieldKey(
                                                                        order,
                                                                        'category_id',
                                                                    ),
                                                                )
                                                            }
                                                            className="h-11 rounded-md border bg-background px-3"
                                                        >
                                                            <option value="">
                                                                انتخاب دسته
                                                            </option>
                                                            {props.expenseCategories.map(
                                                                (category) => (
                                                                    <option
                                                                        key={
                                                                            category.id
                                                                        }
                                                                        value={
                                                                            category.id
                                                                        }
                                                                    >
                                                                        {
                                                                            category.name
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                        <InputError
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-category_id-error'
                                                            }
                                                            message={fieldError(
                                                                order,
                                                                'category_id',
                                                            )}
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-sm">
                                                        <span>یادداشت</span>
                                                        <input
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-note'
                                                            }
                                                            maxLength={255}
                                                            aria-invalid={Boolean(
                                                                fieldError(
                                                                    order,
                                                                    'note',
                                                                ),
                                                            )}
                                                            aria-describedby={
                                                                fieldError(
                                                                    order,
                                                                    'note',
                                                                )
                                                                    ? 'purchase-payment-' +
                                                                      order.id +
                                                                      '-note-error'
                                                                    : undefined
                                                            }
                                                            value={
                                                                notes[
                                                                    order.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(
                                                                event,
                                                            ) => {
                                                                setNotes(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [order.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                );
                                                                clearFieldError(
                                                                    order,
                                                                    'note',
                                                                );
                                                            }}
                                                            onBlur={() =>
                                                                validation.validateField(
                                                                    fieldKey(
                                                                        order,
                                                                        'note',
                                                                    ),
                                                                )
                                                            }
                                                            placeholder="اختیاری"
                                                            className="h-11 rounded-md border bg-background px-3"
                                                        />
                                                        <InputError
                                                            id={
                                                                'purchase-payment-' +
                                                                order.id +
                                                                '-note-error'
                                                            }
                                                            message={fieldError(
                                                                order,
                                                                'note',
                                                            )}
                                                        />
                                                    </label>
                                                    <Button
                                                        type="submit"
                                                        disabled={
                                                            busy !== null ||
                                                            orderAccounts.length ===
                                                                0 ||
                                                            props
                                                                .expenseCategories
                                                                .length === 0
                                                        }
                                                        className="sm:col-span-2 xl:col-span-4"
                                                    >
                                                        <CreditCard className="size-4" />{' '}
                                                        ثبت پرداخت و سند هزینه
                                                    </Button>
                                                </form>
                                            )}
                                        {props.canPay &&
                                            orderAccounts.length === 0 && (
                                                <p className="text-xs text-muted-foreground">
                                                    برای ارز این سفارش، حساب
                                                    مالی فعال و متناسب با شعبه
                                                    موجود نیست.
                                                </p>
                                            )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </section>
                )}
                <p className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    پرداخت‌های ثبت‌شده، خروج وجه را در دفترکل مشترک ثبت می‌کنند.
                    برگشت پرداخت نیز با سند معکوس جداگانه ثبت می‌شود؛ سابقه اصلی
                    حذف نمی‌شود و مانده پرداخت سفارش دوباره محاسبه می‌شود. مبلغ
                    بدهی حسابداری تأمین‌کننده یا ثبت خودکار فاکتور خرید در دفترکل
                    در قرارداد فعلی هسته مالی وجود ندارد؛ مانده این صفحه صرفاً
                    مانده پرداخت سفارش عملیاتی است.
                </p>
            </div>
        </>
    );
}
