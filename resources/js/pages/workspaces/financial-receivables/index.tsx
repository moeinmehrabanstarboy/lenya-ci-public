import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useRef, useState } from 'react';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { Badge } from '@/components/ui/badge';
import { MoneyInput } from '@/components/ui/money-input';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import { PageContextHeader } from '@/components/page-context-header';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import {
    clearFinancialPaymentReversalAttempt,
    getFinancialPaymentReversalAttempt,
} from '@/lib/financial-payment-reversal-attempt';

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
    receivedAt: string;
    note: string | null;
    journalEntryId: number;
    reversedAt: string | null;
    reversalJournalEntryId: number | null;
    reversedBy: number | null;
    reversalReason: string | null;
    chequeLinked: boolean;
    accountAmount: string | null;
    accountCurrency: string | null;
    accountExchangeRate: string | null;
};

type CreditNoteApplication = {
    id: number;
    targetReceivableNumber: string;
    amount: string;
    sourceBaseAmount: string;
    receivableBaseAmount: string;
    fxDifference: string;
    currency: string;
    reason: string;
    journalEntryId: number;
    createdAt: string;
};
type CreditNoteRefund = {
    id: number;
    amount: string;
    sourceBaseAmount: string;
    refundBaseAmount: string;
    fxDifference: string;
    exchangeRate: string;
    currency: string;
    reason: string;
    financialAccountName: string;
    journalEntryId: number;
    reversalJournalEntryId: number | null;
    reversalReason: string | null;
    reversedAt: string | null;
    createdAt: string;
};
type CreditNote = {
    id: number;
    number: string;
    amount: string;
    appliedAmount: string;
    refundAmount: string;
    refundAccountCurrency: string | null;
    refundAccountAmount: string | null;
    customerCreditAmount: string;
    availableCustomerCreditAmount: string;
    refundedAmount: string;
    applications: CreditNoteApplication[];
    refunds: CreditNoteRefund[];
    currency: string;
    reason: string;
    createdAt: string;
    journalEntryId: number;
};
type AvailableCredit = {
    id: number;
    sourceReceivableId: number;
    sourceReceivableNumber: string;
    number: string;
    customerPartyId: number;
    currency: string;
    availableAmount: string;
    availableBaseAmount: string;
    maxApplyAmount: string;
    reason: string;
    createdAt: string;
    branchId: number | null;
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
    credited: string;
    remaining: string;
    status: string;
    journalEntryId: number | null;
    payments: Payment[];
    creditNotes: CreditNote[];
    availableCredits: AvailableCredit[];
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
    receivables: Receivable[];
    agingSummary: AgingSummary;
    accounts: Account[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};
const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'receive-' + Date.now() + '-' + Math.random().toString(36).slice(2);
export default function FinancialReceivablesPage() {
    const props = usePage().props as unknown as Props;
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [accounts, setAccounts] = useState<Record<number, string>>({});
    const [rates, setRates] = useState<Record<number, string>>({});
    const [accountAmounts, setAccountAmounts] = useState<
        Record<number, string>
    >({});
    const [accountExchangeRates, setAccountExchangeRates] = useState<
        Record<number, string>
    >({});
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState<number | null>(null);
    const paymentAttempts = useRef<PaymentAttemptMap>({});
    const creditApplicationAttempts = useRef<
        Record<string, { signature: string; idempotencyKey: string }>
    >({});
    const creditRefundAttempts = useRef<
        Record<string, { signature: string; idempotencyKey: string }>
    >({});
    const [creditRefundAccounts, setCreditRefundAccounts] = useState<
        Record<number, string>
    >({});
    const [creditRefundAmounts, setCreditRefundAmounts] = useState<
        Record<number, string>
    >({});
    const [creditRefundReasons, setCreditRefundReasons] = useState<
        Record<number, string>
    >({});
    const creditRefundReversalAttempts = useRef<
        Record<number, { reason: string; idempotencyKey: string }>
    >({});
    const [creditRefundReversalReasons, setCreditRefundReversalReasons] =
        useState<Record<number, string>>({});
    const [creditSelections, setCreditSelections] = useState<
        Record<number, string>
    >({});
    const [creditAmounts, setCreditAmounts] = useState<Record<number, string>>(
        {},
    );
    const [creditReasons, setCreditReasons] = useState<Record<number, string>>(
        {},
    );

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
    const errors = Object.values(props.errors ?? {}).filter(Boolean);

    function selectedAccountFor(item: Receivable): Account | undefined {
        const accountId = Number(accounts[item.id] ?? 0);
        return props.accounts.find((account) => account.id === accountId);
    }

    function needsAccountConversion(item: Receivable): boolean {
        const account = selectedAccountFor(item);
        return Boolean(
            account &&
            account.currency !== item.currency &&
            account.currency !== props.policy.currency,
        );
    }

    function accountCurrencyFractionDigits(item: Receivable): number {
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
        props.receivables.forEach((item) => {
            values[`receivable.${item.id}.amount`] =
                amounts[item.id] ?? item.remaining;
            values[`receivable.${item.id}.financial_account_id`] =
                accounts[item.id] ?? '';
            values[`receivable.${item.id}.exchange_rate`] =
                rates[item.id] ??
                (item.currency === props.policy.currency ? '1' : '');
            values[`receivable.${item.id}.account_amount`] =
                accountAmounts[item.id] ?? '';
            values[`receivable.${item.id}.account_exchange_rate`] =
                accountExchangeRates[item.id] ?? '';
            values[`receivable.${item.id}.note`] = notes[item.id] ?? '';
        });
        return values;
    }, [
        props.receivables,
        props.policy.currency,
        amounts,
        accounts,
        rates,
        accountAmounts,
        accountExchangeRates,
        notes,
    ]);
    const validationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, unknown>> = {};
        props.receivables.forEach((item) => {
            schema[`receivable.${item.id}.amount`] = {
                label: translate(locale, 'financialPayment.field.amount'),
                type: 'number',
                required: true,
                min: 0.0001,
                max: Number(item.remaining),
                decimalPlaces: 4,
            };
            schema[`receivable.${item.id}.financial_account_id`] = {
                label: translate(locale, 'financialPayment.field.account'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`receivable.${item.id}.exchange_rate`] = {
                label: translate(locale, 'financialPayment.field.exchangeRate'),
                type: 'number',
                required: item.currency !== props.policy.currency,
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`receivable.${item.id}.account_amount`] = {
                label: translate(
                    locale,
                    'financialPayment.field.accountAmount',
                ),
                type: 'number',
                required: needsAccountConversion(item),
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`receivable.${item.id}.account_exchange_rate`] = {
                label: translate(
                    locale,
                    'financialPayment.field.accountExchangeRate',
                ),
                type: 'number',
                required: needsAccountConversion(item),
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[`receivable.${item.id}.note`] = {
                label: translate(locale, 'financialPayment.field.note'),
                maxLength: 255,
            };
        });
        return schema;
    }, [
        props.receivables,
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

    function validationKey(item: Receivable, field: string): string {
        return `receivable.${item.id}.${field}`;
    }

    function fieldError(item: Receivable, field: string): string | undefined {
        return (
            paymentErrors[item.id]?.[field] ??
            validation.errors[validationKey(item, field)]
        );
    }

    function clearFieldError(item: Receivable, field: string): void {
        validation.clearFieldError(validationKey(item, field));
        setPaymentErrors((current) => {
            const itemErrors = { ...current[item.id] };
            delete itemErrors[field];
            return { ...current, [item.id]: itemErrors };
        });
    }

    function focusPaymentField(item: Receivable, field: string): void {
        window.requestAnimationFrame(() => {
            document.getElementById(`receivable-${item.id}-${field}`)?.focus();
        });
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

    async function receive(item: Receivable) {
        const accountId = accounts[item.id] ?? '';
        const amount = amounts[item.id] ?? item.remaining;
        const needsAccountFx = needsAccountConversion(item);
        const accountAmount = accountAmounts[item.id] ?? '';
        const accountExchangeRate = accountExchangeRates[item.id] ?? '';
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
                validation.validateField(validationKey(item, field)),
            )
            .every(Boolean);

        if (!isValid) {
            setNotice(translate(locale, 'forms.validation.summary'));
            const firstInvalid = fields.find((field) =>
                fieldError(item, field),
            );
            if (firstInvalid) focusPaymentField(item, firstInvalid);
            return;
        }

        if (
            !window.confirm(
                translate(
                    locale,
                    'financialPayment.confirm.receiveReceivable',
                    {
                        amount,
                        currency: item.currency,
                        number: item.number,
                    },
                ),
            )
        ) {
            return;
        }

        setBusy(item.id);

        const exchangeRate =
            rates[item.id] ??
            (item.currency === props.policy.currency ? '1' : '');
        const note = notes[item.id] ?? '';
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
            'lenya:financial-receivable-payment:' +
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
                : (attempts[payloadSignature] ?? key());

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
                '/financial-receivables/' +
                item.id +
                '/payments',
            {
                amount,
                financial_account_id: accountId,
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
                        'workspace.financial_receivable.payment.receive',
                    );
                    delete paymentAttempts.current[item.id];
                    if (typeof window !== 'undefined') {
                        try {
                            window.sessionStorage.removeItem(sessionKey);
                        } catch {
                            // The server accepted the receipt; cleanup is best-effort.
                        }
                    }
                    setNotice(
                        translate(
                            locale,
                            'financialPayment.receivable.received',
                            { number: item.number },
                        ),
                    );
                    setPaymentErrors((current) => {
                        const next = { ...current };
                        delete next[item.id];
                        return next;
                    });
                    fields.forEach((field) =>
                        validation.clearFieldError(validationKey(item, field)),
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
                            'financialPayment.receivable.receiveFailed',
                        ),
                    );
                    const firstInvalid = fields.find(
                        (field) =>
                            (serverErrors as Record<string, string>)[field],
                    );
                    if (firstInvalid) focusPaymentField(item, firstInvalid);
                },
                onFinish: () => setBusy(null),
            },
        );
    }

    function applyCustomerCredit(item: Receivable) {
        const creditNoteId = Number(creditSelections[item.id] ?? '');
        const credit = item.availableCredits.find(
            (candidate) => candidate.id === creditNoteId,
        );
        const amount = (
            creditAmounts[item.id] ??
            credit?.maxApplyAmount ??
            ''
        ).trim();
        const reason = (creditReasons[item.id] ?? '').trim();

        if (!credit || !amount || busy !== null) {
            setNotice('اعتبار مشتری و مبلغ تهاتر را انتخاب کنید.');
            return;
        }
        if (reason.length > 500) {
            setNotice('شرح تهاتر نباید بیش از ۵۰۰ نویسه باشد.');
            return;
        }

        const attemptKey = item.id + ':' + credit.id;
        const signature = amount + '|' + reason;
        const previous = creditApplicationAttempts.current[attemptKey];
        const idempotencyKey =
            previous?.signature === signature ? previous.idempotencyKey : key();
        creditApplicationAttempts.current[attemptKey] = {
            signature,
            idempotencyKey,
        };
        setBusy(item.id);

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-receivables/' +
                item.id +
                '/credit-notes/' +
                credit.id +
                '/apply',
            {
                amount,
                reason,
                idempotency_key: idempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete creditApplicationAttempts.current[attemptKey];
                    setCreditSelections((current) => ({
                        ...current,
                        [item.id]: '',
                    }));
                    setCreditAmounts((current) => ({
                        ...current,
                        [item.id]: '',
                    }));
                    setCreditReasons((current) => ({
                        ...current,
                        [item.id]: '',
                    }));
                    setNotice(
                        'اعتبار مشتری با فاکتور ' + item.number + ' تهاتر شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'تهاتر اعتبار انجام نشد؛ مانده اعتبار، مشتری و ارز فاکتور را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function refundCustomerCredit(item: Receivable, note: CreditNote) {
        const accountId = creditRefundAccounts[note.id] ?? '';
        const amount = (
            creditRefundAmounts[note.id] ?? note.availableCustomerCreditAmount
        ).trim();
        const reason = (creditRefundReasons[note.id] ?? '').trim();

        if (!accountId || !amount || busy !== null) {
            setNotice(
                'مبلغ و حساب صندوق/بانک برای بازپرداخت اعتبار را انتخاب کنید.',
            );
            return;
        }
        if (reason.length > 500) {
            setNotice('شرح بازپرداخت نباید بیش از ۵۰۰ نویسه باشد.');
            return;
        }

        const attemptKey = String(note.id);
        const signature = accountId + '|' + amount + '|' + reason;
        const previous = creditRefundAttempts.current[attemptKey];
        const idempotencyKey =
            previous?.signature === signature ? previous.idempotencyKey : key();
        creditRefundAttempts.current[attemptKey] = {
            signature,
            idempotencyKey,
        };
        setBusy(item.id);

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-receivables/' +
                item.id +
                '/credit-notes/' +
                note.id +
                '/refund',
            {
                amount,
                financial_account_id: Number(accountId),
                reason,
                idempotency_key: idempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete creditRefundAttempts.current[attemptKey];
                    setCreditRefundAmounts((current) => ({
                        ...current,
                        [note.id]: '',
                    }));
                    setCreditRefundReasons((current) => ({
                        ...current,
                        [note.id]: '',
                    }));
                    setNotice(
                        'بازپرداخت اعتبار ' +
                            note.number +
                            ' ثبت و در دفترکل تسویه شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'بازپرداخت انجام نشد؛ مانده اعتبار، ارز و حساب صندوق/بانک را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function reverseCustomerCreditRefund(
        item: Receivable,
        note: CreditNote,
        refund: CreditNoteRefund,
    ) {
        const reason = (creditRefundReversalReasons[refund.id] ?? '').trim();
        if (reason.length < 5 || reason.length > 500) {
            setNotice(
                'برای برگشت بازپرداخت، دلیل معتبر بین ۵ تا ۵۰۰ نویسه وارد کنید.',
            );
            return;
        }
        if (busy !== null) return;

        const previous = creditRefundReversalAttempts.current[refund.id];
        const idempotencyKey =
            previous?.reason === reason ? previous.idempotencyKey : key();
        creditRefundReversalAttempts.current[refund.id] = {
            reason,
            idempotencyKey,
        };
        setBusy(item.id);

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-receivables/' +
                item.id +
                '/credit-notes/' +
                note.id +
                '/refunds/' +
                refund.id +
                '/reverse',
            { reason, idempotency_key: idempotencyKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete creditRefundReversalAttempts.current[refund.id];
                    setCreditRefundReversalReasons((current) => ({
                        ...current,
                        [refund.id]: '',
                    }));
                    setNotice(
                        'بازپرداخت اعتبار برگشت داده شد؛ سابقه اصلی حفظ و مانده اعتبار بازیابی شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'برگشت بازپرداخت انجام نشد؛ وضعیت دوره حسابداری و دلیل برگشت را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    async function reversePayment(
        item: Receivable,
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
                .getElementById('receivable-' + payment.id + '-reverse-reason')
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
            'lenya:financial-receivable-reversal:' +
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
                '/financial-receivables/' +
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

    return (
        <>
            <Head title={'حساب‌های دریافتنی ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--receivables mx-auto max-w-7xl space-y-5 px-4 pt-3 pb-4 md:px-8 md:pt-5 md:pb-8"
            >
                <PageContextHeader
                    title="حساب‌های دریافتنی"
                    description={
                        props.workspace.name +
                        ' · ثبت دریافت‌های مشتری و پیگیری مانده مطالبات'
                    }
                    backHref={'/workspaces/' + props.workspace.id + '/ledger'}
                    backLabel="بازگشت به دفترکل"
                    dataTourTarget="financial-receivables-overview"
                />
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
                <section
                    aria-labelledby="receivable-aging-title"
                    className="space-y-4 rounded-xl border p-4"
                >
                    <div className="space-y-1">
                        <h2
                            id="receivable-aging-title"
                            className="font-semibold"
                        >
                            گزارش سنی مطالبات
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            به تاریخ{' '}
                            {formatPersianDate(props.agingSummary.asOf)} · ارزش
                            مبنای مانده بر پایه نرخ تاریخی سند
                        </p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        {[
                            {
                                label: 'سررسیدنشده',
                                value: props.agingSummary.totalsBase.notDue,
                            },
                            {
                                label: '۱ تا ۳۰ روز',
                                value: props.agingSummary.totalsBase.days1To30,
                            },
                            {
                                label: '۳۱ تا ۶۰ روز',
                                value: props.agingSummary.totalsBase.days31To60,
                            },
                            {
                                label: '۶۱ تا ۹۰ روز',
                                value: props.agingSummary.totalsBase.days61To90,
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
                                    {item.value}{' '}
                                    {props.agingSummary.baseCurrency}
                                </p>
                            </div>
                        ))}
                    </div>
                    {props.agingSummary.byCurrency.length > 0 && (
                        <div
                            role="region"
                            aria-label="جدول سنی مطالبات به تفکیک ارز؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="min-w-full text-right text-sm">
                                <thead>
                                    <tr className="border-b text-muted-foreground">
                                        <th className="p-2">ارز سند</th>
                                        <th className="p-2">سررسیدنشده</th>
                                        <th className="p-2">۱–۳۰ روز</th>
                                        <th className="p-2">۳۱–۶۰ روز</th>
                                        <th className="p-2">۶۱–۹۰ روز</th>
                                        <th className="p-2">بیش از ۹۰ روز</th>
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
                                                    {row.local.notDue}{' '}
                                                    {row.currency}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {row.local.days1To30}{' '}
                                                    {row.currency}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {row.local.days31To60}{' '}
                                                    {row.currency}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {row.local.days61To90}{' '}
                                                    {row.currency}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {row.local.over90}{' '}
                                                    {row.currency}
                                                </td>
                                                <td className="p-2 font-semibold tabular-nums">
                                                    {row.local.outstanding}{' '}
                                                    {row.currency}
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
                            نرخ تاریخی مبنا برای{' '}
                            {props.agingSummary.missingBaseCount} سند ارزی ثبت
                            نشده است؛ این موارد در جمع ارز مبنا صفر لحاظ شده‌اند.
                        </p>
                    )}
                </section>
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
                <section
                    className="space-y-4"
                    data-lenya-tour-target="financial-receivables-records"
                >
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
                                className="mt-4 inline-flex h-11 items-center rounded-lg border px-4 text-sm font-semibold hover:bg-muted"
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
                                    {translate(
                                        locale,
                                        'financialPayment.receivable.status.' +
                                            (item.status === 'partially_paid'
                                                ? 'partiallyPaid'
                                                : item.status),
                                    )}
                                </span>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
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
                                        بستانکاری اعمال‌شده
                                    </p>
                                    <p className="font-semibold tabular-nums">
                                        {item.credited} {item.currency}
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
                            {item.creditNotes.length > 0 && (
                                <details className="rounded-lg border p-3 text-sm">
                                    <summary className="cursor-pointer font-medium">
                                        اسناد بستانکاری (
                                        {item.creditNotes.length})
                                    </summary>
                                    <ul className="mt-3 space-y-3">
                                        {item.creditNotes.map((note) => (
                                            <li
                                                key={note.id}
                                                className="space-y-1 border-t pt-3"
                                            >
                                                <div className="flex flex-wrap justify-between gap-2">
                                                    <span className="font-medium">
                                                        {note.number} ·{' '}
                                                        {note.amount}{' '}
                                                        {note.currency}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {formatPersianDateTime(
                                                            note.createdAt,
                                                            props.policy
                                                                .timezone,
                                                        )}
                                                    </span>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    اعمال به دریافتنی:{' '}
                                                    {note.appliedAmount}{' '}
                                                    {note.currency}
                                                    {' · '}بازپرداخت نقدی:{' '}
                                                    {note.refundAmount}{' '}
                                                    {note.currency}
                                                    {note.refundAccountAmount !==
                                                        null &&
                                                        note.refundAccountCurrency !==
                                                            null && (
                                                            <>
                                                                {' · '}ثبت در
                                                                حساب:{' '}
                                                                {
                                                                    note.refundAccountAmount
                                                                }{' '}
                                                                {
                                                                    note.refundAccountCurrency
                                                                }
                                                            </>
                                                        )}
                                                    {' · '}اعتبار مشتری:{' '}
                                                    {note.customerCreditAmount}{' '}
                                                    {note.currency}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {note.reason} · سند دفترکل #
                                                    {note.journalEntryId}
                                                </p>
                                                {note.customerCreditAmount !==
                                                    '0.0000' &&
                                                    note.customerCreditAmount !==
                                                        '0' && (
                                                        <p className="text-xs text-muted-foreground">
                                                            اعتبار قابل استفاده:{' '}
                                                            {
                                                                note.availableCustomerCreditAmount
                                                            }{' '}
                                                            {note.currency}
                                                        </p>
                                                    )}
                                                {note.refunds.length > 0 && (
                                                    <details className="rounded-md bg-muted/40 p-2 text-xs">
                                                        <summary className="cursor-pointer font-medium">
                                                            سوابق بازپرداخت (
                                                            {
                                                                note.refunds
                                                                    .length
                                                            }
                                                            )
                                                        </summary>
                                                        <ul className="mt-2 space-y-2">
                                                            {note.refunds.map(
                                                                (refund) => (
                                                                    <li
                                                                        key={
                                                                            refund.id
                                                                        }
                                                                        className="border-t pt-2"
                                                                    >
                                                                        <p>
                                                                            {
                                                                                refund.amount
                                                                            }{' '}
                                                                            {
                                                                                refund.currency
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            {
                                                                                refund.financialAccountName
                                                                            }
                                                                        </p>
                                                                        <p className="text-muted-foreground">
                                                                            ارزش
                                                                            دفتری:{' '}
                                                                            {
                                                                                refund.sourceBaseAmount
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            مبلغ
                                                                            پرداخت‌شده
                                                                            مبنا:{' '}
                                                                            {
                                                                                refund.refundBaseAmount
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            اختلاف
                                                                            ارز:{' '}
                                                                            {
                                                                                refund.fxDifference
                                                                            }
                                                                        </p>
                                                                        <p className="text-muted-foreground">
                                                                            {
                                                                                refund.reason
                                                                            }{' '}
                                                                            ·
                                                                            سند
                                                                            دفترکل
                                                                            #
                                                                            {
                                                                                refund.journalEntryId
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            {formatPersianDateTime(
                                                                                refund.createdAt,
                                                                                props
                                                                                    .policy
                                                                                    .timezone,
                                                                            )}
                                                                        </p>
                                                                        {refund.reversedAt !==
                                                                        null ? (
                                                                            <p className="mt-1 text-amber-700 dark:text-amber-300">
                                                                                برگشت‌شده
                                                                                در{' '}
                                                                                {formatPersianDateTime(
                                                                                    refund.reversedAt,
                                                                                    props
                                                                                        .policy
                                                                                        .timezone,
                                                                                )}
                                                                                {refund.reversalJournalEntryId !==
                                                                                    null &&
                                                                                    ' · سند معکوس #' +
                                                                                        refund.reversalJournalEntryId}
                                                                                {refund.reversalReason !==
                                                                                    null &&
                                                                                    ' · ' +
                                                                                        refund.reversalReason}
                                                                            </p>
                                                                        ) : props.canManage ? (
                                                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                                                <input
                                                                                    maxLength={
                                                                                        500
                                                                                    }
                                                                                    minLength={
                                                                                        5
                                                                                    }
                                                                                    className="h-9 min-w-48 flex-1 rounded-md border bg-background px-3 text-xs"
                                                                                    value={
                                                                                        creditRefundReversalReasons[
                                                                                            refund
                                                                                                .id
                                                                                        ] ??
                                                                                        ''
                                                                                    }
                                                                                    onChange={(
                                                                                        event,
                                                                                    ) =>
                                                                                        setCreditRefundReversalReasons(
                                                                                            (
                                                                                                current,
                                                                                            ) => ({
                                                                                                ...current,
                                                                                                [refund.id]:
                                                                                                    event
                                                                                                        .target
                                                                                                        .value,
                                                                                            }),
                                                                                        )
                                                                                    }
                                                                                    placeholder="دلیل برگشت بازپرداخت"
                                                                                />
                                                                                <button
                                                                                    type="button"
                                                                                    disabled={
                                                                                        busy !==
                                                                                        null
                                                                                    }
                                                                                    onClick={() =>
                                                                                        reverseCustomerCreditRefund(
                                                                                            item,
                                                                                            note,
                                                                                            refund,
                                                                                        )
                                                                                    }
                                                                                    className="h-9 rounded-md border px-3 text-xs font-medium disabled:opacity-50"
                                                                                >
                                                                                    {busy ===
                                                                                    item.id
                                                                                        ? 'در حال ثبت…'
                                                                                        : 'برگشت بازپرداخت'}
                                                                                </button>
                                                                            </div>
                                                                        ) : null}
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </details>
                                                )}
                                                {note.availableCustomerCreditAmount !==
                                                    '0.0000' &&
                                                    note.availableCustomerCreditAmount !==
                                                        '0' &&
                                                    props.canManage && (
                                                        <div className="space-y-3 rounded-md border p-3">
                                                            <div>
                                                                <p className="text-sm font-medium">
                                                                    بازپرداخت
                                                                    اعتبار
                                                                    باقی‌مانده
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    مبلغ تا سقف
                                                                    اعتبار
                                                                    باقی‌مانده
                                                                    قابل پرداخت
                                                                    است؛ کاهش
                                                                    بدهی مشتری و
                                                                    اختلاف تسعیر
                                                                    در دفترکل
                                                                    ثبت می‌شود.
                                                                </p>
                                                            </div>
                                                            <div className="grid gap-3 md:grid-cols-3">
                                                                <label className="space-y-1 text-xs">
                                                                    حساب
                                                                    صندوق/بانک
                                                                    <select
                                                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                                                        value={
                                                                            creditRefundAccounts[
                                                                                note
                                                                                    .id
                                                                            ] ??
                                                                            ''
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setCreditRefundAccounts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [note.id]:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                }),
                                                                            )
                                                                        }
                                                                    >
                                                                        <option value="">
                                                                            انتخاب
                                                                            حساب
                                                                        </option>
                                                                        {props.accounts
                                                                            .filter(
                                                                                (
                                                                                    account,
                                                                                ) =>
                                                                                    [
                                                                                        note.currency.toUpperCase(),
                                                                                        props.policy.currency.toUpperCase(),
                                                                                    ].includes(
                                                                                        account.currency.toUpperCase(),
                                                                                    ),
                                                                            )
                                                                            .map(
                                                                                (
                                                                                    account,
                                                                                ) => (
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
                                                                </label>
                                                                <label className="space-y-1 text-xs">
                                                                    مبلغ
                                                                    بازپرداخت
                                                                    <MoneyInput
                                                                        value={
                                                                            creditRefundAmounts[
                                                                                note
                                                                                    .id
                                                                            ] ??
                                                                            note.availableCustomerCreditAmount
                                                                        }
                                                                        onValueChange={(
                                                                            value,
                                                                        ) =>
                                                                            setCreditRefundAmounts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [note.id]:
                                                                                        value,
                                                                                }),
                                                                            )
                                                                        }
                                                                        currency={
                                                                            note.currency
                                                                        }
                                                                        min="0.0001"
                                                                        max={
                                                                            note.availableCustomerCreditAmount
                                                                        }
                                                                        density="compact"
                                                                    />
                                                                </label>
                                                                <label className="space-y-1 text-xs">
                                                                    شرح
                                                                    بازپرداخت
                                                                    <input
                                                                        maxLength={
                                                                            500
                                                                        }
                                                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                                                        value={
                                                                            creditRefundReasons[
                                                                                note
                                                                                    .id
                                                                            ] ??
                                                                            ''
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setCreditRefundReasons(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [note.id]:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                }),
                                                                            )
                                                                        }
                                                                        placeholder="اختیاری"
                                                                    />
                                                                </label>
                                                            </div>
                                                            <div className="flex justify-end">
                                                                <button
                                                                    type="button"
                                                                    disabled={
                                                                        busy !==
                                                                            null ||
                                                                        !creditRefundAccounts[
                                                                            note
                                                                                .id
                                                                        ]
                                                                    }
                                                                    onClick={() =>
                                                                        refundCustomerCredit(
                                                                            item,
                                                                            note,
                                                                        )
                                                                    }
                                                                    className="h-10 rounded-md border px-4 text-sm font-medium disabled:opacity-50"
                                                                >
                                                                    {busy ===
                                                                    item.id
                                                                        ? 'در حال ثبت…'
                                                                        : 'ثبت بازپرداخت اعتبار'}
                                                                </button>
                                                            </div>
                                                        </div>
                                                    )}
                                                {note.applications.length >
                                                    0 && (
                                                    <details className="rounded-md bg-muted/40 p-2 text-xs">
                                                        <summary className="cursor-pointer font-medium">
                                                            سوابق تهاتر (
                                                            {
                                                                note
                                                                    .applications
                                                                    .length
                                                            }
                                                            )
                                                        </summary>
                                                        <ul className="mt-2 space-y-2">
                                                            {note.applications.map(
                                                                (
                                                                    application,
                                                                ) => (
                                                                    <li
                                                                        key={
                                                                            application.id
                                                                        }
                                                                        className="border-t pt-2"
                                                                    >
                                                                        <p>
                                                                            فاکتور{' '}
                                                                            {
                                                                                application.targetReceivableNumber
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            {
                                                                                application.amount
                                                                            }{' '}
                                                                            {
                                                                                application.currency
                                                                            }
                                                                        </p>
                                                                        <p className="text-muted-foreground">
                                                                            ارزش
                                                                            دفتری
                                                                            مبدأ:{' '}
                                                                            {
                                                                                application.sourceBaseAmount
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            ارزش
                                                                            دفتری
                                                                            مقصد:{' '}
                                                                            {
                                                                                application.receivableBaseAmount
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            اختلاف
                                                                            ارز:{' '}
                                                                            {
                                                                                application.fxDifference
                                                                            }
                                                                        </p>
                                                                        <p className="text-muted-foreground">
                                                                            {
                                                                                application.reason
                                                                            }{' '}
                                                                            ·
                                                                            سند
                                                                            دفترکل
                                                                            #
                                                                            {
                                                                                application.journalEntryId
                                                                            }
                                                                            {
                                                                                ' · '
                                                                            }
                                                                            {formatPersianDateTime(
                                                                                application.createdAt,
                                                                                props
                                                                                    .policy
                                                                                    .timezone,
                                                                            )}
                                                                        </p>
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </details>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                            {props.canManage &&
                                item.status !== 'paid' &&
                                item.availableCredits.length > 0 && (
                                    <div className="space-y-3 rounded-lg border p-3">
                                        <div>
                                            <h3 className="text-sm font-semibold">
                                                تهاتر اعتبار مشتری
                                            </h3>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                فقط اعتبار ثبت‌شده برای همین
                                                مشتری و همین ارز قابل استفاده
                                                است؛ تهاتر در دفترکل ثبت می‌شود.
                                            </p>
                                        </div>
                                        <div className="grid gap-3 md:grid-cols-3">
                                            <label className="space-y-1 text-sm">
                                                سند اعتبار مبدأ
                                                <select
                                                    className="h-10 w-full rounded-md border bg-background px-3"
                                                    value={
                                                        creditSelections[
                                                            item.id
                                                        ] ?? ''
                                                    }
                                                    onChange={(event) => {
                                                        const selected =
                                                            item.availableCredits.find(
                                                                (credit) =>
                                                                    credit.id ===
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ),
                                                            );
                                                        setCreditSelections(
                                                            (current) => ({
                                                                ...current,
                                                                [item.id]:
                                                                    event.target
                                                                        .value,
                                                            }),
                                                        );
                                                        setCreditAmounts(
                                                            (current) => ({
                                                                ...current,
                                                                [item.id]:
                                                                    selected?.maxApplyAmount ??
                                                                    '',
                                                            }),
                                                        );
                                                    }}
                                                >
                                                    <option value="">
                                                        انتخاب سند اعتبار
                                                    </option>
                                                    {item.availableCredits.map(
                                                        (credit) => (
                                                            <option
                                                                key={credit.id}
                                                                value={
                                                                    credit.id
                                                                }
                                                            >
                                                                {credit.number}{' '}
                                                                ·{' '}
                                                                {
                                                                    credit.availableAmount
                                                                }{' '}
                                                                {
                                                                    credit.currency
                                                                }{' '}
                                                                · فاکتور{' '}
                                                                {
                                                                    credit.sourceReceivableNumber
                                                                }
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                            <label className="space-y-1 text-sm">
                                                مبلغ تهاتر
                                                <MoneyInput
                                                    value={
                                                        creditAmounts[
                                                            item.id
                                                        ] ??
                                                        item.availableCredits.find(
                                                            (credit) =>
                                                                credit.id ===
                                                                Number(
                                                                    creditSelections[
                                                                        item.id
                                                                    ],
                                                                ),
                                                        )?.maxApplyAmount ??
                                                        ''
                                                    }
                                                    onValueChange={(value) =>
                                                        setCreditAmounts(
                                                            (current) => ({
                                                                ...current,
                                                                [item.id]:
                                                                    value,
                                                            }),
                                                        )
                                                    }
                                                    currency={item.currency}
                                                    min="0.0001"
                                                    max={
                                                        item.availableCredits.find(
                                                            (credit) =>
                                                                credit.id ===
                                                                Number(
                                                                    creditSelections[
                                                                        item.id
                                                                    ],
                                                                ),
                                                        )?.maxApplyAmount ?? '0'
                                                    }
                                                    density="compact"
                                                />
                                            </label>
                                            <label className="space-y-1 text-sm">
                                                شرح تهاتر
                                                <input
                                                    maxLength={500}
                                                    className="h-10 w-full rounded-md border bg-background px-3"
                                                    value={
                                                        creditReasons[
                                                            item.id
                                                        ] ?? ''
                                                    }
                                                    onChange={(event) =>
                                                        setCreditReasons(
                                                            (current) => ({
                                                                ...current,
                                                                [item.id]:
                                                                    event.target
                                                                        .value,
                                                            }),
                                                        )
                                                    }
                                                    placeholder="اختیاری"
                                                />
                                            </label>
                                        </div>
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="text-xs text-muted-foreground">
                                                مانده پس از تهاتر به‌صورت خودکار
                                                کاهش می‌یابد؛ سند اعتبار اصلی حذف
                                                یا ویرایش نمی‌شود.
                                            </p>
                                            <button
                                                type="button"
                                                disabled={
                                                    busy !== null ||
                                                    !creditSelections[item.id]
                                                }
                                                onClick={() =>
                                                    applyCustomerCredit(item)
                                                }
                                                className="h-10 rounded-md border px-4 text-sm font-medium disabled:opacity-50"
                                            >
                                                {busy === item.id
                                                    ? 'در حال ثبت…'
                                                    : 'ثبت تهاتر اعتبار'}
                                            </button>
                                        </div>
                                    </div>
                                )}
                            {props.canManage && item.status !== 'paid' && (
                                <div className="grid gap-3 rounded-lg bg-muted/40 p-3 md:grid-cols-2">
                                    <label className="space-y-1 text-sm">
                                        {translate(
                                            locale,
                                            'financialPayment.field.amount',
                                        )}
                                        <MoneyInput
                                            id={`receivable-${item.id}-amount`}
                                            required
                                            aria-invalid={Boolean(
                                                fieldError(item, 'amount'),
                                            )}
                                            aria-describedby={
                                                fieldError(item, 'amount')
                                                    ? `receivable-${item.id}-amount-error`
                                                    : undefined
                                            }
                                            onBlur={() =>
                                                validation.validateField(
                                                    validationKey(
                                                        item,
                                                        'amount',
                                                    ),
                                                )
                                            }
                                            value={
                                                amounts[item.id] ??
                                                item.remaining
                                            }
                                            onValueChange={(value) => {
                                                setAmounts((current) => ({
                                                    ...current,
                                                    [item.id]: value,
                                                }));
                                                clearFieldError(item, 'amount');
                                            }}
                                            currency={item.currency}
                                            min="0.0001"
                                            max={item.remaining}
                                            density="compact"
                                        />
                                        <InputError
                                            id={`receivable-${item.id}-amount-error`}
                                            role="alert"
                                            message={fieldError(item, 'amount')}
                                        />
                                    </label>
                                    <label className="space-y-1 text-sm">
                                        {translate(
                                            locale,
                                            'financialPayment.field.account',
                                        )}
                                        <select
                                            id={`receivable-${item.id}-financial_account_id`}
                                            required
                                            className="h-11 w-full rounded-md border bg-background px-3"
                                            value={accounts[item.id] ?? ''}
                                            onChange={(event) => {
                                                setAccounts((current) => ({
                                                    ...current,
                                                    [item.id]:
                                                        event.target.value,
                                                }));
                                                clearFieldError(
                                                    item,
                                                    'financial_account_id',
                                                );
                                                setAccountAmounts((current) => {
                                                    const next = { ...current };
                                                    delete next[item.id];
                                                    return next;
                                                });
                                                setAccountExchangeRates(
                                                    (current) => {
                                                        const next = {
                                                            ...current,
                                                        };
                                                        delete next[item.id];
                                                        return next;
                                                    },
                                                );
                                                clearFieldError(
                                                    item,
                                                    'account_amount',
                                                );
                                                clearFieldError(
                                                    item,
                                                    'account_exchange_rate',
                                                );
                                            }}
                                            onBlur={() =>
                                                validation.validateField(
                                                    validationKey(
                                                        item,
                                                        'financial_account_id',
                                                    ),
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                fieldError(
                                                    item,
                                                    'financial_account_id',
                                                ),
                                            )}
                                            aria-describedby={
                                                fieldError(
                                                    item,
                                                    'financial_account_id',
                                                )
                                                    ? `receivable-${item.id}-financial_account_id-error`
                                                    : undefined
                                            }
                                        >
                                            <option value="">
                                                انتخاب حساب
                                            </option>
                                            {props.accounts.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.name} · {a.currency}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            id={`receivable-${item.id}-financial_account_id-error`}
                                            role="alert"
                                            message={fieldError(
                                                item,
                                                'financial_account_id',
                                            )}
                                        />
                                    </label>
                                    {needsAccountConversion(item) &&
                                        selectedAccountFor(item) && (
                                            <>
                                                <label className="space-y-1 text-sm">
                                                    {translate(
                                                        locale,
                                                        'financialPayment.field.accountAmount',
                                                    )}
                                                    <MoneyInput
                                                        id={`receivable-${item.id}-account_amount`}
                                                        required
                                                        value={
                                                            accountAmounts[
                                                                item.id
                                                            ] ?? ''
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) => {
                                                            setAccountAmounts(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        value,
                                                                }),
                                                            );
                                                            clearFieldError(
                                                                item,
                                                                'account_amount',
                                                            );
                                                        }}
                                                        currency={
                                                            selectedAccountFor(
                                                                item,
                                                            )?.currency ??
                                                            item.currency
                                                        }

                                                        maximumFractionDigits={accountCurrencyFractionDigits(
                                                            item,
                                                        )}
                                                        showTomanEquivalent={
                                                            false
                                                        }
                                                        aria-invalid={Boolean(
                                                            fieldError(
                                                                item,
                                                                'account_amount',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            fieldError(
                                                                item,
                                                                'account_amount',
                                                            )
                                                                ? `receivable-${item.id}-account_amount-error`
                                                                : undefined
                                                        }
                                                        min="0.0001"
                                                        density="compact"
                                                    />
                                                    <InputError
                                                        id={`receivable-${item.id}-account_amount-error`}
                                                        role="alert"
                                                        message={fieldError(
                                                            item,
                                                            'account_amount',
                                                        )}
                                                    />
                                                </label>
                                                <label className="space-y-1 text-sm">
                                                    {translate(
                                                        locale,
                                                        'financialPayment.field.accountExchangeRate',
                                                    )}{' '}
                                                    · {props.policy.currency}
                                                    <input
                                                        id={`receivable-${item.id}-account_exchange_rate`}
                                                        required
                                                        className="h-11 w-full rounded-md border bg-background px-3"
                                                        inputMode="decimal"
                                                        value={
                                                            accountExchangeRates[
                                                                item.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) => {
                                                            setAccountExchangeRates(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            );
                                                            clearFieldError(
                                                                item,
                                                                'account_exchange_rate',
                                                            );
                                                        }}
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                validationKey(
                                                                    item,
                                                                    'account_exchange_rate',
                                                                ),
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            fieldError(
                                                                item,
                                                                'account_exchange_rate',
                                                            ),
                                                        )}
                                                        aria-describedby={
                                                            fieldError(
                                                                item,
                                                                'account_exchange_rate',
                                                            )
                                                                ? `receivable-${item.id}-account_exchange_rate-error`
                                                                : undefined
                                                        }
                                                    />
                                                    <InputError
                                                        id={`receivable-${item.id}-account_exchange_rate-error`}
                                                        role="alert"
                                                        message={fieldError(
                                                            item,
                                                            'account_exchange_rate',
                                                        )}
                                                    />
                                                </label>
                                            </>
                                        )}
                                    {item.currency !==
                                        props.policy.currency && (
                                        <label className="space-y-1 text-sm">
                                            {translate(
                                                locale,
                                                'financialPayment.field.exchangeRate',
                                            )}{' '}
                                            · {props.policy.currency}
                                            <input
                                                id={`receivable-${item.id}-exchange_rate`}
                                                required
                                                className="h-11 w-full rounded-md border bg-background px-3"
                                                inputMode="decimal"
                                                value={rates[item.id] ?? ''}
                                                onChange={(event) => {
                                                    setRates((current) => ({
                                                        ...current,
                                                        [item.id]:
                                                            event.target.value,
                                                    }));
                                                    clearFieldError(
                                                        item,
                                                        'exchange_rate',
                                                    );
                                                }}
                                                onBlur={() =>
                                                    validation.validateField(
                                                        validationKey(
                                                            item,
                                                            'exchange_rate',
                                                        ),
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    fieldError(
                                                        item,
                                                        'exchange_rate',
                                                    ),
                                                )}
                                                aria-describedby={
                                                    fieldError(
                                                        item,
                                                        'exchange_rate',
                                                    )
                                                        ? `receivable-${item.id}-exchange_rate-error`
                                                        : undefined
                                                }
                                            />
                                            <InputError
                                                id={`receivable-${item.id}-exchange_rate-error`}
                                                role="alert"
                                                message={fieldError(
                                                    item,
                                                    'exchange_rate',
                                                )}
                                            />
                                        </label>
                                    )}
                                    <label className="space-y-1 text-sm">
                                        {translate(
                                            locale,
                                            'financialPayment.field.note',
                                        )}
                                        <input
                                            id={`receivable-${item.id}-note`}
                                            maxLength={255}
                                            className="h-11 w-full rounded-md border bg-background px-3"
                                            value={notes[item.id] ?? ''}
                                            onChange={(event) => {
                                                setNotes((current) => ({
                                                    ...current,
                                                    [item.id]:
                                                        event.target.value,
                                                }));
                                                clearFieldError(item, 'note');
                                            }}
                                            onBlur={() =>
                                                validation.validateField(
                                                    validationKey(item, 'note'),
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                fieldError(item, 'note'),
                                            )}
                                            aria-describedby={
                                                fieldError(item, 'note')
                                                    ? `receivable-${item.id}-note-error`
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id={`receivable-${item.id}-note-error`}
                                            role="alert"
                                            message={fieldError(item, 'note')}
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        disabled={busy !== null}
                                        onClick={() => receive(item)}
                                        className="h-11 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                    >
                                        {busy === item.id
                                            ? translate(
                                                  locale,
                                                  'financialPayment.action.receiving',
                                              )
                                            : translate(
                                                  locale,
                                                  'financialPayment.action.receive',
                                              )}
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
                                                className="grid gap-2 border-t pt-2"
                                            >
                                                <div className="flex flex-wrap justify-between gap-2">
                                                    <span>
                                                        {formatPersianDateTime(
                                                            payment.receivedAt,
                                                            props.policy
                                                                .timezone,
                                                        )}{' '}
                                                        ·{' '}
                                                        {payment.note ??
                                                            'بدون یادداشت'}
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
                                                    <span className="tabular-nums">
                                                        {payment.amount}{' '}
                                                        {payment.currency}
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
                                                            : ''}
                                                        {payment.reversalJournalEntryId
                                                            ? ' · سند برگشت #' +
                                                              payment.reversalJournalEntryId
                                                            : ''}
                                                    </span>
                                                </div>
                                                {payment.reversedAt && (
                                                    <Badge variant="destructive">
                                                        {translate(
                                                            locale,
                                                            'financialPayment.paymentStatus.reversed',
                                                        )}
                                                    </Badge>
                                                )}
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
                                                                        'receivable-' +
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
                                                                        'receivable-' +
                                                                        payment.id +
                                                                        '-reverse-reason'
                                                                    }
                                                                    value={
                                                                        reversalReasons[
                                                                            payment
                                                                                .id
                                                                        ] ?? ''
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
                                                                            ? 'receivable-' +
                                                                              payment.id +
                                                                              '-reverse-error'
                                                                            : undefined
                                                                    }
                                                                    className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                                />
                                                                <InputError
                                                                    id={
                                                                        'receivable-' +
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
                                                                <button
                                                                    type="submit"
                                                                    disabled={
                                                                        busy !==
                                                                            null ||
                                                                        reversingPaymentId !==
                                                                            null
                                                                    }
                                                                    className="h-11 rounded-md bg-destructive px-4 text-sm font-medium text-destructive-foreground disabled:opacity-50"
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
                                                                </button>
                                                            </div>
                                                        </form>
                                                    )}
                                                {props.canManage &&
                                                    payment.reversedAt ===
                                                        null &&
                                                    !payment.chequeLinked && (
                                                        <div className="flex w-full flex-wrap items-center gap-2">
                                                            <input
                                                                type="text"
                                                                maxLength={500}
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
                                                                placeholder="دلیل برگشت دریافت"
                                                                aria-label={
                                                                    'دلیل برگشت دریافت ' +
                                                                    payment.id
                                                                }
                                                                className="min-w-0 flex-1 rounded-md border bg-background px-3 py-2 text-sm"
                                                            />
                                                            <button
                                                                type="button"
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
                                                                className="rounded-md border px-3 py-2 text-sm font-medium disabled:opacity-50"
                                                            >
                                                                برگشت دریافت
                                                            </button>
                                                        </div>
                                                    )}
                                                {props.canManage &&
                                                    payment.reversedAt ===
                                                        null &&
                                                    payment.chequeLinked && (
                                                        <p className="text-xs text-muted-foreground">
                                                            این دریافت به چک
                                                            متصل است؛ برگشت آن
                                                            فقط از بخش مدیریت و
                                                            برگشت تسویه چک انجام
                                                            می‌شود.
                                                        </p>
                                                    )}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </article>
                    ))}
                </section>
            </div>
        </>
    );
}
