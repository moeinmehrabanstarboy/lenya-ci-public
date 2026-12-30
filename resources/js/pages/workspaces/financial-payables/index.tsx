import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, CreditCard, RefreshCw } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { MoneyInput } from '@/components/ui/money-input';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import {
    clearFinancialPaymentReversalAttempt,
    getFinancialPaymentReversalAttempt,
} from '@/lib/financial-payment-reversal-attempt';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type AgingBuckets = {
    notDue: string;
    days1To30: string;
    days31To60: string;
    days61To90: string;
    over90: string;
    outstanding: string;
};
type AgingSummary = {
    asOf: string;
    baseCurrency: string;
    totalsBase: AgingBuckets;
    missingBaseCount: number;
    byCurrency: Array<{
        currency: string;
        local: AgingBuckets;
        base: AgingBuckets;
        missingBaseCount: number;
    }>;
};
type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type Payment = {
    id: number;
    chequeLinked: boolean;
    amount: string;
    currency: string;
    paidAt: string;
    note: string | null;
    journalEntryId: number;
    reversedAt: string | null;
    reversalJournalEntryId: number | null;
    reversalReason: string | null;
    chequeLinked: boolean;
    accountAmount: string | null;
    accountCurrency: string | null;
    accountExchangeRate: string | null;
    reversedBy: number | null;
};
type SupplierCreditNote = {
    id: number;
    number: string;
    purchaseReturnId: number;
    amount: string;
    baseAmount: string;
    inventoryCost: string;
    purchasePriceVariance: string;
    currency: string;
    exchangeRate: string;
    payableBalanceBefore: string;
    payableBalanceAfter: string;
    reason: string;
    createdAt: string;
    journalEntryId: number;
    reversalJournalEntryId: number | null;
    reversalReason: string | null;
    reversedAt: string | null;
};
type Payable = {
    id: number;
    number: string;
    sourceType: 'supplier' | 'payroll';
    supplier: string;
    payrollEmployeeCode: string | null;
    payrollPeriodCode: string | null;
    purchaseOrderId: number | null;
    receiptId: number | null;
    issueDate: string;
    dueDate: string;
    currency: string;
    exchangeRate: string | null;
    total: string;
    baseTotal: string;
    paid: string;
    remaining: string;
    status: string;
    journalEntryId: number | null;
    creditNotes: SupplierCreditNote[];
    payments: Payment[];
};
type PaymentAttemptMap = Record<number, Record<string, string>>;

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    policy: {
        currency: string;
        timezone: string;
        currencyPrecision: number;
        roundingMode: string;
    };
    payables: Payable[];
    agingSummary: AgingSummary;
    accounts: Account[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'payment-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const money = (amount: string, currency: string) => amount + ' ' + currency;

export default function FinancialPayablesPage() {
    const props = usePage().props as unknown as Props;
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const [rates, setRates] = useState<Record<number, string>>({});
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [accounts, setAccounts] = useState<Record<number, string>>({});
    const [paymentRates, setPaymentRates] = useState<Record<number, string>>(
        {},
    );
    const [accountAmounts, setAccountAmounts] = useState<
        Record<number, string>
    >({});
    const [accountExchangeRates, setAccountExchangeRates] = useState<
        Record<number, string>
    >({});
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState<number | null>(null);
    const paymentAttempts = useRef<PaymentAttemptMap>({});
    const reversalAttempts = useRef<
        Record<number, { reason: string; idempotencyKey: string }>
    >({});
    const supplierCreditNoteReversalAttempts = useRef<
        Record<number, { reason: string; idempotencyKey: string }>
    >({});
    const [
        supplierCreditNoteReversalReasons,
        setSupplierCreditNoteReversalReasons,
    ] = useState<Record<number, string>>({});
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const [paymentErrors, setPaymentErrors] = useState<
        Record<number, Record<string, string>>
    >({});
    const [reversalReasons, setReversalReasons] = useState<
        Record<number, string>
    >({});
    const [reversalErrors, setReversalErrors] = useState<
        Record<number, string>
    >({});
    const [reversingPaymentId, setReversingPaymentId] = useState<number | null>(
        null,
    );
    const reversalAttempts = useRef<
        Record<number, { reason: string; key: string }>
    >({});
    const reversalSubmissionLock = useRef(false);
    const [postingErrors, setPostingErrors] = useState<
        Record<number, Record<string, string>>
    >({});
    const errors = Object.values(props.errors ?? {}).filter(Boolean);

    function selectedAccountFor(item: Payable): Account | undefined {
        const accountId = Number(accounts[item.id] ?? 0);
        return props.accounts.find((account) => account.id === accountId);
    }

    function needsAccountConversion(item: Payable): boolean {
        const account = selectedAccountFor(item);
        return Boolean(
            account &&
            account.currency !== item.currency &&
            account.currency !== props.policy.currency,
        );
    }

    function accountCurrencyFractionDigits(item: Payable): number {
        const currency = selectedAccountFor(item)?.currency;
        if (!currency) return 4;

        try {
            return (
                new Intl.NumberFormat('en-US', {
                    style: 'currency',
                    currency,
                }).resolvedOptions().maximumFractionDigits ?? 4
            );
        } catch {
            return 4;
        }
    }

    const validationValues = useMemo(() => {
        const values: Record<string, unknown> = {};
        props.payables.forEach((item) => {
            values[`post.${item.id}.exchange_rate`] =
                rates[item.id] ??
                (item.currency === props.policy.currency ? '1' : '');
            values[`payment.${item.id}.amount`] =
                amounts[item.id] ?? item.remaining;
            values[`payment.${item.id}.financial_account_id`] =
                accounts[item.id] ?? '';
            values[`payment.${item.id}.exchange_rate`] =
                paymentRates[item.id] ?? '';
            values[`payment.${item.id}.account_amount`] =
                accountAmounts[item.id] ?? '';
            values[`payment.${item.id}.account_exchange_rate`] =
                accountExchangeRates[item.id] ?? '';
            values[`payment.${item.id}.note`] = notes[item.id] ?? '';
        });
        return values;
    }, [
        props.payables,
        props.policy.currency,
        rates,
        amounts,
        accounts,
        paymentRates,
        accountAmounts,
        accountExchangeRates,
        notes,
    ]);
    const validationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, unknown>> = {};
        props.payables.forEach((item) => {
            schema[`post.${item.id}.exchange_rate`] = {
                label: translate(locale, 'financialPayment.field.exchangeRate'),
                type: 'number',
                required: item.currency !== props.policy.currency,
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`payment.${item.id}.amount`] = {
                label: translate(locale, 'financialPayment.field.amount'),
                type: 'number',
                required: true,
                min: 0.0001,
                max: Number(item.remaining),
                decimalPlaces: 4,
            };
            schema[`payment.${item.id}.financial_account_id`] = {
                label: translate(locale, 'financialPayment.field.account'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`payment.${item.id}.exchange_rate`] = {
                label: translate(locale, 'financialPayment.field.exchangeRate'),
                type: 'number',
                required: item.currency !== props.policy.currency,
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`payment.${item.id}.account_amount`] = {
                label: translate(
                    locale,
                    'financialPayment.field.accountAmount',
                ),
                type: 'number',
                required: needsAccountConversion(item),
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`payment.${item.id}.account_exchange_rate`] = {
                label: translate(
                    locale,
                    'financialPayment.field.accountExchangeRate',
                ),
                type: 'number',
                required: needsAccountConversion(item),
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`payment.${item.id}.note`] = {
                label: translate(locale, 'financialPayment.field.note'),
                maxLength: 255,
            };
        });
        return schema;
    }, [
        props.payables,
        props.policy.currency,
        props.accounts,
        accounts,
        locale,
    ]);
    const validation = useSmartFormValidation(
        validationValues,
        validationSchema,
        locale,
    );

    function validationKey(
        item: Payable,
        section: 'post' | 'payment',
        field: string,
    ): string {
        return `${section}.${item.id}.${field}`;
    }

    function paymentFieldError(
        item: Payable,
        field: string,
    ): string | undefined {
        return (
            paymentErrors[item.id]?.[field] ??
            validation.errors[validationKey(item, 'payment', field)]
        );
    }

    function postingFieldError(
        item: Payable,
        field: string,
    ): string | undefined {
        return (
            postingErrors[item.id]?.[field] ??
            validation.errors[validationKey(item, 'post', field)]
        );
    }

    function clearPaymentFieldError(item: Payable, field: string): void {
        validation.clearFieldError(validationKey(item, 'payment', field));
        setPaymentErrors((current) => {
            const itemErrors = { ...current[item.id] };
            delete itemErrors[field];
            return { ...current, [item.id]: itemErrors };
        });
    }

    function clearPostingFieldError(item: Payable, field: string): void {
        validation.clearFieldError(validationKey(item, 'post', field));
        setPostingErrors((current) => {
            const itemErrors = { ...current[item.id] };
            delete itemErrors[field];
            return { ...current, [item.id]: itemErrors };
        });
    }

    function focusPayableField(
        item: Payable,
        section: 'post' | 'payment',
        field: string,
    ): void {
        window.requestAnimationFrame(() => {
            document
                .getElementById(`payable-${item.id}-${section}-${field}`)
                ?.focus();
        });
    }

    function postDocument(item: Payable) {
        if (busy !== null) return;

        const rateField = validationKey(item, 'post', 'exchange_rate');
        if (!validation.validateField(rateField)) {
            setNotice(translate(locale, 'forms.validation.summary'));
            focusPayableField(item, 'post', 'exchange_rate');
            return;
        }

        if (
            !window.confirm(
                translate(locale, 'financialPayment.confirm.postPayable', {
                    number: item.number,
                }),
            )
        ) {
            return;
        }

        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/post',
            {
                exchange_rate:
                    rates[item.id] ??
                    (item.currency === props.policy.currency ? '1' : ''),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.financial_payable.post',
                    );
                    setNotice(
                        translate(locale, 'financialPayment.payable.posted', {
                            number: item.number,
                        }),
                    );
                    clearPostingFieldError(item, 'exchange_rate');
                },
                onError: (serverErrors) => {
                    setPostingErrors((current) => ({
                        ...current,
                        [item.id]: serverErrors as Record<string, string>,
                    }));
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.payable.postFailed',
                        ),
                    );
                    if (
                        (serverErrors as Record<string, string>).exchange_rate
                    ) {
                        focusPayableField(item, 'post', 'exchange_rate');
                    }
                },
                onFinish: () => setBusy(null),
            },
        );
    }

    async function paymentPayloadFingerprint(
        payload: string,
    ): Promise<string | null> {
        try {
            if (!globalThis.crypto?.subtle) {
                return null;
            }

            const bytes = new TextEncoder().encode(payload);
            const digest = await globalThis.crypto.subtle.digest(
                'SHA-256',
                bytes,
            );
            return Array.from(new Uint8Array(digest), (byte) =>
                byte.toString(16).padStart(2, '0'),
            ).join('');
        } catch {
            return null;
        }
    }

    async function pay(item: Payable) {
        const accountId = accounts[item.id] ?? '';
        const amount = amounts[item.id] ?? item.remaining;
        const exchangeRate = paymentRates[item.id] ?? '';
        const accountAmount = accountAmounts[item.id] ?? '';
        const accountExchangeRate = accountExchangeRates[item.id] ?? '';
        const needsAccountFx = needsAccountConversion(item);
        const note = notes[item.id] ?? '';
        if (busy !== null) return;

        const fields = [
            'amount',
            'financial_account_id',
            'exchange_rate',
            'account_amount',
            'account_exchange_rate',
            'note',
        ];
        const isValid = fields
            .map((field) =>
                validation.validateField(validationKey(item, 'payment', field)),
            )
            .every(Boolean);

        if (!isValid) {
            setNotice(translate(locale, 'forms.validation.summary'));
            const firstInvalid = fields.find((field) =>
                paymentFieldError(item, field),
            );
            if (firstInvalid) {
                focusPayableField(item, 'payment', firstInvalid);
            }
            return;
        }

        if (
            !window.confirm(
                translate(locale, 'financialPayment.confirm.payPayable', {
                    amount,
                    currency: item.currency,
                    number: item.number,
                }),
            )
        ) {
            return;
        }

        setBusy(item.id);

        const payloadSignature = JSON.stringify({
            amount,
            financialAccountId: Number(accountId),
            exchangeRate,
            accountAmount: needsAccountFx ? accountAmount : '',
            accountExchangeRate: needsAccountFx ? accountExchangeRate : '',
            note,
        });
        const signatureHash = await paymentPayloadFingerprint(payloadSignature);
        const attempts = paymentAttempts.current[item.id] ?? {};
        const sessionKey =
            'lenya:financial-payable-payment:' +
            props.workspace.id +
            ':' +
            item.id;

        let storedAttempt: {
            signatureHash: string;
            idempotencyKey: string;
        } | null = null;
        if (signatureHash !== null && typeof window !== 'undefined') {
            try {
                const rawAttempt = window.sessionStorage.getItem(sessionKey);
                if (rawAttempt) {
                    const parsed: unknown = JSON.parse(rawAttempt);
                    if (
                        typeof parsed === 'object' &&
                        parsed !== null &&
                        'signatureHash' in parsed &&
                        'idempotencyKey' in parsed &&
                        typeof parsed.signatureHash === 'string' &&
                        typeof parsed.idempotencyKey === 'string'
                    ) {
                        storedAttempt = {
                            signatureHash: parsed.signatureHash,
                            idempotencyKey: parsed.idempotencyKey,
                        };
                    }
                }
            } catch {
                storedAttempt = null;
            }
        }

        const idempotencyKey =
            signatureHash !== null &&
            storedAttempt?.signatureHash === signatureHash
                ? storedAttempt.idempotencyKey
                : (attempts[payloadSignature] ?? requestKey());

        paymentAttempts.current[item.id] = {
            ...attempts,
            [payloadSignature]: idempotencyKey,
        };

        if (signatureHash !== null && typeof window !== 'undefined') {
            try {
                window.sessionStorage.setItem(
                    sessionKey,
                    JSON.stringify({ signatureHash, idempotencyKey }),
                );
            } catch {
                // In-memory retry protection remains available when storage is blocked.
            }
        }

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/payments',
            {
                amount,
                financial_account_id: Number(accountId),
                exchange_rate: exchangeRate,
                account_amount: needsAccountFx ? accountAmount : null,
                account_exchange_rate: needsAccountFx
                    ? accountExchangeRate
                    : null,
                note,
                idempotency_key: idempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.financial_payable.payment.record',
                    );
                    delete paymentAttempts.current[item.id];
                    setPaymentErrors((current) => {
                        const next = { ...current };
                        delete next[item.id];
                        return next;
                    });
                    fields.forEach((field) =>
                        validation.clearFieldError(
                            validationKey(item, 'payment', field),
                        ),
                    );
                    if (typeof window !== 'undefined') {
                        try {
                            window.sessionStorage.removeItem(sessionKey);
                        } catch {
                            // The server accepted the payment; storage cleanup is best-effort.
                        }
                    }
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.payable.paymentRecorded',
                            { number: item.number },
                        ),
                    );
                },
                onError: (serverErrors) => {
                    setPaymentErrors((current) => ({
                        ...current,
                        [item.id]: serverErrors as Record<string, string>,
                    }));
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.payable.paymentFailed',
                        ),
                    );
                    const firstInvalid = fields.find(
                        (field) =>
                            (serverErrors as Record<string, string>)[field],
                    );
                    if (firstInvalid) {
                        focusPayableField(item, 'payment', firstInvalid);
                    }
                },
                onFinish: () => setBusy(null),
            },
        );
    }

    async function reversePayment(
        item: Payable,
        payment: Payment,
    ): Promise<void> {
        if (
            !props.canManage ||
            payment.reversedAt ||
            payment.chequeLinked ||
            busy !== null ||
            reversingPaymentId !== null ||
            reversalSubmissionLock.current
        ) {
            return;
        }

        const reason = (reversalReasons[payment.id] ?? '').trim();
        if (reason.length < 5 || reason.length > 500) {
            setReversalErrors((current) => ({
                ...current,
                [payment.id]: translate(
                    locale,
                    'financialPayment.validation.reversalReason',
                ),
            }));
            document
                .getElementById('payable-' + payment.id + '-reverse-reason')
                ?.focus();
            return;
        }

        if (
            !window.confirm(
                translate(locale, 'financialPayment.confirm.reversePayment', {
                    amount: payment.amount + ' ' + payment.currency,
                    paymentId: payment.id,
                }),
            )
        ) {
            return;
        }

        reversalSubmissionLock.current = true;
        setReversingPaymentId(payment.id);

        const storageKey =
            'lenya:financial-payable-reversal:' +
            props.workspace.id +
            ':' +
            payment.id;
        const previousAttempt = reversalAttempts.current[payment.id];
        let idempotencyKey =
            previousAttempt?.reason === reason ? previousAttempt.key : '';

        if (!idempotencyKey) {
            try {
                idempotencyKey = await getFinancialPaymentReversalAttempt(
                    storageKey,
                    reason,
                );
            } catch {
                reversalSubmissionLock.current = false;
                setReversingPaymentId(null);
                setReversalErrors((current) => ({
                    ...current,
                    [payment.id]: translate(
                        locale,
                        'financialPayment.payment.reverseFailed',
                    ),
                }));
                return;
            }
        }

        reversalAttempts.current[payment.id] = {
            reason,
            key: idempotencyKey,
        };

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/payments/' +
                payment.id +
                '/reverse',
            { reason, idempotency_key: idempotencyKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    clearFinancialPaymentReversalAttempt(storageKey);
                    delete reversalAttempts.current[payment.id];
                    setReversalReasons((current) => ({
                        ...current,
                        [payment.id]: '',
                    }));
                    setReversalErrors((current) => {
                        const next = { ...current };
                        delete next[payment.id];
                        return next;
                    });
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.payment.reversedSuccess',
                        ),
                    );
                },
                onError: (serverErrors) => {
                    setReversalErrors((current) => ({
                        ...current,
                        [payment.id]:
                            (serverErrors.reason as string | undefined) ??
                            (serverErrors.idempotency_key as
                                | string
                                | undefined) ??
                            translate(
                                locale,
                                'financialPayment.payment.reverseFailed',
                            ),
                    }));
                },
                onFinish: () => {
                    reversalSubmissionLock.current = false;
                    setReversingPaymentId(null);
                },
            },
        );
    }

    function reverseSupplierCreditNote(
        item: Payable,
        creditNote: SupplierCreditNote,
    ) {
        const reason = (
            supplierCreditNoteReversalReasons[creditNote.id] ?? ''
        ).trim();
        if (reason.length < 5 || reason.length > 500) {
            setNotice(
                'برای برگشت اعتبار تأمین‌کننده، دلیل معتبر بین ۵ تا ۵۰۰ نویسه وارد کنید.',
            );
            return;
        }
        if (busy !== null) return;

        const previous =
            supplierCreditNoteReversalAttempts.current[creditNote.id];
        const idempotencyKey =
            previous?.reason === reason
                ? previous.idempotencyKey
                : requestKey();
        supplierCreditNoteReversalAttempts.current[creditNote.id] = {
            reason,
            idempotencyKey,
        };
        setBusy(item.id);

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/credit-notes/' +
                creditNote.id +
                '/reverse',
            { reason, idempotency_key: idempotencyKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete supplierCreditNoteReversalAttempts.current[
                        creditNote.id
                    ];
                    setSupplierCreditNoteReversalReasons((current) => ({
                        ...current,
                        [creditNote.id]: '',
                    }));
                    setNotice(
                        'اعتبار تأمین‌کننده برگشت داده شد و مانده پرداختنی بازیابی شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'برگشت اعتبار انجام نشد؛ وضعیت سند، دوره حسابداری و مجوز مالی را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function reversePayment(item: Payable, payment: Payment) {
        const reason = (reversalReasons[payment.id] ?? '').trim();
        if (reason.length < 5 || reason.length > 500) {
            setNotice(
                'برای برگشت پرداخت، دلیل معتبر بین ۵ تا ۵۰۰ نویسه وارد کنید.',
            );
            return;
        }
        if (busy !== null) return;

        const previous = reversalAttempts.current[payment.id];
        const idempotencyKey =
            previous?.reason === reason
                ? previous.idempotencyKey
                : requestKey();
        reversalAttempts.current[payment.id] = { reason, idempotencyKey };
        setBusy(item.id);

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/payments/' +
                payment.id +
                '/reverse',
            { reason, idempotency_key: idempotencyKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete reversalAttempts.current[payment.id];
                    setReversalReasons((current) => ({
                        ...current,
                        [payment.id]: '',
                    }));
                    setNotice(
                        'برگشت پرداخت ' + item.number + ' در دفترکل ثبت شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'برگشت پرداخت انجام نشد؛ وضعیت سند و مجوز مالی را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    return (
        <>
            <Head title={'حساب‌های پرداختنی | ' + props.workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--payables mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header
                    className="flex flex-wrap items-start justify-between gap-3"
                    data-lenya-tour-target="financial-payables-overview"
                >
                    <div className="space-y-2">
                        <Link
                            href={
                                '/workspaces/' + props.workspace.id + '/ledger'
                            }
                            className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowRight className="size-4" /> بازگشت به دفترکل
                        </Link>
                        <h1 className="text-2xl font-bold">حساب‌های پرداختنی</h1>
                        <p className="text-sm text-muted-foreground">
                            بدهی تأمین‌کنندگان و حقوق پرسنل؛ پرداخت‌ها از مسیر
                            دفترکل، حساب بانکی و چک ثبت می‌شوند.
                        </p>
                        <nav className="flex flex-wrap gap-2 text-sm">
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-receivables'
                                }
                            >
                                دریافتنی‌ها
                            </Link>
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/bank-reconciliation'
                                }
                            >
                                تطبیق بانکی
                            </Link>
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-analytics'
                                }
                            >
                                گزارش‌های تحلیلی
                            </Link>
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-balances'
                                }
                            >
                                دارایی و بدهی
                            </Link>
                        </nav>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.reload()}
                    >
                        <RefreshCw className="size-4" /> تازه‌سازی
                    </Button>
                </header>

                {!props.canManage ? (
                    <p className="finance-permission-notice" role="status">
                        مشاهده بدهی‌ها فعال است؛ برای ثبت سند پرداخت یا پرداخت
                        بدهی، مجوز مدیریت مالی و دسترسی نوشتن این فضای کاری لازم
                        است.
                    </p>
                ) : props.accounts.length === 0 ? (
                    <div className="finance-prerequisite-notice" role="status">
                        <div>
                            <p className="font-semibold">
                                حساب فعالی برای ثبت پرداخت وجود ندارد.
                            </p>
                            <p className="mt-1 text-sm">
                                ابتدا یک حساب بانکی یا صندوق فعال ایجاد کنید.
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

                <Card>
                    <CardHeader>
                        <CardTitle>گزارش سنی بدهی‌ها</CardTitle>
                        <CardDescription>
                            مانده‌های باز به تاریخ{' '}
                            {formatPersianDate(props.agingSummary.asOf)}؛ ارزش
                            مبنای هر مانده با نرخ تاریخی همان سند محاسبه می‌شود و
                            اختلاف نرخ پرداخت از اصل بدهی جداست.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            {[
                                {
                                    label: 'سررسیدنشده',
                                    value: props.agingSummary.totalsBase.notDue,
                                },
                                {
                                    label: '۱ تا ۳۰ روز',
                                    value: props.agingSummary.totalsBase
                                        .days1To30,
                                },
                                {
                                    label: '۳۱ تا ۶۰ روز',
                                    value: props.agingSummary.totalsBase
                                        .days31To60,
                                },
                                {
                                    label: '۶۱ تا ۹۰ روز',
                                    value: props.agingSummary.totalsBase
                                        .days61To90,
                                },
                                {
                                    label: 'بیش از ۹۰ روز',
                                    value: props.agingSummary.totalsBase.over90,
                                },
                            ].map((item) => (
                                <div
                                    key={item.label}
                                    className="rounded-lg bg-muted/40 p-3"
                                >
                                    <p className="text-xs text-muted-foreground">
                                        {item.label}
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {money(
                                            item.value,
                                            props.agingSummary.baseCurrency,
                                        )}
                                    </p>
                                </div>
                            ))}
                        </div>
                        {props.agingSummary.byCurrency.length > 0 && (
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-right text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="p-2">ارز سند</th>
                                            <th className="p-2">سررسیدنشده</th>
                                            <th className="p-2">۱–۳۰ روز</th>
                                            <th className="p-2">۳۱–۶۰ روز</th>
                                            <th className="p-2">۶۱–۹۰ روز</th>
                                            <th className="p-2">
                                                بیش از ۹۰ روز
                                            </th>
                                            <th className="p-2">مانده</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.agingSummary.byCurrency.map(
                                            (row) => (
                                                <tr
                                                    key={row.currency}
                                                    className="border-b last:border-0"
                                                >
                                                    <td className="p-2 font-semibold">
                                                        {row.currency}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {money(
                                                            row.local.notDue,
                                                            row.currency,
                                                        )}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {money(
                                                            row.local.days1To30,
                                                            row.currency,
                                                        )}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {money(
                                                            row.local
                                                                .days31To60,
                                                            row.currency,
                                                        )}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {money(
                                                            row.local
                                                                .days61To90,
                                                            row.currency,
                                                        )}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {money(
                                                            row.local.over90,
                                                            row.currency,
                                                        )}
                                                    </td>
                                                    <td className="p-2 font-semibold tabular-nums">
                                                        {money(
                                                            row.local
                                                                .outstanding,
                                                            row.currency,
                                                        )}
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {props.agingSummary.missingBaseCount > 0 && (
                            <p
                                role="status"
                                className="rounded-lg border border-amber-500/40 p-3 text-xs text-muted-foreground"
                            >
                                تبدیل مبنا برای{' '}
                                {props.agingSummary.missingBaseCount} سند ارزی
                                ثبت نشده است؛ این اسناد در جمع ارز مبنا صفر لحاظ
                                شده‌اند و باید نرخ تاریخی آن‌ها تعیین شود.
                            </p>
                        )}
                    </CardContent>
                </Card>
                {props.payables.length === 0 ? (
                    <Card>
                        <CardContent className="p-8 text-center">
                            <p className="font-semibold">
                                سند پرداختنی برای این فضای کاری ثبت نشده است.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                بدهی‌ها پس از ثبت رسید خرید یا اجرای فرایند حقوق
                                ایجاد می‌شوند.
                            </p>
                            <Link
                                className="mt-4 inline-flex h-11 items-center rounded-lg border px-4 text-sm font-semibold hover:bg-muted"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/operations/purchasing'
                                }
                            >
                                رفتن به بخش خرید
                            </Link>
                        </CardContent>
                    </Card>
                ) : (
                    props.payables.map((item) => {
                        const selectableAccounts = props.accounts;
                        return (
                            <Card
                                key={item.id}
                                data-lenya-tour-target="financial-payables-records"
                            >
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <CardTitle className="flex flex-wrap items-center gap-2">
                                                {item.number}
                                                <Badge variant="outline">
                                                    {translate(
                                                        locale,
                                                        'financialPayment.payable.status.' +
                                                            (item.status ===
                                                            'partially_paid'
                                                                ? 'partiallyPaid'
                                                                : item.status),
                                                    )}
                                                </Badge>
                                            </CardTitle>
                                            <CardDescription className="mt-1">
                                                {item.sourceType === 'payroll'
                                                    ? 'حقوق و دستمزد · دوره ' +
                                                      (item.payrollPeriodCode ??
                                                          '—') +
                                                      ' · کد پرسنلی ' +
                                                      (item.payrollEmployeeCode ??
                                                          '—')
                                                    : item.supplier +
                                                      ' · سفارش #' +
                                                      (item.purchaseOrderId ??
                                                          '—') +
                                                      ' · رسید #' +
                                                      (item.receiptId ?? '—')}
                                            </CardDescription>
                                        </div>
                                        {item.journalEntryId && (
                                            <span className="text-xs text-muted-foreground">
                                                سند دفترکل #
                                                {item.journalEntryId}
                                            </span>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                مبلغ سند
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    item.total,
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                پرداخت‌شده
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    item.paid,
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                مانده
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    item.remaining,
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                سررسید
                                            </p>
                                            <p className="mt-1 font-semibold">
                                                {formatPersianDate(
                                                    item.dueDate,
                                                )}
                                            </p>
                                        </div>
                                    </div>

                                    {props.canManage &&
                                        item.status === 'draft' && (
                                            <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_auto] sm:items-end">
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        نرخ تبدیل به{' '}
                                                        {props.policy.currency}{' '}
                                                        {item.currency ===
                                                        props.policy.currency
                                                            ? '(ارز مبنا)'
                                                            : '(هر واحد ارز سند)'}
                                                    </span>
                                                    <input
                                                        id={`payable-${item.id}-post-exchange_rate`}
                                                        required={
                                                            item.currency !==
                                                            props.policy
                                                                .currency
                                                        }
                                                        disabled={
                                                            item.currency ===
                                                            props.policy
                                                                .currency
                                                        }
                                                        aria-invalid={Boolean(
                                                            postingFieldError(
                                                                item,
                                                                'exchange_rate',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            postingFieldError(
                                                                item,
                                                                'exchange_rate',
                                                            )
                                                                ? `payable-${item.id}-post-exchange_rate-error`
                                                                : undefined
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                validationKey(
                                                                    item,
                                                                    'post',
                                                                    'exchange_rate',
                                                                ),
                                                            )
                                                        }
                                                        inputMode="decimal"
                                                        value={
                                                            rates[item.id] ??
                                                            (item.currency ===
                                                            props.policy
                                                                .currency
                                                                ? '1'
                                                                : '')
                                                        }
                                                        onChange={(event) => {
                                                            setRates(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            );
                                                            clearPostingFieldError(
                                                                item,
                                                                'exchange_rate',
                                                            );
                                                        }}
                                                        placeholder="مثلاً 1.0000"
                                                        className="h-11 rounded-md border bg-background px-3"
                                                    />
                                                    <InputError
                                                        id={`payable-${item.id}-post-exchange_rate-error`}
                                                        role="alert"
                                                        message={postingFieldError(
                                                            item,
                                                            'exchange_rate',
                                                        )}
                                                    />
                                                </label>
                                                <Button
                                                    type="button"
                                                    disabled={busy !== null}
                                                    onClick={() =>
                                                        postDocument(item)
                                                    }
                                                >
                                                    <CheckCircle2 className="size-4" />{' '}
                                                    {translate(
                                                        locale,
                                                        'financialPayment.action.postDocument',
                                                    )}
                                                </Button>
                                            </div>
                                        )}

                                    {item.creditNotes.length > 0 && (
                                        <section className="space-y-2">
                                            <h3 className="text-sm font-semibold">
                                                سوابق اعتبار تأمین‌کننده
                                            </h3>
                                            {item.creditNotes.map(
                                                (creditNote) => (
                                                    <div
                                                        key={creditNote.id}
                                                        className="space-y-2 rounded-lg border p-3 text-sm"
                                                    >
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <span className="text-muted-foreground">
                                                                {formatPersianDateTime(
                                                                    creditNote.createdAt,
                                                                    props.policy
                                                                        .timezone,
                                                                )}
                                                                {' · '}مرجوعی
                                                                خرید #
                                                                {
                                                                    creditNote.purchaseReturnId
                                                                }
                                                                {' · '}
                                                                {
                                                                    creditNote.number
                                                                }
                                                            </span>
                                                            <span className="flex flex-wrap items-center gap-2 font-medium tabular-nums">
                                                                <Badge variant="outline">
                                                                    {creditNote.reversedAt !==
                                                                    null
                                                                        ? 'اعتبار برگشت‌شده'
                                                                        : 'اعتبار ثبت‌شده'}
                                                                </Badge>
                                                                {money(
                                                                    creditNote.amount,
                                                                    creditNote.currency,
                                                                )}
                                                                {' · '}سند #
                                                                {
                                                                    creditNote.journalEntryId
                                                                }
                                                            </span>
                                                        </div>
                                                        <div className="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2 xl:grid-cols-3">
                                                            <p>
                                                                مانده پیش از
                                                                اعتبار:{' '}
                                                                {money(
                                                                    creditNote.payableBalanceBefore,
                                                                    creditNote.currency,
                                                                )}
                                                            </p>
                                                            <p>
                                                                مانده پس از
                                                                اعتبار:{' '}
                                                                {money(
                                                                    creditNote.payableBalanceAfter,
                                                                    creditNote.currency,
                                                                )}
                                                            </p>
                                                            <p>
                                                                بهای موجودی
                                                                برگشتی:{' '}
                                                                {money(
                                                                    creditNote.inventoryCost,
                                                                    props.policy
                                                                        .currency,
                                                                )}
                                                            </p>
                                                            <p>
                                                                انحراف قیمت
                                                                خرید:{' '}
                                                                {money(
                                                                    creditNote.purchasePriceVariance,
                                                                    props.policy
                                                                        .currency,
                                                                )}
                                                            </p>
                                                            <p>
                                                                نرخ ثبت‌شده:{' '}
                                                                {
                                                                    creditNote.exchangeRate
                                                                }
                                                            </p>
                                                            <p>
                                                                ارزش مبنا:{' '}
                                                                {money(
                                                                    creditNote.baseAmount,
                                                                    props.policy
                                                                        .currency,
                                                                )}
                                                            </p>
                                                        </div>
                                                        <p className="text-xs text-muted-foreground">
                                                            دلیل:{' '}
                                                            {creditNote.reason}
                                                        </p>
                                                        {creditNote.reversedAt !==
                                                        null ? (
                                                            <p className="text-xs text-amber-700 dark:text-amber-300">
                                                                برگشت‌شده در{' '}
                                                                {formatPersianDateTime(
                                                                    creditNote.reversedAt,
                                                                    props.policy
                                                                        .timezone,
                                                                )}
                                                                {creditNote.reversalJournalEntryId !==
                                                                    null &&
                                                                    ' · سند معکوس #' +
                                                                        creditNote.reversalJournalEntryId}
                                                                {creditNote.reversalReason !==
                                                                    null &&
                                                                    ' · ' +
                                                                        creditNote.reversalReason}
                                                            </p>
                                                        ) : props.canManage ? (
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <input
                                                                    maxLength={
                                                                        500
                                                                    }
                                                                    minLength={
                                                                        5
                                                                    }
                                                                    className="h-9 min-w-48 flex-1 rounded-md border bg-background px-3 text-xs"
                                                                    value={
                                                                        supplierCreditNoteReversalReasons[
                                                                            creditNote
                                                                                .id
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setSupplierCreditNoteReversalReasons(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [creditNote.id]:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            }),
                                                                        )
                                                                    }
                                                                    placeholder="دلیل برگشت اعتبار تأمین‌کننده"
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        busy !==
                                                                        null
                                                                    }
                                                                    onClick={() =>
                                                                        reverseSupplierCreditNote(
                                                                            item,
                                                                            creditNote,
                                                                        )
                                                                    }
                                                                >
                                                                    {busy ===
                                                                    item.id
                                                                        ? 'در حال ثبت…'
                                                                        : 'برگشت اعتبار'}
                                                                </Button>
                                                            </div>
                                                        ) : null}
                                                    </div>
                                                ),
                                            )}
                                        </section>
                                    )}

                                    {item.payments.length > 0 && (
                                        <section className="space-y-2">
                                            <h3 className="text-sm font-semibold">
                                                سوابق پرداخت
                                            </h3>
                                            {item.payments.map((payment) => (
                                                <div
                                                    key={payment.id}
                                                    className="grid gap-2 rounded-lg border p-3 text-sm"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span>
                                                            {formatPersianDateTime(
                                                                payment.paidAt,
                                                                props.policy
                                                                    .timezone,
                                                            )}
                                                            {payment.note
                                                                ? ' · ' +
                                                                  payment.note
                                                                : ''}
                                                            {payment.reversedAt
                                                                ? ' · ' +
                                                                  translate(
                                                                      locale,
                                                                      'financialPayment.payment.reversalReason',
                                                                  ) +
                                                                  ': ' +
                                                                  (payment.reversalReason ??
                                                                      '')
                                                                : ''}
                                                        </span>
                                                        <span className="flex flex-wrap items-center gap-2 font-medium tabular-nums">
                                                            <Badge
                                                                variant={
                                                                    payment.reversedAt
                                                                        ? 'destructive'
                                                                        : 'outline'
                                                                }
                                                            >
                                                                {translate(
                                                                    locale,
                                                                    payment.reversedAt
                                                                        ? 'financialPayment.paymentStatus.reversed'
                                                                        : 'financialPayment.paymentStatus.recorded',
                                                                )}
                                                            </Badge>
                                                            {money(
                                                                payment.amount,
                                                                payment.currency,
                                                            )}
                                                            {payment.accountAmount &&
                                                            payment.accountCurrency &&
                                                            payment.accountCurrency !==
                                                                payment.currency
                                                                ? ' · ' +
                                                                  translate(
                                                                      locale,
                                                                      'financialPayment.payment.accountAmount',
                                                                      {
                                                                          amount: payment.accountAmount,
                                                                          currency:
                                                                              payment.accountCurrency,
                                                                      },
                                                                  )
                                                                : ''}{' '}
                                                            · سند #
                                                            {
                                                                payment.journalEntryId
                                                            }
                                                            {payment.reversalJournalEntryId
                                                                ? ' · سند برگشت #' +
                                                                  payment.reversalJournalEntryId
                                                                : ''}
                                                        </span>
                                                    </div>
                                                    {payment.chequeLinked &&
                                                        !payment.reversedAt && (
                                                            <p className="text-xs text-muted-foreground">
                                                                {translate(
                                                                    locale,
                                                                    'financialPayment.payment.chequeLinked',
                                                                )}
                                                            </p>
                                                        )}
                                                    {props.canManage &&
                                                        !payment.reversedAt &&
                                                        !payment.chequeLinked && (
                                                            <form
                                                                className="grid gap-2 rounded-md bg-muted/40 p-3 sm:grid-cols-[minmax(0,1fr)_auto]"
                                                                onSubmit={(
                                                                    event,
                                                                ) => {
                                                                    event.preventDefault();
                                                                    void reversePayment(
                                                                        item,
                                                                        payment,
                                                                    );
                                                                }}
                                                            >
                                                                <div className="grid gap-1">
                                                                    <label
                                                                        htmlFor={
                                                                            'payable-' +
                                                                            payment.id +
                                                                            '-reverse-reason'
                                                                        }
                                                                        className="text-xs font-medium"
                                                                    >
                                                                        {translate(
                                                                            locale,
                                                                            'financialPayment.field.reversalReason',
                                                                        )}
                                                                    </label>
                                                                    <textarea
                                                                        id={
                                                                            'payable-' +
                                                                            payment.id +
                                                                            '-reverse-reason'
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
                                                                        ) => {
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
                                                                            );
                                                                            setReversalErrors(
                                                                                (
                                                                                    current,
                                                                                ) => {
                                                                                    const next =
                                                                                        {
                                                                                            ...current,
                                                                                        };
                                                                                    delete next[
                                                                                        payment
                                                                                            .id
                                                                                    ];
                                                                                    return next;
                                                                                },
                                                                            );
                                                                        }}
                                                                        minLength={
                                                                            5
                                                                        }
                                                                        maxLength={
                                                                            500
                                                                        }
                                                                        rows={2}
                                                                        required
                                                                        aria-invalid={Boolean(
                                                                            reversalErrors[
                                                                                payment
                                                                                    .id
                                                                            ],
                                                                        )}
                                                                        aria-describedby={
                                                                            reversalErrors[
                                                                                payment
                                                                                    .id
                                                                            ]
                                                                                ? 'payable-' +
                                                                                  payment.id +
                                                                                  '-reverse-error'
                                                                                : undefined
                                                                        }
                                                                        className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                                    />
                                                                    <InputError
                                                                        id={
                                                                            'payable-' +
                                                                            payment.id +
                                                                            '-reverse-error'
                                                                        }
                                                                        role="alert"
                                                                        message={
                                                                            reversalErrors[
                                                                                payment
                                                                                    .id
                                                                            ]
                                                                        }
                                                                    />
                                                                </div>
                                                                <div className="flex items-end">
                                                                    <Button
                                                                        type="submit"
                                                                        size="sm"
                                                                        variant="destructive"
                                                                        disabled={
                                                                            busy !==
                                                                                null ||
                                                                            reversingPaymentId !==
                                                                                null
                                                                        }
                                                                    >
                                                                        {reversingPaymentId ===
                                                                        payment.id
                                                                            ? translate(
                                                                                  locale,
                                                                                  'financialPayment.action.reversingPayment',
                                                                              )
                                                                            : translate(
                                                                                  locale,
                                                                                  'financialPayment.action.reversePayment',
                                                                              )}
                                                                    </Button>
                                                                </div>
                                                            </form>
                                                        )}
                                                    {props.canManage &&
                                                        item.sourceType !==
                                                            'payroll' &&
                                                        payment.reversedAt ===
                                                            null &&
                                                        !payment.chequeLinked && (
                                                            <div className="flex w-full flex-wrap items-center gap-2">
                                                                <input
                                                                    type="text"
                                                                    maxLength={
                                                                        500
                                                                    }
                                                                    value={
                                                                        reversalReasons[
                                                                            payment
                                                                                .id
                                                                        ] ?? ''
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
                                                                    placeholder="دلیل برگشت پرداخت"
                                                                    aria-label={
                                                                        'دلیل برگشت پرداخت ' +
                                                                        payment.id
                                                                    }
                                                                    className="min-w-0 flex-1 rounded-md border bg-background px-3 py-2 text-sm"
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        busy !==
                                                                        null
                                                                    }
                                                                    onClick={() =>
                                                                        reversePayment(
                                                                            item,
                                                                            payment,
                                                                        )
                                                                    }
                                                                >
                                                                    برگشت پرداخت
                                                                </Button>
                                                            </div>
                                                        )}
                                                    {props.canManage &&
                                                        payment.reversedAt ===
                                                            null &&
                                                        payment.chequeLinked && (
                                                            <p className="text-xs text-muted-foreground">
                                                                این پرداخت به چک
                                                                متصل است؛ برگشت
                                                                آن فقط از بخش
                                                                مدیریت و برگشت
                                                                تسویه چک انجام
                                                                می‌شود.
                                                            </p>
                                                        )}
                                                </div>
                                            ))}
                                        </section>
                                    )}

                                    {props.canManage &&
                                        ['open', 'partially_paid'].includes(
                                            item.status,
                                        ) && (
                                            <form
                                                id={`payable-payment-form-${item.id}`}
                                                noValidate
                                                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 xl:grid-cols-4"
                                                onSubmit={(event) => {
                                                    event.preventDefault();
                                                    void pay(item).catch(() => {
                                                        setNotice(
                                                            'پرداخت انجام نشد؛ وضعیت اتصال و اطلاعات پرداخت را بررسی کنید.',
                                                        );
                                                        setBusy(null);
                                                    });
                                                }}
                                            >
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        مبلغ پرداخت (
                                                        {item.currency})
                                                    </span>
                                                    <MoneyInput
                                                        id={`payable-${item.id}-payment-amount`}
                                                        required
                                                        aria-invalid={Boolean(
                                                            paymentFieldError(
                                                                item,
                                                                'amount',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            paymentFieldError(
                                                                item,
                                                                'amount',
                                                            )
                                                                ? `payable-${item.id}-payment-amount-error`
                                                                : undefined
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                validationKey(
                                                                    item,
                                                                    'payment',
                                                                    'amount',
                                                                ),
                                                            )
                                                        }
                                                        value={
                                                            amounts[item.id] ??
                                                            item.remaining
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) => {
                                                            setAmounts(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        value,
                                                                }),
                                                            );
                                                            clearPaymentFieldError(
                                                                item,
                                                                'amount',
                                                            );
                                                        }}
                                                        currency={item.currency}
                                                        min="0.0001"
                                                        max={item.remaining}
                                                    />
                                                    <InputError
                                                        id={`payable-${item.id}-payment-amount-error`}
                                                        role="alert"
                                                        message={paymentFieldError(
                                                            item,
                                                            'amount',
                                                        )}
                                                    />
                                                </label>
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        {translate(
                                                            locale,
                                                            'financialPayment.field.account',
                                                        )}
                                                    </span>
                                                    <select
                                                        id={`payable-${item.id}-payment-financial_account_id`}
                                                        required
                                                        aria-invalid={Boolean(
                                                            paymentFieldError(
                                                                item,
                                                                'financial_account_id',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            paymentFieldError(
                                                                item,
                                                                'financial_account_id',
                                                            )
                                                                ? `payable-${item.id}-payment-financial_account_id-error`
                                                                : undefined
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                validationKey(
                                                                    item,
                                                                    'payment',
                                                                    'financial_account_id',
                                                                ),
                                                            )
                                                        }
                                                        value={
                                                            accounts[item.id] ??
                                                            ''
                                                        }
                                                        onChange={(event) => {
                                                            setAccounts(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            );
                                                            clearPaymentFieldError(
                                                                item,
                                                                'financial_account_id',
                                                            );
                                                            setAccountAmounts(
                                                                (current) => {
                                                                    const next =
                                                                        {
                                                                            ...current,
                                                                        };
                                                                    delete next[
                                                                        item.id
                                                                    ];
                                                                    return next;
                                                                },
                                                            );
                                                            setAccountExchangeRates(
                                                                (current) => {
                                                                    const next =
                                                                        {
                                                                            ...current,
                                                                        };
                                                                    delete next[
                                                                        item.id
                                                                    ];
                                                                    return next;
                                                                },
                                                            );
                                                            clearPaymentFieldError(
                                                                item,
                                                                'account_amount',
                                                            );
                                                            clearPaymentFieldError(
                                                                item,
                                                                'account_exchange_rate',
                                                            );
                                                        }}
                                                        className="h-11 rounded-md border bg-background px-3"
                                                    >
                                                        <option value="">
                                                            انتخاب حساب
                                                        </option>
                                                        {selectableAccounts.map(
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
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        account.currency
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <InputError
                                                        id={`payable-${item.id}-payment-financial_account_id-error`}
                                                        role="alert"
                                                        message={paymentFieldError(
                                                            item,
                                                            'financial_account_id',
                                                        )}
                                                    />
                                                </label>
                                                {needsAccountConversion(item) &&
                                                    selectedAccountFor(
                                                        item,
                                                    ) && (
                                                        <>
                                                            <label className="grid gap-1 text-sm">
                                                                <span>
                                                                    {translate(
                                                                        locale,
                                                                        'financialPayment.field.accountAmount',
                                                                    )}
                                                                </span>
                                                                <MoneyInput
                                                                    id={`payable-${item.id}-payment-account_amount`}
                                                                    required
                                                                    value={
                                                                        accountAmounts[
                                                                            item
                                                                                .id
                                                                        ] ?? ''
                                                                    }
                                                                    onValueChange={(
                                                                        value,
                                                                    ) => {
                                                                        setAccountAmounts(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [item.id]:
                                                                                    value,
                                                                            }),
                                                                        );
                                                                        clearPaymentFieldError(
                                                                            item,
                                                                            'account_amount',
                                                                        );
                                                                    }}
                                                                    currency={
                                                                        selectedAccountFor(
                                                                            item,
                                                                        )
                                                                            ?.currency ??
                                                                        item.currency
                                                                    }

                                                                    maximumFractionDigits={accountCurrencyFractionDigits(
                                                                        item,
                                                                    )}
                                                                    showTomanEquivalent={
                                                                        false
                                                                    }
                                                                    aria-invalid={Boolean(
                                                                        paymentFieldError(
                                                                            item,
                                                                            'account_amount',
                                                                        ),
                                                                    )}
                                                                    aria-describedby={
                                                                        paymentFieldError(
                                                                            item,
                                                                            'account_amount',
                                                                        )
                                                                            ? `payable-${item.id}-payment-account_amount-error`
                                                                            : undefined
                                                                    }
                                                                    min="0.0001"
                                                                    density="compact"
                                                                />
                                                                <InputError
                                                                    id={`payable-${item.id}-payment-account_amount-error`}
                                                                    role="alert"
                                                                    message={paymentFieldError(
                                                                        item,
                                                                        'account_amount',
                                                                    )}
                                                                />
                                                            </label>
                                                            <label className="grid gap-1 text-sm">
                                                                <span>
                                                                    {translate(
                                                                        locale,
                                                                        'financialPayment.field.accountExchangeRate',
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {
                                                                        props
                                                                            .policy
                                                                            .currency
                                                                    }
                                                                </span>
                                                                <input
                                                                    id={`payable-${item.id}-payment-account_exchange_rate`}
                                                                    required
                                                                    inputMode="decimal"
                                                                    value={
                                                                        accountExchangeRates[
                                                                            item
                                                                                .id
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) => {
                                                                        setAccountExchangeRates(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [item.id]:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            }),
                                                                        );
                                                                        clearPaymentFieldError(
                                                                            item,
                                                                            'account_exchange_rate',
                                                                        );
                                                                    }}
                                                                    onBlur={() =>
                                                                        validation.validateField(
                                                                            validationKey(
                                                                                item,
                                                                                'payment',
                                                                                'account_exchange_rate',
                                                                            ),
                                                                        )
                                                                    }
                                                                    aria-invalid={Boolean(
                                                                        paymentFieldError(
                                                                            item,
                                                                            'account_exchange_rate',
                                                                        ),
                                                                    )}
                                                                    aria-describedby={
                                                                        paymentFieldError(
                                                                            item,
                                                                            'account_exchange_rate',
                                                                        )
                                                                            ? `payable-${item.id}-payment-account_exchange_rate-error`
                                                                            : undefined
                                                                    }
                                                                    className="h-11 rounded-md border bg-background px-3"
                                                                />
                                                                <InputError
                                                                    id={`payable-${item.id}-payment-account_exchange_rate-error`}
                                                                    role="alert"
                                                                    message={paymentFieldError(
                                                                        item,
                                                                        'account_exchange_rate',
                                                                    )}
                                                                />
                                                            </label>
                                                        </>
                                                    )}
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        {translate(
                                                            locale,
                                                            'financialPayment.field.exchangeRate',
                                                        )}{' '}
                                                        ·{' '}
                                                        {props.policy.currency}
                                                    </span>
                                                    <input
                                                        id={`payable-${item.id}-payment-exchange_rate`}
                                                        required={
                                                            item.currency !==
                                                            props.policy
                                                                .currency
                                                        }
                                                        aria-invalid={Boolean(
                                                            paymentFieldError(
                                                                item,
                                                                'exchange_rate',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            paymentFieldError(
                                                                item,
                                                                'exchange_rate',
                                                            )
                                                                ? `payable-${item.id}-payment-exchange_rate-error`
                                                                : undefined
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                validationKey(
                                                                    item,
                                                                    'payment',
                                                                    'exchange_rate',
                                                                ),
                                                            )
                                                        }
                                                        inputMode="decimal"
                                                        value={
                                                            paymentRates[
                                                                item.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) => {
                                                            setPaymentRates(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            );
                                                            clearPaymentFieldError(
                                                                item,
                                                                'exchange_rate',
                                                            );
                                                        }}
                                                        placeholder="در صورت نیاز"
                                                        className="h-11 rounded-md border bg-background px-3"
                                                    />
                                                    <InputError
                                                        id={`payable-${item.id}-payment-exchange_rate-error`}
                                                        role="alert"
                                                        message={paymentFieldError(
                                                            item,
                                                            'exchange_rate',
                                                        )}
                                                    />
                                                </label>
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        {translate(
                                                            locale,
                                                            'financialPayment.field.note',
                                                        )}
                                                    </span>
                                                    <input
                                                        id={`payable-${item.id}-payment-note`}
                                                        maxLength={255}
                                                        aria-invalid={Boolean(
                                                            paymentFieldError(
                                                                item,
                                                                'note',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            paymentFieldError(
                                                                item,
                                                                'note',
                                                            )
                                                                ? `payable-${item.id}-payment-note-error`
                                                                : undefined
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                validationKey(
                                                                    item,
                                                                    'payment',
                                                                    'note',
                                                                ),
                                                            )
                                                        }
                                                        value={
                                                            notes[item.id] ?? ''
                                                        }
                                                        onChange={(event) => {
                                                            setNotes(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            );
                                                            clearPaymentFieldError(
                                                                item,
                                                                'note',
                                                            );
                                                        }}
                                                        placeholder="اختیاری"
                                                        className="h-11 rounded-md border bg-background px-3"
                                                    />
                                                    <InputError
                                                        id={`payable-${item.id}-payment-note-error`}
                                                        role="alert"
                                                        message={paymentFieldError(
                                                            item,
                                                            'note',
                                                        )}
                                                    />
                                                </label>
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        busy !== null ||
                                                        selectableAccounts.length ===
                                                            0
                                                    }
                                                    className="sm:col-span-2 xl:col-span-4"
                                                >
                                                    <CreditCard className="size-4" />{' '}
                                                    {translate(
                                                        locale,
                                                        'financialPayment.action.pay',
                                                    )}
                                                </Button>
                                            </form>
                                        )}
                                </CardContent>
                            </Card>
                        );
                    })
                )}
            </div>
        </>
    );
}
