import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useMemo, useState } from 'react';

import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import type { FormEvent } from 'react';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { MoneyInput } from '@/components/ui/money-input';
import { formatPersianDate } from '@/lib/persian-calendar';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';

type Account = {
    id: number;
    name: string;
    type: string;
    currency: string;
    branch_id: number | null;
};
type Branch = { id: number; name: string };
type Book = {
    id: number;
    financial_account_id: number;
    bank_name: string;
    account_reference: string;
    series: string | null;
    first_number: number;
    last_number: number;
    next_number: number;
    branch_id: number | null;
};
type Cheque = {
    id: number;
    current_holder_name: string | null;
    financial_account_id: number;
    direction: 'incoming' | 'outgoing';
    cheque_number: string;
    bank_name: string;
    party_name: string;
    amount: string;
    currency: string;
    currency_precision: number;
    due_date: string;
    status: string;
    branch_id: number | null;
    payable_id: number | null;
    receivable_id: number | null;
    note: string | null;
};

type AllocationDocument = {
    id: number;
    branch_id: number | null;
    document_number: string;
    currency: string;
    remaining_amount: string;
};
type PrintLayout = {
    templateName: string;
    paperSize: 'A4' | 'A5' | 'LETTER';
    headerText: string | null;
    footerText: string | null;
    showBranch: boolean;
    showBankAccount: boolean;
    showReference: boolean;
    showNotes: boolean;
    showStatusHistory: boolean;
    showHolderHistory: boolean;
    showSettlementAllocations: boolean;
    showReversals: boolean;
    showBankReconciliation: boolean;
};
type WorkingCalendar = {
    configured: boolean;
    workingDays: number[];
    overrides: {
        id: number;
        calendarDate: string;
        isWorkingDay: boolean;
        label: string;
    }[];
    events: {
        id: number;
        overrideId: number | null;
        eventKey: string;
        occurredAt: string;
        actorName: string | null;
    }[];
    updatedAt: string | null;
    canManage: boolean;
    scope: string;
    defaultPolicy: string;
    adjustmentPolicy: string;
};

type Props = {
    canManage: boolean;
    workspace: { id: number; name: string };
    baseCurrency: string;
    cheques: Cheque[];
    pagination: {
        currentPage: number;
        perPage: number;
        total: number;
        lastPage: number;
    };
    filters: {
        search: string;
        direction: string | null;
        status: string | null;
        branch_id: number | null;
    };
    books: Book[];
    accounts: Account[];
    branches: Branch[];
    allocatablePayables: AllocationDocument[];
    allocatableReceivables: AllocationDocument[];
    printLayout: PrintLayout;
    canManagePrintLayout: boolean;
    workingCalendar: WorkingCalendar;
    errors?: Record<string, string>;
    flash?: { success?: string };
};
function currencyFractionDigits(currency: string): number {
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
const idempotencyKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'cheque-' + Date.now() + '-' + Math.random().toString(36).slice(2);

export default function WorkspaceChequesPage() {
    const page = usePage();
    const props = page.props as unknown as Props;
    const locale = normalizeLocale((page.props as { locale?: string }).locale);
    const printLayoutForm = useForm({
        template_name: props.printLayout.templateName,
        paper_size: props.printLayout.paperSize,
        header_text: props.printLayout.headerText ?? '',
        footer_text: props.printLayout.footerText ?? '',
        show_branch: props.printLayout.showBranch,
        show_bank_account: props.printLayout.showBankAccount,
        show_reference: props.printLayout.showReference,
        show_notes: props.printLayout.showNotes,
        show_status_history: props.printLayout.showStatusHistory,
        show_holder_history: props.printLayout.showHolderHistory,
        show_settlement_allocations:
            props.printLayout.showSettlementAllocations,
        show_reversals: props.printLayout.showReversals,
        show_bank_reconciliation: props.printLayout.showBankReconciliation,
    });
    const filterForm = useForm({
        search: props.filters.search,
        direction: props.filters.direction ?? '',
        status: props.filters.status ?? '',
        branch_id: props.filters.branch_id?.toString() ?? '',
        per_page: props.pagination.perPage.toString(),
    });
    const workingDaysForm = useForm({
        working_days: props.workingCalendar.workingDays,
    });
    const calendarOverrideForm = useForm({
        calendar_date: '',
        is_working_day: false,
        label: '',
    });
    const [transitioningChequeId, setTransitioningChequeId] = useState<
        number | null
    >(null);
    const [settlementNotice, setSettlementNotice] = useState('');
    const [disablingCalendarOverrideId, setDisablingCalendarOverrideId] =
        useState<number | null>(null);
    const [calendarNotice, setCalendarNotice] = useState('');
    const chequeFilterValidation = useSmartFormValidation(
        filterForm.data,
        {
            search: {
                label: translate(locale, 'cheques.field.search'),
                maxLength: 100,
            },
            direction: {
                label: translate(locale, 'cheques.field.direction'),
                maxLength: 8,
            },
            status: {
                label: translate(locale, 'cheques.field.status'),
                maxLength: 16,
            },
            branch_id: {
                label: translate(locale, 'cheques.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            per_page: {
                label: translate(locale, 'cheques.field.perPage'),
                type: 'number',
                integer: true,
                min: 25,
                max: 50,
            },
        },
        locale,
    );
    const printLayoutValidation = useSmartFormValidation(
        printLayoutForm.data,
        {
            template_name: {
                label: translate(locale, 'cheques.field.printTemplate'),
                required: true,
                minLength: 1,
                maxLength: 80,
            },
            paper_size: {
                label: translate(locale, 'cheques.field.paperSize'),
                required: true,
                maxLength: 6,
            },
            header_text: {
                label: translate(locale, 'cheques.field.headerText'),
                maxLength: 180,
            },
            footer_text: {
                label: translate(locale, 'cheques.field.footerText'),
                maxLength: 500,
            },
        },
        locale,
    );
    const book = useForm({
        financial_account_id: '',
        branch_id: '',
        bank_name: '',
        account_reference: '',
        series: '',
        first_number: '',
        last_number: '',
    });
    const holder = useForm({
        to_holder_name: '',
        to_holder_reference: '',
        transfer_type: 'endorsement' as 'endorsement' | 'custody',
        note: '',
    });
    const cheque = useForm({
        direction: 'incoming' as 'incoming' | 'outgoing',
        cheque_book_id: '',
        financial_account_id: '',
        branch_id: '',
        cheque_number: '',
        bank_name: '',
        party_name: '',
        amount: '',
        currency: 'IRR',
        exchange_rate: '',
        issue_date: '',
        due_date: '',
        payable_id: '',
        receivable_id: '',
        reference: '',
        note: '',
        idempotency_key: idempotencyKey(),
    });
    const bookValidation = useSmartFormValidation(
        book.data,
        {
            financial_account_id: {
                label: translate(locale, 'cheques.field.account'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            branch_id: {
                label: translate(locale, 'cheques.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            bank_name: {
                label: translate(locale, 'cheques.field.bank'),
                required: true,
                maxLength: 120,
            },
            account_reference: {
                label: translate(locale, 'cheques.field.accountReference'),
                required: true,
                maxLength: 80,
            },
            series: {
                label: translate(locale, 'cheques.field.series'),
                maxLength: 40,
            },
            first_number: {
                label: translate(locale, 'cheques.field.firstNumber'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            last_number: {
                label: translate(locale, 'cheques.field.lastNumber'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
                max: 999999999999,
            },
        },
        locale,
    );
    const chequeValidation = useSmartFormValidation(
        cheque.data,
        {
            direction: {
                label: translate(locale, 'cheques.field.direction'),
                required: true,
            },
            cheque_book_id: {
                label: translate(locale, 'cheques.field.chequeBook'),
                type: 'number',
                integer: true,
                required: cheque.data.direction === 'outgoing',
                min: 1,
            },
            financial_account_id: {
                label: translate(locale, 'cheques.field.account'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            branch_id: {
                label: translate(locale, 'cheques.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            cheque_number: {
                label: translate(locale, 'cheques.field.number'),
                required: true,
                maxLength: 80,
            },
            bank_name: {
                label: translate(locale, 'cheques.field.bank'),
                required: true,
                maxLength: 120,
            },
            party_name: {
                label: translate(locale, 'cheques.field.party'),
                required: true,
                maxLength: 180,
            },
            amount: {
                label: translate(locale, 'cheques.field.amount'),
                type: 'number',
                required: true,
                min: 0.0001,
                decimalPlaces: 4,
            },
            currency: {
                label: translate(locale, 'cheques.field.currency'),
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            exchange_rate: {
                label: translate(locale, 'cheques.field.exchangeRate'),
                type: 'number',
                min: 0.0001,
                decimalPlaces: 4,
            },
            issue_date: {
                label: translate(locale, 'cheques.field.issueDate'),
                type: 'date',
            },
            due_date: {
                label: translate(locale, 'cheques.field.dueDate'),
                type: 'date',
                required: true,
                afterOrEqual: 'issue_date',
            },
            payable_id: {
                label: translate(locale, 'cheques.field.payable'),
                type: 'number',
                integer: true,
                min: 1,
            },
            receivable_id: {
                label: translate(locale, 'cheques.field.receivable'),
                type: 'number',
                integer: true,
                min: 1,
            },
            reference: {
                label: translate(locale, 'cheques.field.reference'),
                maxLength: 120,
            },
            note: {
                label: translate(locale, 'cheques.field.note'),
                maxLength: 255,
            },
        },
        locale,
    );
    const holderValidation = useSmartFormValidation(
        holder.data,
        {
            to_holder_name: {
                label: translate(locale, 'cheques.field.holderName'),
                required: true,
                maxLength: 180,
            },
            to_holder_reference: {
                label: translate(locale, 'cheques.field.holderReference'),
                maxLength: 120,
            },
            transfer_type: {
                label: translate(locale, 'cheques.field.transferType'),
                required: true,
                maxLength: 16,
            },
            note: {
                label: translate(locale, 'cheques.field.note'),
                maxLength: 255,
            },
        },
        locale,
    );
    const workingDaysValidation = useSmartFormValidation(
        workingDaysForm.data,
        {
            working_days: {
                label: translate(locale, 'cheques.field.workingDays'),
                required: true,
                minItems: 1,
                maxItems: 7,
            },
        },
        locale,
    );
    const calendarOverrideValidation = useSmartFormValidation(
        calendarOverrideForm.data,
        {
            calendar_date: {
                label: translate(locale, 'cheques.field.calendarDate'),
                type: 'date',
                required: true,
            },
            label: {
                label: translate(locale, 'cheques.field.calendarLabel'),
                required: true,
                minLength: 1,
                maxLength: 120,
            },
        },
        locale,
    );

    function focusInvalid(formId: string): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(`#${formId} [aria-invalid="true"]`)
                ?.focus();
        });
    }

    function submitWorkingDays(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.workingCalendar.canManage || workingDaysForm.processing)
            return;

        if (!workingDaysValidation.validate()) {
            focusInvalid('cheque-working-calendar-form');
            return;
        }

        workingDaysForm.post(
            '/workspaces/' + props.workspace.id + '/cheques/working-calendar',
            {
                preserveScroll: true,
                onSuccess: () => {
                    workingDaysValidation.clearErrors();
                    setCalendarNotice(
                        translate(locale, 'cheques.calendar.savedDays'),
                    );
                },
                onError: () => focusInvalid('cheque-working-calendar-form'),
            },
        );
    }

    function submitCalendarOverride(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !props.workingCalendar.canManage ||
            !props.workingCalendar.configured ||
            calendarOverrideForm.processing
        )
            return;

        if (!calendarOverrideValidation.validate()) {
            focusInvalid('cheque-calendar-override-form');
            return;
        }

        calendarOverrideForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheques/working-calendar/overrides',
            {
                preserveScroll: true,
                onSuccess: () => {
                    calendarOverrideForm.reset();
                    calendarOverrideValidation.clearErrors();
                    setCalendarNotice(
                        translate(locale, 'cheques.calendar.savedOverride'),
                    );
                },
                onError: () => focusInvalid('cheque-calendar-override-form'),
            },
        );
    }

    function disableCalendarException(overrideId: number) {
        if (
            !props.workingCalendar.canManage ||
            disablingCalendarOverrideId !== null
        )
            return;

        const override = props.workingCalendar.overrides.find(
            (item) => item.id === overrideId,
        );
        if (!override) return;

        if (
            !window.confirm(
                translate(locale, 'cheques.calendar.confirm.disableOverride', {
                    label: override.label,
                    date: formatPersianDate(override.calendarDate),
                }),
            )
        ) {
            return;
        }

        setDisablingCalendarOverrideId(overrideId);
        setCalendarNotice('');
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheques/working-calendar/overrides/' +
                overrideId +
                '/disable',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.calendar.override.disable',
                    );
                    setCalendarNotice(
                        translate(locale, 'cheques.calendar.disabledOverride'),
                    );
                },
                onError: () =>
                    setCalendarNotice(
                        translate(locale, 'cheques.calendar.disableFailed'),
                    ),
                onFinish: () => setDisablingCalendarOverrideId(null),
            },
        );
    }

    const calendarEventTranslationKeys: Record<string, string> = {
        created: 'cheques.calendar.event.created',
        working_days_updated: 'cheques.calendar.event.workingDaysUpdated',
        override_created: 'cheques.calendar.event.overrideCreated',
        override_updated: 'cheques.calendar.event.overrideUpdated',
        override_reactivated: 'cheques.calendar.event.overrideReactivated',
        override_disabled: 'cheques.calendar.event.overrideDisabled',
    };

    function submitPrintLayout(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManagePrintLayout || printLayoutForm.processing) return;

        if (!printLayoutValidation.validate()) {
            focusInvalid('cheque-print-layout-form');
            return;
        }

        if (!['A4', 'A5', 'LETTER'].includes(printLayoutForm.data.paper_size)) {
            printLayoutForm.setError(
                'paper_size',
                translate(locale, 'cheques.field.paperSize'),
            );
            focusInvalid('cheque-print-layout-form');
            return;
        }

        printLayoutForm.post(
            '/workspaces/' + props.workspace.id + '/cheques/print-layout',
            {
                preserveScroll: true,
                onSuccess: () => printLayoutValidation.clearErrors(),
                onError: () => focusInvalid('cheque-print-layout-form'),
            },
        );
    }

    function submitBook(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManage || book.processing) return;

        if (!bookValidation.validate()) {
            focusInvalid('cheque-book-create-form');
            return;
        }
        const firstNumber = Number(book.data.first_number);
        const lastNumber = Number(book.data.last_number);
        if (lastNumber < firstNumber) {
            book.setError(
                'last_number',
                translate(locale, 'cheques.validation.numberOrder'),
            );
            focusInvalid('cheque-book-create-form');
            return;
        }
        if (lastNumber - firstNumber > 9999) {
            book.setError(
                'last_number',
                translate(locale, 'cheques.validation.bookRange'),
            );
            focusInvalid('cheque-book-create-form');
            return;
        }
        const accountDigits = (
            book.data.account_reference.match(/[0-9]/g) ?? []
        ).length;
        if (accountDigits > 4) {
            book.setError(
                'account_reference',
                translate(locale, 'cheques.validation.accountReferenceDigits'),
            );
            focusInvalid('cheque-book-create-form');
            return;
        }

        book.post('/workspaces/' + props.workspace.id + '/cheque-books', {
            preserveScroll: true,
            onSuccess: () => {
                book.reset(
                    'bank_name',
                    'account_reference',
                    'series',
                    'first_number',
                    'last_number',
                );
                bookValidation.clearErrors();
            },
            onError: () => focusInvalid('cheque-book-create-form'),
        });
    }
    function submitCheque(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManage || cheque.processing) return;

        if (!chequeValidation.validate()) {
            focusInvalid('cheque-create-form');
            return;
        }
        if (!/^[0-9A-Za-z-]+$/.test(cheque.data.cheque_number)) {
            cheque.setError(
                'cheque_number',
                translate(locale, 'cheques.validation.numberFormat'),
            );
            focusInvalid('cheque-create-form');
            return;
        }
        if (!/^[A-Z]{3}$/.test(cheque.data.currency)) {
            cheque.setError(
                'currency',
                translate(locale, 'cheques.validation.currency'),
            );
            focusInvalid('cheque-create-form');
            return;
        }

        cheque.post('/workspaces/' + props.workspace.id + '/cheques', {
            preserveScroll: true,
            onSuccess: () => {
                cheque.reset(
                    'cheque_number',
                    'party_name',
                    'amount',
                    'issue_date',
                    'due_date',
                    'payable_id',
                    'receivable_id',
                    'reference',
                    'note',
                );
                cheque.setData('idempotency_key', idempotencyKey());
                chequeValidation.clearErrors();
            },
            onError: () => focusInvalid('cheque-create-form'),
        });
    }
    function submitHolder(event: FormEvent<HTMLFormElement>, item: Cheque) {
        event.preventDefault();
        if (!props.canManage || holder.processing) return;

        if (!holderValidation.validate()) {
            focusInvalid(`cheque-holder-form-${item.id}`);
            return;
        }

        const currentHolder = (
            item.current_holder_name ?? props.workspace.name
        ).trim();
        if (
            holder.data.to_holder_name.trim().toLocaleLowerCase() ===
            currentHolder.toLocaleLowerCase()
        ) {
            holder.setError(
                'to_holder_name',
                translate(locale, 'cheques.validation.holderDifferent'),
            );
            focusInvalid(`cheque-holder-form-${item.id}`);
            return;
        }

        const holderReferenceDigits = (
            holder.data.to_holder_reference.match(/[0-9]/g) ?? []
        ).length;
        if (holderReferenceDigits > 4) {
            holder.setError(
                'to_holder_reference',
                translate(locale, 'cheques.validation.holderReferenceDigits'),
            );
            focusInvalid(`cheque-holder-form-${item.id}`);
            return;
        }

        const transferType =
            item.direction === 'outgoing'
                ? 'endorsement'
                : holder.data.transfer_type;
        const transferTypeLabel = translate(
            locale,
            'cheques.holder.transferType.' + transferType,
        );
        if (
            !window.confirm(
                translate(locale, 'cheques.confirm.holderTransfer', {
                    cheque: item.cheque_number,
                    from: currentHolder,
                    to: holder.data.to_holder_name.trim(),
                    type: transferTypeLabel,
                }),
            )
        ) {
            return;
        }

        setSettlementNotice('');
        holder.transform((data) => ({
            ...data,
            transfer_type:
                item.direction === 'outgoing'
                    ? 'endorsement'
                    : data.transfer_type,
        }));
        holder.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheques/' +
                item.id +
                '/holder',
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.holder.transfer',
                    );
                    setSettlementNotice(
                        translate(locale, 'cheques.holder.transferred', {
                            cheque: item.cheque_number,
                        }),
                    );
                    holder.reset();
                    holderValidation.clearErrors();
                },
                onError: () => {
                    setSettlementNotice(
                        translate(locale, 'cheques.holder.transferFailed'),
                    );
                    focusInvalid(`cheque-holder-form-${item.id}`);
                },
            },
        );
    }

    function transition(item: Cheque, status: string) {
        if (!props.canManage || transitioningChequeId !== null) return;

        const currentStatus = translate(
            locale,
            'cheques.status.' + item.status,
        );
        const nextStatus = translate(locale, 'cheques.status.' + status);
        if (
            !window.confirm(
                translate(locale, 'cheques.confirm.transition', {
                    cheque: item.cheque_number,
                    from: currentStatus,
                    to: nextStatus,
                }),
            )
        ) {
            return;
        }

        setTransitioningChequeId(item.id);
        setSettlementNotice('');
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/cheques/' +
                item.id +
                '/transition',
            { status },
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.status.transition',
                    );
                    setSettlementNotice(
                        translate(locale, 'cheques.status.updated', {
                            cheque: item.cheque_number,
                            status: nextStatus,
                        }),
                    );
                },
                onError: () =>
                    setSettlementNotice(
                        translate(locale, 'cheques.status.updateFailed'),
                    ),
                onFinish: () => setTransitioningChequeId(null),
            },
        );
    }

    const errorList = [
        ...Object.values(book.errors),
        ...Object.values(cheque.errors),
        ...Object.values(props.errors ?? {}),
    ].filter(Boolean);
    return (
        <>
            <Head title={'چک و دسته‌چک ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--cheques mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>چک‌ها و دسته‌چک‌ها</>}
                                    description={<>ثبت چک‌های دریافتی و صادره، کنترل شماره دسته‌چک و نگهداری
                                        تاریخچه وضعیت.</>}
                                    backAction={<>
                <Link
                                        href={
                                            '/workspaces/' +
                                            props.workspace.id +
                                            '/financial-payables'
                                        }
                                        className="text-sm text-muted-foreground hover:underline"
                                    >
                                        بازگشت به امور مالی
                                    </Link>
                </>}
                                    dataTourTarget="financial-cheques-overview"
                                >
                                    <div className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50/90 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                <Link
                                        href={
                                            '/workspaces/' +
                                            props.workspace.id +
                                            '/cheques/aging'
                                        }
                                        className="inline-flex rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        گزارش سررسید و چک‌های معوق
                                    </Link>
                                    <Link
                                        href={
                                            '/workspaces/' +
                                            props.workspace.id +
                                            '/cheque-reminders'
                                        }
                                        className="inline-flex rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        یادآوری سررسیدها
                                    </Link>
                                    </div>
                                </PageContextHeader>

                {settlementNotice ? (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {settlementNotice}
                    </p>
                ) : null}

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>
                            {translate(locale, 'cheques.calendar.title')}
                        </CardTitle>
                        <CardDescription>
                            {translate(locale, 'cheques.calendar.description')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        <div className="space-y-2 rounded-lg bg-muted/40 p-3 text-sm">
                            {!props.workingCalendar.configured ? (
                                <p>
                                    {translate(
                                        locale,
                                        'cheques.calendar.defaultPolicy',
                                    )}
                                </p>
                            ) : null}
                            <p>
                                {translate(
                                    locale,
                                    'cheques.calendar.adjustmentPolicy',
                                )}
                            </p>
                            {props.workingCalendar.updatedAt ? (
                                <p className="text-xs text-muted-foreground">
                                    {translate(
                                        locale,
                                        'cheques.calendar.updatedAt',
                                    )}
                                    :{' '}
                                    {formatPersianDate(
                                        props.workingCalendar.updatedAt,
                                    )}
                                </p>
                            ) : null}
                        </div>

                        {calendarNotice ? (
                            <p
                                role="status"
                                className="text-sm text-muted-foreground"
                            >
                                {calendarNotice}
                            </p>
                        ) : null}

                        {props.workingCalendar.canManage ? (
                            <form
                                id="cheque-working-calendar-form"
                                noValidate
                                onSubmit={submitWorkingDays}
                                className="space-y-3"
                            >
                                <fieldset
                                    id="cheque-working-days"
                                    tabIndex={
                                        workingDaysForm.errors.working_days ||
                                        workingDaysValidation.errors
                                            .working_days
                                            ? -1
                                            : undefined
                                    }
                                    aria-invalid={Boolean(
                                        workingDaysForm.errors.working_days ??
                                        workingDaysValidation.errors
                                            .working_days,
                                    )}
                                    aria-describedby={
                                        workingDaysForm.errors.working_days ||
                                        workingDaysValidation.errors
                                            .working_days
                                            ? 'cheque-working-days-error'
                                            : undefined
                                    }
                                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                                >
                                    <legend className="mb-1 text-sm font-medium">
                                        {translate(
                                            locale,
                                            'cheques.field.workingDays',
                                        )}
                                    </legend>
                                    {[
                                        [1, 'monday'],
                                        [2, 'tuesday'],
                                        [3, 'wednesday'],
                                        [4, 'thursday'],
                                        [5, 'friday'],
                                        [6, 'saturday'],
                                        [7, 'sunday'],
                                    ].map(([day, key]) => {
                                        const weekday = Number(day);
                                        const translationKey =
                                            'cheques.calendar.weekday.' + key;
                                        return (
                                            <label
                                                key={weekday}
                                                className="flex min-h-11 items-center gap-2 rounded-lg border p-3 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={workingDaysForm.data.working_days.includes(
                                                        weekday,
                                                    )}
                                                    onChange={(event) => {
                                                        workingDaysForm.setData(
                                                            'working_days',
                                                            event.target.checked
                                                                ? [
                                                                      ...workingDaysForm
                                                                          .data
                                                                          .working_days,
                                                                      weekday,
                                                                  ]
                                                                : workingDaysForm.data.working_days.filter(
                                                                      (value) =>
                                                                          value !==
                                                                          weekday,
                                                                  ),
                                                        );
                                                        workingDaysForm.clearErrors(
                                                            'working_days',
                                                        );
                                                        workingDaysValidation.clearFieldError(
                                                            'working_days',
                                                        );
                                                    }}
                                                    onBlur={() =>
                                                        workingDaysValidation.validateField(
                                                            'working_days',
                                                        )
                                                    }
                                                />
                                                {translate(
                                                    locale,
                                                    translationKey,
                                                )}
                                            </label>
                                        );
                                    })}
                                </fieldset>
                                <InputError
                                    id="cheque-working-days-error"
                                    role="alert"
                                    message={
                                        workingDaysForm.errors.working_days ??
                                        workingDaysValidation.errors
                                            .working_days
                                    }
                                />
                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={workingDaysForm.processing}
                                    >
                                        {translate(
                                            locale,
                                            'cheques.calendar.saveWorkingDays',
                                        )}
                                    </Button>
                                </div>
                            </form>
                        ) : (
                            <p
                                role="status"
                                className="text-xs text-muted-foreground"
                            >
                                {translate(locale, 'cheques.calendar.readOnly')}
                            </p>
                        )}

                        <div className="space-y-3 border-t pt-4">
                            <h3 className="font-semibold">
                                {translate(
                                    locale,
                                    'cheques.calendar.overrideTitle',
                                )}
                            </h3>
                            {props.workingCalendar.canManage &&
                            props.workingCalendar.configured ? (
                                <form
                                    id="cheque-calendar-override-form"
                                    noValidate
                                    onSubmit={submitCalendarOverride}
                                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                                >
                                    <label className="space-y-1 text-sm">
                                        <span>
                                            {translate(
                                                locale,
                                                'cheques.field.calendarDate',
                                            )}
                                        </span>
                                        <PersianDateInput
                                            id="cheque-calendar-override-date"
                                            type="date"
                                            required
                                            value={
                                                calendarOverrideForm.data
                                                    .calendar_date
                                            }
                                            onChange={(event) => {
                                                calendarOverrideForm.setData(
                                                    'calendar_date',
                                                    event.target.value,
                                                );
                                                calendarOverrideForm.clearErrors(
                                                    'calendar_date',
                                                );
                                                calendarOverrideValidation.clearFieldError(
                                                    'calendar_date',
                                                );
                                            }}
                                            onBlur={() =>
                                                calendarOverrideValidation.validateField(
                                                    'calendar_date',
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                calendarOverrideForm.errors
                                                    .calendar_date ??
                                                calendarOverrideValidation
                                                    .errors.calendar_date,
                                            )}
                                            aria-describedby={
                                                calendarOverrideForm.errors
                                                    .calendar_date ||
                                                calendarOverrideValidation
                                                    .errors.calendar_date
                                                    ? 'cheque-calendar-override-date-error'
                                                    : undefined
                                            }
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        />
                                        <InputError
                                            id="cheque-calendar-override-date-error"
                                            role="alert"
                                            message={
                                                calendarOverrideForm.errors
                                                    .calendar_date ??
                                                calendarOverrideValidation
                                                    .errors.calendar_date
                                            }
                                        />
                                    </label>
                                    <label className="space-y-1 text-sm">
                                        <span>
                                            {translate(
                                                locale,
                                                'cheques.field.calendarStatus',
                                            )}
                                        </span>
                                        <select
                                            id="cheque-calendar-override-status"
                                            required
                                            value={
                                                calendarOverrideForm.data
                                                    .is_working_day
                                                    ? 'working'
                                                    : 'holiday'
                                            }
                                            onChange={(event) =>
                                                calendarOverrideForm.setData(
                                                    'is_working_day',
                                                    event.target.value ===
                                                        'working',
                                                )
                                            }
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="working">
                                                {translate(
                                                    locale,
                                                    'cheques.calendar.workingDay',
                                                )}
                                            </option>
                                            <option value="holiday">
                                                {translate(
                                                    locale,
                                                    'cheques.calendar.holiday',
                                                )}
                                            </option>
                                        </select>
                                    </label>
                                    <label className="space-y-1 text-sm">
                                        <span>
                                            {translate(
                                                locale,
                                                'cheques.field.calendarLabel',
                                            )}
                                        </span>
                                        <input
                                            id="cheque-calendar-override-label"
                                            required
                                            maxLength={120}
                                            value={
                                                calendarOverrideForm.data.label
                                            }
                                            onChange={(event) => {
                                                calendarOverrideForm.setData(
                                                    'label',
                                                    event.target.value,
                                                );
                                                calendarOverrideForm.clearErrors(
                                                    'label',
                                                );
                                                calendarOverrideValidation.clearFieldError(
                                                    'label',
                                                );
                                            }}
                                            onBlur={() =>
                                                calendarOverrideValidation.validateField(
                                                    'label',
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                calendarOverrideForm.errors
                                                    .label ??
                                                calendarOverrideValidation
                                                    .errors.label,
                                            )}
                                            aria-describedby={
                                                calendarOverrideForm.errors
                                                    .label ||
                                                calendarOverrideValidation
                                                    .errors.label
                                                    ? 'cheque-calendar-override-label-error'
                                                    : undefined
                                            }
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        />
                                        <InputError
                                            id="cheque-calendar-override-label-error"
                                            role="alert"
                                            message={
                                                calendarOverrideForm.errors
                                                    .label ??
                                                calendarOverrideValidation
                                                    .errors.label
                                            }
                                        />
                                    </label>
                                    <div className="flex items-end">
                                        <Button
                                            type="submit"
                                            disabled={
                                                calendarOverrideForm.processing
                                            }
                                            className="w-full"
                                        >
                                            {translate(
                                                locale,
                                                'cheques.calendar.addOverride',
                                            )}
                                        </Button>
                                    </div>
                                </form>
                            ) : props.workingCalendar.canManage &&
                              !props.workingCalendar.configured ? (
                                <p
                                    role="status"
                                    className="text-sm text-muted-foreground"
                                >
                                    {translate(
                                        locale,
                                        'cheques.calendar.requiresDays',
                                    )}
                                </p>
                            ) : null}

                            {props.workingCalendar.overrides.length > 0 ? (
                                <ul className="space-y-2">
                                    {props.workingCalendar.overrides.map(
                                        (override) => (
                                            <li
                                                key={override.id}
                                                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 text-sm"
                                            >
                                                <div>
                                                    <p className="font-medium">
                                                        {override.label}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {formatPersianDate(
                                                            override.calendarDate,
                                                        )}{' '}
                                                        ·{' '}
                                                        {translate(
                                                            locale,
                                                            override.isWorkingDay
                                                                ? 'cheques.calendar.workingDay'
                                                                : 'cheques.calendar.holiday',
                                                        )}
                                                    </p>
                                                </div>
                                                {props.workingCalendar
                                                    .canManage ? (
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        disabled={
                                                            disablingCalendarOverrideId !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            disableCalendarException(
                                                                override.id,
                                                            )
                                                        }
                                                    >
                                                        {disablingCalendarOverrideId ===
                                                        override.id
                                                            ? '…'
                                                            : translate(
                                                                  locale,
                                                                  'cheques.calendar.disableOverride',
                                                              )}
                                                    </Button>
                                                ) : null}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        'cheques.calendar.noOverrides',
                                    )}
                                </p>
                            )}
                        </div>

                        <div className="space-y-3 border-t pt-4">
                            <h3 className="font-semibold">
                                {translate(locale, 'cheques.calendar.history')}
                            </h3>
                            {props.workingCalendar.events.length > 0 ? (
                                <ol className="space-y-2">
                                    {props.workingCalendar.events
                                        .slice(0, 20)
                                        .map((event) => (
                                            <li
                                                key={event.id}
                                                className="flex flex-wrap justify-between gap-2 rounded-lg bg-muted/30 p-3 text-sm"
                                            >
                                                <span>
                                                    {translate(
                                                        locale,
                                                        calendarEventTranslationKeys[
                                                            event.eventKey
                                                        ] ??
                                                            'cheques.calendar.history',
                                                    )}
                                                    {event.actorName
                                                        ? ' · ' +
                                                          event.actorName
                                                        : ''}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {formatPersianDate(
                                                        event.occurredAt,
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                </ol>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        'cheques.calendar.noEvents',
                                    )}
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {props.canManagePrintLayout ? (
                    <Card className="min-w-0">
                        <CardHeader>
                            <CardTitle>قالب چاپ چک‌ها</CardTitle>
                            <CardDescription>
                                تنظیمات قالب چاپ برای تمام چک‌های این فضای کاری.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                id="cheque-print-layout-form"
                                noValidate
                                onSubmit={submitPrintLayout}
                                className="space-y-4"
                            >
                                <div className="grid gap-3 md:grid-cols-3">
                                    <label className="space-y-1">
                                        <span className="text-xs text-muted-foreground">
                                            {translate(
                                                locale,
                                                'cheques.field.printTemplate',
                                            )}
                                        </span>
                                        <input
                                            id="cheque-print-template-name"
                                            required
                                            maxLength={80}
                                            value={
                                                printLayoutForm.data
                                                    .template_name
                                            }
                                            onChange={(event) => {
                                                printLayoutForm.setData(
                                                    'template_name',
                                                    event.target.value,
                                                );
                                                printLayoutForm.clearErrors(
                                                    'template_name',
                                                );
                                                printLayoutValidation.clearFieldError(
                                                    'template_name',
                                                );
                                            }}
                                            onBlur={() =>
                                                printLayoutValidation.validateField(
                                                    'template_name',
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                printLayoutForm.errors
                                                    .template_name ??
                                                printLayoutValidation.errors
                                                    .template_name,
                                            )}
                                            aria-describedby={
                                                printLayoutForm.errors
                                                    .template_name ||
                                                printLayoutValidation.errors
                                                    .template_name
                                                    ? 'cheque-print-template-name-error'
                                                    : undefined
                                            }
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        />
                                        <InputError
                                            id="cheque-print-template-name-error"
                                            role="alert"
                                            message={
                                                printLayoutForm.errors
                                                    .template_name ??
                                                printLayoutValidation.errors
                                                    .template_name
                                            }
                                        />
                                    </label>
                                    <label className="space-y-1">
                                        <span className="text-xs text-muted-foreground">
                                            {translate(
                                                locale,
                                                'cheques.field.paperSize',
                                            )}
                                        </span>
                                        <select
                                            id="cheque-print-paper-size"
                                            required
                                            value={
                                                printLayoutForm.data.paper_size
                                            }
                                            onChange={(event) => {
                                                printLayoutForm.setData(
                                                    'paper_size',
                                                    event.target
                                                        .value as PrintLayout['paperSize'],
                                                );
                                                printLayoutForm.clearErrors(
                                                    'paper_size',
                                                );
                                                printLayoutValidation.clearFieldError(
                                                    'paper_size',
                                                );
                                            }}
                                            onBlur={() =>
                                                printLayoutValidation.validateField(
                                                    'paper_size',
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                printLayoutForm.errors
                                                    .paper_size ??
                                                printLayoutValidation.errors
                                                    .paper_size,
                                            )}
                                            aria-describedby={
                                                printLayoutForm.errors
                                                    .paper_size ||
                                                printLayoutValidation.errors
                                                    .paper_size
                                                    ? 'cheque-print-paper-size-error'
                                                    : undefined
                                            }
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="A4">A4</option>
                                            <option value="A5">A5</option>
                                            <option value="LETTER">
                                                Letter
                                            </option>
                                        </select>
                                        <InputError
                                            id="cheque-print-paper-size-error"
                                            role="alert"
                                            message={
                                                printLayoutForm.errors
                                                    .paper_size ??
                                                printLayoutValidation.errors
                                                    .paper_size
                                            }
                                        />
                                    </label>
                                    <label className="space-y-1">
                                        <span className="text-xs text-muted-foreground">
                                            {translate(
                                                locale,
                                                'cheques.field.headerText',
                                            )}
                                        </span>
                                        <input
                                            id="cheque-print-header-text"
                                            maxLength={180}
                                            value={
                                                printLayoutForm.data.header_text
                                            }
                                            onChange={(event) => {
                                                printLayoutForm.setData(
                                                    'header_text',
                                                    event.target.value,
                                                );
                                                printLayoutForm.clearErrors(
                                                    'header_text',
                                                );
                                                printLayoutValidation.clearFieldError(
                                                    'header_text',
                                                );
                                            }}
                                            onBlur={() =>
                                                printLayoutValidation.validateField(
                                                    'header_text',
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                printLayoutForm.errors
                                                    .header_text ??
                                                printLayoutValidation.errors
                                                    .header_text,
                                            )}
                                            aria-describedby={
                                                printLayoutForm.errors
                                                    .header_text ||
                                                printLayoutValidation.errors
                                                    .header_text
                                                    ? 'cheque-print-header-error'
                                                    : undefined
                                            }
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                            placeholder="مثلاً واحد مالی"
                                        />
                                        <InputError
                                            id="cheque-print-header-error"
                                            role="alert"
                                            message={
                                                printLayoutForm.errors
                                                    .header_text ??
                                                printLayoutValidation.errors
                                                    .header_text
                                            }
                                        />
                                    </label>
                                </div>
                                <label className="block space-y-1">
                                    <span className="text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'cheques.field.footerText',
                                        )}
                                    </span>
                                    <textarea
                                        id="cheque-print-footer-text"
                                        maxLength={500}
                                        rows={2}
                                        value={printLayoutForm.data.footer_text}
                                        onChange={(event) => {
                                            printLayoutForm.setData(
                                                'footer_text',
                                                event.target.value,
                                            );
                                            printLayoutForm.clearErrors(
                                                'footer_text',
                                            );
                                            printLayoutValidation.clearFieldError(
                                                'footer_text',
                                            );
                                        }}
                                        onBlur={() =>
                                            printLayoutValidation.validateField(
                                                'footer_text',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            printLayoutForm.errors
                                                .footer_text ??
                                            printLayoutValidation.errors
                                                .footer_text,
                                        )}
                                        aria-describedby={
                                            printLayoutForm.errors
                                                .footer_text ||
                                            printLayoutValidation.errors
                                                .footer_text
                                                ? 'cheque-print-footer-error'
                                                : undefined
                                        }
                                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                        placeholder="متن توضیحی یا داخلی نسخه چاپی"
                                    />
                                    <InputError
                                        id="cheque-print-footer-error"
                                        role="alert"
                                        message={
                                            printLayoutForm.errors
                                                .footer_text ??
                                            printLayoutValidation.errors
                                                .footer_text
                                        }
                                    />
                                </label>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    {(
                                        [
                                            ['show_branch', 'نمایش نام شعبه'],
                                            [
                                                'show_bank_account',
                                                'نمایش حساب مالی مرتبط',
                                            ],
                                            [
                                                'show_reference',
                                                'نمایش شماره مرجع',
                                            ],
                                            ['show_notes', 'نمایش توضیحات'],
                                            [
                                                'show_status_history',
                                                'نمایش گردش وضعیت',
                                            ],
                                            [
                                                'show_holder_history',
                                                'نمایش ظهرنویسی و انتقال دارنده',
                                            ],
                                            [
                                                'show_settlement_allocations',
                                                'نمایش تخصیص‌های تسویه',
                                            ],
                                            [
                                                'show_reversals',
                                                'نمایش اسناد برگشت',
                                            ],
                                            [
                                                'show_bank_reconciliation',
                                                'نمایش تطبیق بانکی',
                                            ],
                                        ] as const
                                    ).map(([field, label]) => (
                                        <label
                                            key={field}
                                            className="flex items-center gap-2 rounded-md border p-2 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={
                                                    printLayoutForm.data[field]
                                                }
                                                onChange={(event) =>
                                                    printLayoutForm.setData(
                                                        field,
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                            <span>{label}</span>
                                        </label>
                                    ))}
                                </div>
                                {(Object.keys(printLayoutForm.errors).length >
                                    0 ||
                                    Object.keys(printLayoutValidation.errors)
                                        .length > 0) && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {translate(
                                            locale,
                                            'forms.validation.summary',
                                        )}
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    disabled={printLayoutForm.processing}
                                >
                                    {printLayoutForm.processing
                                        ? 'در حال ذخیره…'
                                        : 'ذخیره قالب چاپ'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}
                <form
                    id="cheque-filter-form"
                    data-lenya-tour-target="financial-cheques-filters"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (filterForm.processing) return;

                        if (!chequeFilterValidation.validate()) {
                            focusInvalid('cheque-filter-form');
                            return;
                        }

                        filterForm.transform((data) => ({
                            ...data,
                            direction: data.direction || null,
                            status: data.status || null,
                            branch_id: data.branch_id
                                ? Number(data.branch_id)
                                : null,
                            per_page: Number(data.per_page),
                            page: 1,
                        }));
                        filterForm.get(
                            '/workspaces/' + props.workspace.id + '/cheques',
                            {
                                preserveState: true,
                                preserveScroll: true,
                                replace: true,
                                onSuccess: () =>
                                    chequeFilterValidation.clearErrors(),
                                onError: () =>
                                    focusInvalid('cheque-filter-form'),
                            },
                        );
                    }}
                    className="grid gap-3 rounded-xl border p-4 md:grid-cols-[minmax(12rem,2fr)_1fr_1fr_1fr_auto]"
                >
                    <label className="space-y-1">
                        <span className="text-xs text-muted-foreground">
                            {translate(locale, 'cheques.field.search')} · شماره،
                            طرف حساب، بانک یا مرجع
                        </span>
                        <input
                            id="cheque-filter-search"
                            value={filterForm.data.search}
                            onChange={(event) => {
                                filterForm.setData(
                                    'search',
                                    event.target.value,
                                );
                                filterForm.clearErrors('search');
                                chequeFilterValidation.clearFieldError(
                                    'search',
                                );
                            }}
                            onBlur={() =>
                                chequeFilterValidation.validateField('search')
                            }
                            maxLength={100}
                            aria-invalid={Boolean(
                                filterForm.errors.search ??
                                chequeFilterValidation.errors.search,
                            )}
                            aria-describedby={
                                filterForm.errors.search ||
                                chequeFilterValidation.errors.search
                                    ? 'cheque-filter-search-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                            placeholder="عبارت جست‌وجو"
                        />
                        <InputError
                            id="cheque-filter-search-error"
                            role="alert"
                            message={
                                filterForm.errors.search ??
                                chequeFilterValidation.errors.search
                            }
                        />
                    </label>
                    <label className="space-y-1">
                        <span className="text-xs text-muted-foreground">
                            {translate(locale, 'cheques.field.direction')}
                        </span>
                        <select
                            id="cheque-filter-direction"
                            value={filterForm.data.direction}
                            onChange={(event) => {
                                filterForm.setData(
                                    'direction',
                                    event.target.value,
                                );
                                filterForm.clearErrors('direction');
                                chequeFilterValidation.clearFieldError(
                                    'direction',
                                );
                            }}
                            onBlur={() =>
                                chequeFilterValidation.validateField(
                                    'direction',
                                )
                            }
                            aria-invalid={Boolean(
                                filterForm.errors.direction ??
                                chequeFilterValidation.errors.direction,
                            )}
                            aria-describedby={
                                filterForm.errors.direction ||
                                chequeFilterValidation.errors.direction
                                    ? 'cheque-filter-direction-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">همه</option>
                            <option value="incoming">دریافتی</option>
                            <option value="outgoing">صادره</option>
                        </select>
                        <InputError
                            id="cheque-filter-direction-error"
                            role="alert"
                            message={
                                filterForm.errors.direction ??
                                chequeFilterValidation.errors.direction
                            }
                        />
                    </label>
                    <label className="space-y-1">
                        <span className="text-xs text-muted-foreground">
                            {translate(locale, 'cheques.field.status')}
                        </span>
                        <select
                            id="cheque-filter-status"
                            value={filterForm.data.status}
                            onChange={(event) => {
                                filterForm.setData(
                                    'status',
                                    event.target.value,
                                );
                                filterForm.clearErrors('status');
                                chequeFilterValidation.clearFieldError(
                                    'status',
                                );
                            }}
                            onBlur={() =>
                                chequeFilterValidation.validateField('status')
                            }
                            aria-invalid={Boolean(
                                filterForm.errors.status ??
                                chequeFilterValidation.errors.status,
                            )}
                            aria-describedby={
                                filterForm.errors.status ||
                                chequeFilterValidation.errors.status
                                    ? 'cheque-filter-status-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">همه</option>
                            <option value="registered">ثبت‌شده</option>
                            <option value="deposited">واگذار به بانک</option>
                            <option value="issued">صادرشده</option>
                            <option value="cleared">تسویه‌شده</option>
                            <option value="returned">برگشتی</option>
                            <option value="voided">باطل‌شده</option>
                        </select>
                        <InputError
                            id="cheque-filter-status-error"
                            role="alert"
                            message={
                                filterForm.errors.status ??
                                chequeFilterValidation.errors.status
                            }
                        />
                    </label>
                    <label className="space-y-1">
                        <span className="text-xs text-muted-foreground">
                            {translate(locale, 'cheques.field.branch')}
                        </span>
                        <select
                            id="cheque-filter-branch"
                            value={filterForm.data.branch_id}
                            onChange={(event) => {
                                filterForm.setData(
                                    'branch_id',
                                    event.target.value,
                                );
                                filterForm.clearErrors('branch_id');
                                chequeFilterValidation.clearFieldError(
                                    'branch_id',
                                );
                            }}
                            onBlur={() =>
                                chequeFilterValidation.validateField(
                                    'branch_id',
                                )
                            }
                            aria-invalid={Boolean(
                                filterForm.errors.branch_id ??
                                chequeFilterValidation.errors.branch_id,
                            )}
                            aria-describedby={
                                filterForm.errors.branch_id ||
                                chequeFilterValidation.errors.branch_id
                                    ? 'cheque-filter-branch-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">همه شعب مجاز</option>
                            {props.branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                        <InputError
                            id="cheque-filter-branch-error"
                            role="alert"
                            message={
                                filterForm.errors.branch_id ??
                                chequeFilterValidation.errors.branch_id
                            }
                        />
                    </label>
                    <label className="space-y-1">
                        <span className="text-xs text-muted-foreground">
                            {translate(locale, 'cheques.field.perPage')}
                        </span>
                        <select
                            id="cheque-filter-per-page"
                            value={filterForm.data.per_page}
                            onChange={(event) => {
                                filterForm.setData(
                                    'per_page',
                                    event.target.value,
                                );
                                filterForm.clearErrors('per_page');
                                chequeFilterValidation.clearFieldError(
                                    'per_page',
                                );
                            }}
                            onBlur={() =>
                                chequeFilterValidation.validateField('per_page')
                            }
                            aria-invalid={Boolean(
                                filterForm.errors.per_page ??
                                chequeFilterValidation.errors.per_page,
                            )}
                            aria-describedby={
                                filterForm.errors.per_page ||
                                chequeFilterValidation.errors.per_page
                                    ? 'cheque-filter-per-page-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="25">۲۵</option>
                            <option value="50">۵۰</option>
                        </select>
                        <InputError
                            id="cheque-filter-per-page-error"
                            role="alert"
                            message={
                                filterForm.errors.per_page ??
                                chequeFilterValidation.errors.per_page
                            }
                        />
                    </label>
                    <button
                        type="submit"
                        disabled={filterForm.processing}
                        className="self-end rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                    >
                        اعمال فیلتر
                    </button>
                </form>
                {props.flash?.success && (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {props.flash.success}
                    </p>
                )}
                {errorList.map((error, i) => (
                    <p
                        role="alert"
                        key={i}
                        className="text-sm text-destructive"
                    >
                        {error}
                    </p>
                ))}
                {props.canManage && (
                    <BusinessTaskSection
                        className="min-w-0"
                        title="ثبت دسته‌چک"
                        description="حساب بانکی، محدوده شماره‌ها و مشخصات دسته‌چک را ثبت کنید."
                    >
                        <form
                            id="cheque-book-create-form"
                            noValidate
                            onSubmit={submitBook}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <label className="space-y-1 text-sm">
                                حساب بانکی
                                <select
                                    id="book-financial-account"
                                    required
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={book.data.financial_account_id}
                                    onChange={(event) => {
                                        book.setData(
                                            'financial_account_id',
                                            event.target.value,
                                        );
                                        book.clearErrors(
                                            'financial_account_id',
                                        );
                                        bookValidation.clearFieldError(
                                            'financial_account_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        bookValidation.validateField(
                                            'financial_account_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        book.errors.financial_account_id ??
                                        bookValidation.errors
                                            .financial_account_id,
                                    )}
                                    aria-describedby={
                                        book.errors.financial_account_id ||
                                        bookValidation.errors
                                            .financial_account_id
                                            ? 'book-financial-account-error'
                                            : undefined
                                    }
                                >
                                    <option value="">انتخاب حساب</option>
                                    {props.accounts
                                        .filter((a) => a.type === 'bank')
                                        .map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.name} · {a.currency}
                                            </option>
                                        ))}
                                </select>
                                <InputError
                                    id="book-financial-account-error"
                                    role="alert"
                                    message={
                                        book.errors.financial_account_id ??
                                        bookValidation.errors
                                            .financial_account_id
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                شعبه
                                <select
                                    id="book-branch"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={book.data.branch_id}
                                    onChange={(event) => {
                                        book.setData(
                                            'branch_id',
                                            event.target.value,
                                        );
                                        book.clearErrors('branch_id');
                                        bookValidation.clearFieldError(
                                            'branch_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        bookValidation.validateField(
                                            'branch_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        book.errors.branch_id ??
                                        bookValidation.errors.branch_id,
                                    )}
                                    aria-describedby={
                                        book.errors.branch_id ||
                                        bookValidation.errors.branch_id
                                            ? 'book-branch-error'
                                            : undefined
                                    }
                                >
                                    <option value="">بدون محدودیت شعبه</option>
                                    {props.branches.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="book-branch-error"
                                    role="alert"
                                    message={
                                        book.errors.branch_id ??
                                        bookValidation.errors.branch_id
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                نام بانک
                                <input
                                    id="book-bank-name"
                                    required
                                    maxLength={120}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={book.data.bank_name}
                                    onChange={(event) => {
                                        book.setData(
                                            'bank_name',
                                            event.target.value,
                                        );
                                        book.clearErrors('bank_name');
                                        bookValidation.clearFieldError(
                                            'bank_name',
                                        );
                                    }}
                                    onBlur={() =>
                                        bookValidation.validateField(
                                            'bank_name',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        book.errors.bank_name ??
                                        bookValidation.errors.bank_name,
                                    )}
                                    aria-describedby={
                                        book.errors.bank_name ||
                                        bookValidation.errors.bank_name
                                            ? 'book-bank-name-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="book-bank-name-error"
                                    role="alert"
                                    message={
                                        book.errors.bank_name ??
                                        bookValidation.errors.bank_name
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                شناسه غیرحساس / چهار رقم پایانی
                                <input
                                    id="book-account-reference"
                                    required
                                    maxLength={80}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={book.data.account_reference}
                                    onChange={(event) => {
                                        book.setData(
                                            'account_reference',
                                            event.target.value,
                                        );
                                        book.clearErrors('account_reference');
                                        bookValidation.clearFieldError(
                                            'account_reference',
                                        );
                                    }}
                                    onBlur={() =>
                                        bookValidation.validateField(
                                            'account_reference',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        book.errors.account_reference ??
                                        bookValidation.errors.account_reference,
                                    )}
                                    aria-describedby={
                                        book.errors.account_reference ||
                                        bookValidation.errors.account_reference
                                            ? 'book-account-reference-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="book-account-reference-error"
                                    role="alert"
                                    message={
                                        book.errors.account_reference ??
                                        bookValidation.errors.account_reference
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                سری
                                <input
                                    id="book-series"
                                    maxLength={40}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={book.data.series}
                                    onChange={(event) => {
                                        book.setData(
                                            'series',
                                            event.target.value,
                                        );
                                        book.clearErrors('series');
                                        bookValidation.clearFieldError(
                                            'series',
                                        );
                                    }}
                                    onBlur={() =>
                                        bookValidation.validateField('series')
                                    }
                                    aria-invalid={Boolean(
                                        book.errors.series ??
                                        bookValidation.errors.series,
                                    )}
                                    aria-describedby={
                                        book.errors.series ||
                                        bookValidation.errors.series
                                            ? 'book-series-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="book-series-error"
                                    role="alert"
                                    message={
                                        book.errors.series ??
                                        bookValidation.errors.series
                                    }
                                />
                            </label>
                            <div className="grid grid-cols-2 gap-2">
                                <label className="space-y-1 text-sm">
                                    از شماره
                                    <input
                                        id="book-first-number"
                                        required
                                        inputMode="numeric"
                                        className="h-11 w-full rounded-md border bg-background px-3"
                                        value={book.data.first_number}
                                        onChange={(event) => {
                                            book.setData(
                                                'first_number',
                                                event.target.value,
                                            );
                                            book.clearErrors(
                                                'first_number',
                                                'last_number',
                                            );
                                            bookValidation.clearFieldError(
                                                'first_number',
                                            );
                                            bookValidation.clearFieldError(
                                                'last_number',
                                            );
                                        }}
                                        onBlur={() =>
                                            bookValidation.validateField(
                                                'first_number',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            book.errors.first_number ??
                                            bookValidation.errors.first_number,
                                        )}
                                        aria-describedby={
                                            book.errors.first_number ||
                                            bookValidation.errors.first_number
                                                ? 'book-first-number-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="book-first-number-error"
                                        role="alert"
                                        message={
                                            book.errors.first_number ??
                                            bookValidation.errors.first_number
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    تا شماره
                                    <input
                                        id="book-last-number"
                                        required
                                        inputMode="numeric"
                                        className="h-11 w-full rounded-md border bg-background px-3"
                                        value={book.data.last_number}
                                        onChange={(event) => {
                                            book.setData(
                                                'last_number',
                                                event.target.value,
                                            );
                                            book.clearErrors('last_number');
                                            bookValidation.clearFieldError(
                                                'last_number',
                                            );
                                        }}
                                        onBlur={() =>
                                            bookValidation.validateField(
                                                'last_number',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            book.errors.last_number ??
                                            bookValidation.errors.last_number,
                                        )}
                                        aria-describedby={
                                            book.errors.last_number ||
                                            bookValidation.errors.last_number
                                                ? 'book-last-number-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="book-last-number-error"
                                        role="alert"
                                        message={
                                            book.errors.last_number ??
                                            bookValidation.errors.last_number
                                        }
                                    />
                                </label>
                            </div>
                            {(Object.keys(book.errors).length > 0 ||
                                Object.keys(bookValidation.errors).length >
                                    0) && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive md:col-span-3"
                                >
                                    {translate(
                                        locale,
                                        'forms.validation.summary',
                                    )}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={book.processing}
                                className="self-end rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                {book.processing ? 'در حال ثبت…' : 'ثبت دسته‌چک'}
                            </button>
                        </form>
                    </BusinessTaskSection>
                )}
                {props.canManage && (
                    <BusinessTaskSection
                        className="min-w-0"
                        title="ثبت چک"
                        description="چک دریافتی یا صادره را به دفتر مالی اضافه کنید."
                    >
                        <form
                            id="cheque-create-form"
                            noValidate
                            onSubmit={submitCheque}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <label className="space-y-1 text-sm">
                                نوع چک
                                <select
                                    id="cheque-direction"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.direction}
                                    onChange={(event) => {
                                        const direction = event.target.value as
                                            | 'incoming'
                                            | 'outgoing';
                                        cheque.setData('direction', direction);
                                        if (direction === 'incoming') {
                                            cheque.setData(
                                                'cheque_book_id',
                                                '',
                                            );
                                            cheque.clearErrors(
                                                'cheque_book_id',
                                            );
                                            chequeValidation.clearFieldError(
                                                'cheque_book_id',
                                            );
                                        }
                                        cheque.clearErrors('direction');
                                        chequeValidation.clearFieldError(
                                            'direction',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'direction',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.direction ??
                                        chequeValidation.errors.direction,
                                    )}
                                    aria-describedby={
                                        cheque.errors.direction ||
                                        chequeValidation.errors.direction
                                            ? 'cheque-direction-error'
                                            : undefined
                                    }
                                >
                                    <option value="incoming">دریافتی</option>
                                    <option value="outgoing">صادره</option>
                                </select>
                                <InputError
                                    id="cheque-direction-error"
                                    role="alert"
                                    message={
                                        cheque.errors.direction ??
                                        chequeValidation.errors.direction
                                    }
                                />
                            </label>
                            {cheque.data.direction === 'outgoing' && (
                                <label className="space-y-1 text-sm">
                                    دسته‌چک
                                    <select
                                        id="cheque-book-select"
                                        required
                                        className="h-11 w-full rounded-md border bg-background px-3"
                                        value={cheque.data.cheque_book_id}
                                        onChange={(event) => {
                                            const selected = props.books.find(
                                                (bookItem) =>
                                                    String(bookItem.id) ===
                                                    event.target.value,
                                            );
                                            cheque.setData((values) => ({
                                                ...values,
                                                cheque_book_id:
                                                    event.target.value,
                                                financial_account_id: selected
                                                    ? String(
                                                          selected.financial_account_id,
                                                      )
                                                    : values.financial_account_id,
                                                branch_id: selected?.branch_id
                                                    ? String(selected.branch_id)
                                                    : '',
                                                bank_name:
                                                    selected?.bank_name ??
                                                    values.bank_name,
                                            }));
                                            cheque.clearErrors(
                                                'cheque_book_id',
                                                'financial_account_id',
                                                'bank_name',
                                            );
                                            chequeValidation.clearFieldError(
                                                'cheque_book_id',
                                            );
                                            chequeValidation.clearFieldError(
                                                'financial_account_id',
                                            );
                                            chequeValidation.clearFieldError(
                                                'bank_name',
                                            );
                                        }}
                                        onBlur={() =>
                                            chequeValidation.validateField(
                                                'cheque_book_id',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            cheque.errors.cheque_book_id ??
                                            chequeValidation.errors
                                                .cheque_book_id,
                                        )}
                                        aria-describedby={
                                            cheque.errors.cheque_book_id ||
                                            chequeValidation.errors
                                                .cheque_book_id
                                                ? 'cheque-book-select-error'
                                                : undefined
                                        }
                                    >
                                        <option value="">انتخاب دسته‌چک</option>
                                        {props.books.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.bank_name} ·{' '}
                                                {b.account_reference} · شماره
                                                بعدی {b.next_number}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        id="cheque-book-select-error"
                                        role="alert"
                                        message={
                                            cheque.errors.cheque_book_id ??
                                            chequeValidation.errors
                                                .cheque_book_id
                                        }
                                    />
                                </label>
                            )}
                            <label className="space-y-1 text-sm">
                                حساب بانکی
                                <select
                                    id="cheque-financial-account"
                                    required
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.financial_account_id}
                                    onChange={(event) => {
                                        const account = props.accounts.find(
                                            (item) =>
                                                String(item.id) ===
                                                event.target.value,
                                        );
                                        cheque.setData((values) => ({
                                            ...values,
                                            financial_account_id:
                                                event.target.value,
                                            currency:
                                                account?.currency ??
                                                values.currency,
                                            branch_id: account?.branch_id
                                                ? String(account.branch_id)
                                                : '',
                                            cheque_book_id:
                                                values.direction === 'outgoing'
                                                    ? ''
                                                    : values.cheque_book_id,
                                        }));
                                        cheque.clearErrors(
                                            'financial_account_id',
                                            'cheque_book_id',
                                        );
                                        chequeValidation.clearFieldError(
                                            'financial_account_id',
                                        );
                                        chequeValidation.clearFieldError(
                                            'cheque_book_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'financial_account_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.financial_account_id ??
                                        chequeValidation.errors
                                            .financial_account_id,
                                    )}
                                    aria-describedby={
                                        cheque.errors.financial_account_id ||
                                        chequeValidation.errors
                                            .financial_account_id
                                            ? 'cheque-financial-account-error'
                                            : undefined
                                    }
                                >
                                    {/* incoming and outgoing accounts */}
                                    <option value="">انتخاب حساب</option>
                                    {props.accounts
                                        .filter((a) => a.type === 'bank')
                                        .map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.name} · {a.currency}
                                            </option>
                                        ))}
                                </select>
                                <InputError
                                    id="cheque-financial-account-error"
                                    role="alert"
                                    message={
                                        cheque.errors.financial_account_id ??
                                        chequeValidation.errors
                                            .financial_account_id
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                شماره چک
                                <input
                                    id="cheque-number"
                                    required
                                    maxLength={80}
                                    pattern="[0-9A-Za-z-]+"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.cheque_number}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'cheque_number',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('cheque_number');
                                        chequeValidation.clearFieldError(
                                            'cheque_number',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'cheque_number',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.cheque_number ??
                                        chequeValidation.errors.cheque_number,
                                    )}
                                    aria-describedby={
                                        cheque.errors.cheque_number ||
                                        chequeValidation.errors.cheque_number
                                            ? 'cheque-number-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-number-error"
                                    role="alert"
                                    message={
                                        cheque.errors.cheque_number ??
                                        chequeValidation.errors.cheque_number
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                بانک
                                <input
                                    id="cheque-bank-name"
                                    required
                                    maxLength={120}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.bank_name}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'bank_name',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('bank_name');
                                        chequeValidation.clearFieldError(
                                            'bank_name',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'bank_name',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.bank_name ??
                                        chequeValidation.errors.bank_name,
                                    )}
                                    aria-describedby={
                                        cheque.errors.bank_name ||
                                        chequeValidation.errors.bank_name
                                            ? 'cheque-bank-name-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-bank-name-error"
                                    role="alert"
                                    message={
                                        cheque.errors.bank_name ??
                                        chequeValidation.errors.bank_name
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                ذی‌نفع / صادرکننده
                                <input
                                    id="cheque-party-name"
                                    required
                                    maxLength={180}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.party_name}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'party_name',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('party_name');
                                        chequeValidation.clearFieldError(
                                            'party_name',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'party_name',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.party_name ??
                                        chequeValidation.errors.party_name,
                                    )}
                                    aria-describedby={
                                        cheque.errors.party_name ||
                                        chequeValidation.errors.party_name
                                            ? 'cheque-party-name-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-party-name-error"
                                    role="alert"
                                    message={
                                        cheque.errors.party_name ??
                                        chequeValidation.errors.party_name
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                مبلغ
                                <input
                                    id="cheque-amount"
                                    required
                                    inputMode="decimal"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.amount}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'amount',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('amount');
                                        chequeValidation.clearFieldError(
                                            'amount',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField('amount')
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.amount ??
                                        chequeValidation.errors.amount,
                                    )}
                                    aria-describedby={
                                        cheque.errors.amount ||
                                        chequeValidation.errors.amount
                                            ? 'cheque-amount-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-amount-error"
                                    role="alert"
                                    message={
                                        cheque.errors.amount ??
                                        chequeValidation.errors.amount
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                ارز
                                <input
                                    id="cheque-currency"
                                    required
                                    maxLength={3}
                                    pattern="[A-Z]{3}"
                                    className="h-11 w-full rounded-md border bg-background px-3 uppercase"
                                    value={cheque.data.currency}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'currency',
                                            event.target.value.toUpperCase(),
                                        );
                                        cheque.clearErrors('currency');
                                        chequeValidation.clearFieldError(
                                            'currency',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'currency',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.currency ??
                                        chequeValidation.errors.currency,
                                    )}
                                    aria-describedby={
                                        cheque.errors.currency ||
                                        chequeValidation.errors.currency
                                            ? 'cheque-currency-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-currency-error"
                                    role="alert"
                                    message={
                                        cheque.errors.currency ??
                                        chequeValidation.errors.currency
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                نرخ تبدیل (در صورت تفاوت ارز)
                                <input
                                    id="cheque-exchange-rate"
                                    inputMode="decimal"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.exchange_rate}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'exchange_rate',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('exchange_rate');
                                        chequeValidation.clearFieldError(
                                            'exchange_rate',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'exchange_rate',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.exchange_rate ??
                                        chequeValidation.errors.exchange_rate,
                                    )}
                                    aria-describedby={
                                        cheque.errors.exchange_rate ||
                                        chequeValidation.errors.exchange_rate
                                            ? 'cheque-exchange-rate-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-exchange-rate-error"
                                    role="alert"
                                    message={
                                        cheque.errors.exchange_rate ??
                                        chequeValidation.errors.exchange_rate
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                تاریخ سررسید
                                <PersianDateInput
                                    required
                                    type="date"
                                    calendarPresentation="modal"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    id="cheque-due-date"
                                    value={cheque.data.due_date}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'due_date',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('due_date');
                                        chequeValidation.clearFieldError(
                                            'due_date',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'due_date',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.due_date ??
                                        chequeValidation.errors.due_date,
                                    )}
                                    aria-describedby={
                                        cheque.errors.due_date ||
                                        chequeValidation.errors.due_date
                                            ? 'cheque-due-date-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-due-date-error"
                                    role="alert"
                                    message={
                                        cheque.errors.due_date ??
                                        chequeValidation.errors.due_date
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                تاریخ صدور
                                <PersianDateInput
                                    type="date"
                                    calendarPresentation="modal"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    id="cheque-issue-date"
                                    value={cheque.data.issue_date}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'issue_date',
                                            event.target.value,
                                        );
                                        cheque.clearErrors(
                                            'issue_date',
                                            'due_date',
                                        );
                                        chequeValidation.clearFieldError(
                                            'issue_date',
                                        );
                                        chequeValidation.clearFieldError(
                                            'due_date',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'issue_date',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.issue_date ??
                                        chequeValidation.errors.issue_date,
                                    )}
                                    aria-describedby={
                                        cheque.errors.issue_date ||
                                        chequeValidation.errors.issue_date
                                            ? 'cheque-issue-date-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-issue-date-error"
                                    role="alert"
                                    message={
                                        cheque.errors.issue_date ??
                                        chequeValidation.errors.issue_date
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                شناسه سند پرداختنی
                                <input
                                    id="cheque-payable-id"
                                    inputMode="numeric"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.payable_id}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'payable_id',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('payable_id');
                                        chequeValidation.clearFieldError(
                                            'payable_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'payable_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.payable_id ??
                                        chequeValidation.errors.payable_id,
                                    )}
                                    aria-describedby={
                                        cheque.errors.payable_id ||
                                        chequeValidation.errors.payable_id
                                            ? 'cheque-payable-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-payable-error"
                                    role="alert"
                                    message={
                                        cheque.errors.payable_id ??
                                        chequeValidation.errors.payable_id
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                شناسه سند دریافتنی
                                <input
                                    id="cheque-receivable-id"
                                    inputMode="numeric"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.receivable_id}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'receivable_id',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('receivable_id');
                                        chequeValidation.clearFieldError(
                                            'receivable_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'receivable_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.receivable_id ??
                                        chequeValidation.errors.receivable_id,
                                    )}
                                    aria-describedby={
                                        cheque.errors.receivable_id ||
                                        chequeValidation.errors.receivable_id
                                            ? 'cheque-receivable-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-receivable-error"
                                    role="alert"
                                    message={
                                        cheque.errors.receivable_id ??
                                        chequeValidation.errors.receivable_id
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                مرجع
                                <input
                                    id="cheque-reference"
                                    maxLength={120}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.reference}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'reference',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('reference');
                                        chequeValidation.clearFieldError(
                                            'reference',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField(
                                            'reference',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.reference ??
                                        chequeValidation.errors.reference,
                                    )}
                                    aria-describedby={
                                        cheque.errors.reference ||
                                        chequeValidation.errors.reference
                                            ? 'cheque-reference-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-reference-error"
                                    role="alert"
                                    message={
                                        cheque.errors.reference ??
                                        chequeValidation.errors.reference
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                توضیحات
                                <input
                                    id="cheque-note"
                                    maxLength={255}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={cheque.data.note}
                                    onChange={(event) => {
                                        cheque.setData(
                                            'note',
                                            event.target.value,
                                        );
                                        cheque.clearErrors('note');
                                        chequeValidation.clearFieldError(
                                            'note',
                                        );
                                    }}
                                    onBlur={() =>
                                        chequeValidation.validateField('note')
                                    }
                                    aria-invalid={Boolean(
                                        cheque.errors.note ??
                                        chequeValidation.errors.note,
                                    )}
                                    aria-describedby={
                                        cheque.errors.note ||
                                        chequeValidation.errors.note
                                            ? 'cheque-note-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="cheque-note-error"
                                    role="alert"
                                    message={
                                        cheque.errors.note ??
                                        chequeValidation.errors.note
                                    }
                                />
                            </label>
                            {(Object.keys(cheque.errors).length > 0 ||
                                Object.keys(chequeValidation.errors).length >
                                    0) && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive md:col-span-3"
                                >
                                    {translate(
                                        locale,
                                        'forms.validation.summary',
                                    )}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={cheque.processing}
                                className="self-end rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                {cheque.processing ? 'در حال ثبت…' : 'ثبت چک'}
                            </button>
                        </form>
                    </BusinessTaskSection>
                )}
                <section
                    className="space-y-3"
                    data-lenya-tour-target="financial-cheques-register"
                >
                    <h2 className="text-lg font-semibold">دفتر چک‌ها</h2>
                    {props.cheques.length === 0 && (
                        <div className="rounded-xl border p-8 text-center text-muted-foreground">
                            هنوز چکی ثبت نشده است.
                        </div>
                    )}
                    {props.cheques.map((item) => (
                        <article
                            key={item.id}
                            className="flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-center md:justify-between"
                        >
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    {item.direction === 'incoming'
                                        ? 'چک دریافتی'
                                        : 'چک صادره'}{' '}
                                    · {item.cheque_number} · {item.amount}{' '}
                                    {item.currency}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {item.bank_name} · {item.party_name} ·
                                    سررسید {formatPersianDate(item.due_date)}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {translate(
                                        locale,
                                        'cheques.status.' + item.status,
                                    )}{' '}
                                    · {item.note ?? 'بدون توضیحات'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    دارنده فعلی:{' '}
                                    {item.current_holder_name ?? 'ثبت نشده'}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={
                                        '/workspaces/' +
                                        props.workspace.id +
                                        '/cheques/' +
                                        item.id +
                                        '/print'
                                    }
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                >
                                    نسخه چاپی
                                </a>
                                {props.canManage &&
                                    ((item.direction === 'incoming' &&
                                        ['registered', 'deposited'].includes(
                                            item.status,
                                        )) ||
                                        (item.direction === 'outgoing' &&
                                            item.status === 'issued')) && (
                                        <form
                                            id={`cheque-holder-form-${item.id}`}
                                            noValidate
                                            onSubmit={(event) =>
                                                submitHolder(event, item)
                                            }
                                            className="flex flex-wrap gap-2"
                                        >
                                            <label className="min-w-44 space-y-1">
                                                <span className="sr-only">
                                                    دارنده جدید
                                                </span>
                                                <input
                                                    id={`cheque-holder-name-${item.id}`}
                                                    required
                                                    maxLength={180}
                                                    aria-label="دارنده جدید"
                                                    placeholder="نام دارنده جدید"
                                                    className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                    value={
                                                        holder.data
                                                            .to_holder_name
                                                    }
                                                    onChange={(event) => {
                                                        holder.setData(
                                                            'to_holder_name',
                                                            event.target.value,
                                                        );
                                                        holder.clearErrors(
                                                            'to_holder_name',
                                                        );
                                                        holderValidation.clearFieldError(
                                                            'to_holder_name',
                                                        );
                                                    }}
                                                    onBlur={() =>
                                                        holderValidation.validateField(
                                                            'to_holder_name',
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        holder.errors
                                                            .to_holder_name ??
                                                        holderValidation.errors
                                                            .to_holder_name,
                                                    )}
                                                    aria-describedby={
                                                        holder.errors
                                                            .to_holder_name ||
                                                        holderValidation.errors
                                                            .to_holder_name
                                                            ? `cheque-holder-name-error-${item.id}`
                                                            : undefined
                                                    }
                                                />
                                                <InputError
                                                    id={`cheque-holder-name-error-${item.id}`}
                                                    role="alert"
                                                    message={
                                                        holder.errors
                                                            .to_holder_name ??
                                                        holderValidation.errors
                                                            .to_holder_name
                                                    }
                                                />
                                            </label>
                                            <label className="min-w-40 space-y-1">
                                                <span className="sr-only">
                                                    شناسه غیرحساس دارنده
                                                </span>
                                                <input
                                                    id={`cheque-holder-reference-${item.id}`}
                                                    maxLength={120}
                                                    aria-label="شناسه دارنده"
                                                    placeholder="شناسه غیرحساس"
                                                    className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                    value={
                                                        holder.data
                                                            .to_holder_reference
                                                    }
                                                    onChange={(event) => {
                                                        holder.setData(
                                                            'to_holder_reference',
                                                            event.target.value,
                                                        );
                                                        holder.clearErrors(
                                                            'to_holder_reference',
                                                        );
                                                        holderValidation.clearFieldError(
                                                            'to_holder_reference',
                                                        );
                                                    }}
                                                    onBlur={() =>
                                                        holderValidation.validateField(
                                                            'to_holder_reference',
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        holder.errors
                                                            .to_holder_reference ??
                                                        holderValidation.errors
                                                            .to_holder_reference,
                                                    )}
                                                    aria-describedby={
                                                        holder.errors
                                                            .to_holder_reference ||
                                                        holderValidation.errors
                                                            .to_holder_reference
                                                            ? `cheque-holder-reference-error-${item.id}`
                                                            : undefined
                                                    }
                                                />
                                                <InputError
                                                    id={`cheque-holder-reference-error-${item.id}`}
                                                    role="alert"
                                                    message={
                                                        holder.errors
                                                            .to_holder_reference ??
                                                        holderValidation.errors
                                                            .to_holder_reference
                                                    }
                                                />
                                            </label>
                                            {item.direction === 'incoming' && (
                                                <label className="space-y-1">
                                                    <span className="sr-only">
                                                        نوع انتقال
                                                    </span>
                                                    <select
                                                        id={`cheque-holder-transfer-type-${item.id}`}
                                                        aria-label="نوع انتقال"
                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        value={
                                                            holder.data
                                                                .transfer_type
                                                        }
                                                        onChange={(event) => {
                                                            holder.setData(
                                                                'transfer_type',
                                                                event.target
                                                                    .value as
                                                                    | 'endorsement'
                                                                    | 'custody',
                                                            );
                                                            holder.clearErrors(
                                                                'transfer_type',
                                                            );
                                                            holderValidation.clearFieldError(
                                                                'transfer_type',
                                                            );
                                                        }}
                                                        onBlur={() =>
                                                            holderValidation.validateField(
                                                                'transfer_type',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            holder.errors
                                                                .transfer_type ??
                                                            holderValidation
                                                                .errors
                                                                .transfer_type,
                                                        )}
                                                        aria-describedby={
                                                            holder.errors
                                                                .transfer_type ||
                                                            holderValidation
                                                                .errors
                                                                .transfer_type
                                                                ? `cheque-holder-transfer-type-error-${item.id}`
                                                                : undefined
                                                        }
                                                    >
                                                        <option value="endorsement">
                                                            ظهرنویسی
                                                        </option>
                                                        <option value="custody">
                                                            انتقال امانی
                                                        </option>
                                                    </select>
                                                    <InputError
                                                        id={`cheque-holder-transfer-type-error-${item.id}`}
                                                        role="alert"
                                                        message={
                                                            holder.errors
                                                                .transfer_type ??
                                                            holderValidation
                                                                .errors
                                                                .transfer_type
                                                        }
                                                    />
                                                </label>
                                            )}
                                            <label className="min-w-40 space-y-1">
                                                <span className="sr-only">
                                                    یادداشت انتقال
                                                </span>
                                                <input
                                                    id={`cheque-holder-note-${item.id}`}
                                                    maxLength={255}
                                                    aria-label="یادداشت انتقال"
                                                    placeholder="یادداشت اختیاری"
                                                    className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                    value={holder.data.note}
                                                    onChange={(event) => {
                                                        holder.setData(
                                                            'note',
                                                            event.target.value,
                                                        );
                                                        holder.clearErrors(
                                                            'note',
                                                        );
                                                        holderValidation.clearFieldError(
                                                            'note',
                                                        );
                                                    }}
                                                    onBlur={() =>
                                                        holderValidation.validateField(
                                                            'note',
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        holder.errors.note ??
                                                        holderValidation.errors
                                                            .note,
                                                    )}
                                                    aria-describedby={
                                                        holder.errors.note ||
                                                        holderValidation.errors
                                                            .note
                                                            ? `cheque-holder-note-error-${item.id}`
                                                            : undefined
                                                    }
                                                />
                                                <InputError
                                                    id={`cheque-holder-note-error-${item.id}`}
                                                    role="alert"
                                                    message={
                                                        holder.errors.note ??
                                                        holderValidation.errors
                                                            .note
                                                    }
                                                />
                                            </label>
                                            {(Object.keys(holder.errors)
                                                .length > 0 ||
                                                Object.keys(
                                                    holderValidation.errors,
                                                ).length > 0) && (
                                                <p
                                                    role="alert"
                                                    className="w-full text-xs text-destructive"
                                                >
                                                    {translate(
                                                        locale,
                                                        'forms.validation.summary',
                                                    )}
                                                </p>
                                            )}
                                            <button
                                                type="submit"
                                                disabled={holder.processing}
                                                className="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                                            >
                                                ثبت انتقال دارنده
                                            </button>
                                        </form>
                                    )}
                                {props.canManage &&
                                    (item.status === 'registered'
                                        ? item.direction === 'incoming'
                                            ? ['deposited', 'voided']
                                            : ['issued', 'voided']
                                        : item.status === 'deposited' ||
                                            item.status === 'issued'
                                          ? ['returned']
                                          : item.status === 'returned'
                                            ? item.direction === 'incoming'
                                                ? ['deposited', 'voided']
                                                : ['issued', 'voided']
                                            : []
                                    ).map((status) => (
                                        <button
                                            key={status}
                                            type="button"
                                            disabled={
                                                transitioningChequeId !== null
                                            }
                                            aria-busy={
                                                transitioningChequeId ===
                                                item.id
                                            }
                                            onClick={() =>
                                                transition(item, status)
                                            }
                                            className="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                                        >
                                            {translate(
                                                locale,
                                                'cheques.status.' + status,
                                            )}
                                        </button>
                                    ))}
                                {props.canManage &&
                                    ((item.direction === 'incoming' &&
                                        item.status === 'deposited') ||
                                        (item.direction === 'outgoing' &&
                                            item.status === 'issued')) && (
                                        <ChequeSingleSettlementForm
                                            workspaceId={props.workspace.id}
                                            chequeId={item.id}
                                            chequeNumber={item.cheque_number}
                                            direction={item.direction}
                                            chequeAmount={item.amount}
                                            currency={item.currency}
                                            accountCurrency={
                                                props.accounts.find(
                                                    (account) =>
                                                        account.id ===
                                                        item.financial_account_id,
                                                )?.currency ?? item.currency
                                            }
                                            baseCurrency={props.baseCurrency}
                                            locale={locale}
                                            onNotice={setSettlementNotice}
                                        />
                                    )}
                                {props.canManage &&
                                ((item.direction === 'incoming' &&
                                    item.status === 'deposited') ||
                                    (item.direction === 'outgoing' &&
                                        item.status === 'issued')) ? (
                                    <ChequeSettlementAllocationForm
                                        workspaceId={props.workspace.id}
                                        chequeId={item.id}
                                        chequeNumber={item.cheque_number}
                                        direction={item.direction}
                                        chequeAmount={item.amount}
                                        currency={item.currency}
                                        currencyPrecision={
                                            item.currency_precision
                                        }
                                        accountCurrency={
                                            props.accounts.find(
                                                (account) =>
                                                    account.id ===
                                                    item.financial_account_id,
                                            )?.currency ?? item.currency
                                        }
                                        baseCurrency={props.baseCurrency}
                                        locale={locale}
                                        initialDocumentId={
                                            item.direction === 'incoming'
                                                ? item.receivable_id
                                                : item.payable_id
                                        }
                                        documents={(item.direction ===
                                        'incoming'
                                            ? props.allocatableReceivables
                                            : props.allocatablePayables
                                        ).filter(
                                            (document) =>
                                                document.currency.toUpperCase() ===
                                                    item.currency.toUpperCase() &&
                                                document.branch_id ===
                                                    item.branch_id,
                                        )}
                                    />
                                ) : null}
                                {props.canManage &&
                                item.status === 'cleared' ? (
                                    <ReverseChequeSettlementForm
                                        workspaceId={props.workspace.id}
                                        chequeId={item.id}
                                        chequeNumber={item.cheque_number}
                                        locale={locale}
                                    />
                                ) : null}
                            </div>
                        </article>
                    ))}
                </section>

                <nav
                    aria-label="صفحه‌بندی دفتر چک‌ها"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3"
                >
                    <p className="text-xs text-muted-foreground">
                        {props.pagination.total} چک · صفحه{' '}
                        {props.pagination.currentPage} از{' '}
                        {props.pagination.lastPage}
                    </p>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            disabled={props.pagination.currentPage <= 1}
                            onClick={() =>
                                router.get(
                                    '/workspaces/' +
                                        props.workspace.id +
                                        '/cheques',
                                    {
                                        ...props.filters,
                                        per_page: props.pagination.perPage,
                                        page: props.pagination.currentPage - 1,
                                    },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                            className="rounded-md border px-3 py-2 text-sm disabled:opacity-40"
                        >
                            قبلی
                        </button>
                        <button
                            type="button"
                            disabled={
                                props.pagination.currentPage >=
                                props.pagination.lastPage
                            }
                            onClick={() =>
                                router.get(
                                    '/workspaces/' +
                                        props.workspace.id +
                                        '/cheques',
                                    {
                                        ...props.filters,
                                        per_page: props.pagination.perPage,
                                        page: props.pagination.currentPage + 1,
                                    },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                            className="rounded-md border px-3 py-2 text-sm disabled:opacity-40"
                        >
                            بعدی
                        </button>
                    </div>
                </nav>
            </div>
        </>
    );
}

function ReverseChequeSettlementForm({
    workspaceId,
    chequeId,
    chequeNumber,
    locale,
}: {
    workspaceId: number;
    chequeId: number;
    chequeNumber: string;
    locale: string;
}) {
    const form = useForm({ reason: '' });
    const validation = useSmartFormValidation(
        form.data,
        {
            reason: {
                label: translate(locale, 'cheques.field.reversalReason'),
                required: true,
                minLength: 5,
                maxLength: 500,
            },
        },
        locale,
    );
    const formErrors = form.errors as unknown as Record<
        string,
        string | undefined
    >;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .getElementById(
                        `cheque-settlement-reversal-reason-${chequeId}`,
                    )
                    ?.focus();
            });
            return;
        }

        if (
            !window.confirm(
                translate(locale, 'cheques.confirm.reverseSettlement', {
                    cheque: chequeNumber,
                }),
            )
        ) {
            return;
        }

        form.post(
            '/workspaces/' +
                workspaceId +
                '/cheques/' +
                chequeId +
                '/reverse-settlement',
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.settlement.reverse',
                    );
                    form.reset();
                    validation.clearErrors();
                },
                onError: () => {
                    window.requestAnimationFrame(() => {
                        document
                            .getElementById(
                                `cheque-settlement-reversal-reason-${chequeId}`,
                            )
                            ?.focus();
                    });
                },
            },
        );
    }

    return (
        <form
            id={`cheque-settlement-reversal-form-${chequeId}`}
            noValidate
            onSubmit={submit}
            className="flex flex-wrap items-end gap-2 rounded-lg border border-destructive/30 p-2"
        >
            <label className="min-w-48 flex-1 space-y-1">
                <span className="block text-xs text-muted-foreground">
                    {translate(locale, 'cheques.field.reversalReason')}
                </span>
                <input
                    id={`cheque-settlement-reversal-reason-${chequeId}`}
                    required
                    minLength={5}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) => {
                        form.setData('reason', event.target.value);
                        form.clearErrors('reason');
                        validation.clearFieldError('reason');
                    }}
                    onBlur={() => validation.validateField('reason')}
                    aria-invalid={Boolean(
                        form.errors.reason ?? validation.errors.reason,
                    )}
                    aria-describedby={
                        form.errors.reason || validation.errors.reason
                            ? `cheque-settlement-reversal-reason-error-${chequeId}`
                            : undefined
                    }
                    className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                    placeholder="دلیل برگشت بانکی یا اصلاح حسابداری"
                />
                <InputError
                    id={`cheque-settlement-reversal-reason-error-${chequeId}`}
                    role="alert"
                    message={form.errors.reason ?? validation.errors.reason}
                />
                {(Object.keys(form.errors).length > 0 ||
                    Object.keys(validation.errors).length > 0) && (
                    <p role="alert" className="text-xs text-destructive">
                        {translate(locale, 'forms.validation.summary')}
                    </p>
                )}
            </label>
            <button
                type="submit"
                disabled={form.processing}
                className="rounded-md border border-destructive/40 px-3 py-2 text-sm text-destructive disabled:opacity-50"
            >
                {form.processing ? 'در حال برگشت…' : 'برگشت تسویه و سند'}
            </button>
            {formErrors.cheque ? (
                <span className="w-full text-xs text-destructive">
                    {formErrors.cheque}
                </span>
            ) : null}
            {formErrors.payment ? (
                <span className="w-full text-xs text-destructive">
                    {formErrors.payment}
                </span>
            ) : null}
        </form>
    );
}

function ChequeSingleSettlementForm({
    workspaceId,
    chequeId,
    chequeNumber,
    direction,
    chequeAmount,
    currency,
    accountCurrency,
    baseCurrency,
    locale,
    onNotice,
}: {
    workspaceId: number;
    chequeId: number;
    chequeNumber: string;
    direction: 'incoming' | 'outgoing';
    chequeAmount: string;
    currency: string;
    accountCurrency: string;
    baseCurrency: string;
    locale: string;
    onNotice: (message: string) => void;
}) {
    const form = useForm({ account_amount: '', account_exchange_rate: '' });
    const requiresAccountConversion =
        accountCurrency.toUpperCase() !== currency.toUpperCase() &&
        accountCurrency.toUpperCase() !== baseCurrency.toUpperCase();
    const accountPrecision = currencyFractionDigits(accountCurrency);
    const validation = useSmartFormValidation(
        form.data,
        {
            account_amount: {
                label: translate(
                    locale,
                    'financialPayment.field.accountAmount',
                ),
                type: 'number',
                required: requiresAccountConversion,
                min: accountPrecision === 0 ? 1 : 0.0001,
                decimalPlaces: accountPrecision,
            },
            account_exchange_rate: {
                label: translate(
                    locale,
                    'financialPayment.field.accountExchangeRate',
                ),
                type: 'number',
                required: requiresAccountConversion,
                min: 0.0001,
                decimalPlaces: 4,
            },
        },
        locale,
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        if (requiresAccountConversion && !validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#cheque-single-settlement-' +
                            chequeId +
                            ' [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }
        const directionLabel = translate(
            locale,
            direction === 'incoming'
                ? 'cheques.direction.incoming'
                : 'cheques.direction.outgoing',
        );
        if (
            !window.confirm(
                translate(locale, 'cheques.confirm.settle', {
                    direction: directionLabel,
                    cheque: chequeNumber,
                }),
            )
        )
            return;
        form.transform((data) => ({
            ...data,
            account_amount: requiresAccountConversion
                ? data.account_amount
                : null,
            account_exchange_rate: requiresAccountConversion
                ? data.account_exchange_rate
                : null,
        }));
        form.post(
            '/workspaces/' + workspaceId + '/cheques/' + chequeId + '/settle',
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.settlement.record',
                    );
                    form.reset();
                    validation.clearErrors();
                    onNotice(
                        translate(locale, 'cheques.settlement.recorded', {
                            cheque: chequeNumber,
                        }),
                    );
                },
                onError: () => {
                    onNotice(translate(locale, 'cheques.settlement.failed'));
                    window.requestAnimationFrame(() => {
                        document
                            .querySelector<HTMLElement>(
                                '#cheque-single-settlement-' +
                                    chequeId +
                                    ' [aria-invalid="true"]',
                            )
                            ?.focus();
                    });
                },
            },
        );
    }

    const accountAmountError =
        form.errors.account_amount ?? validation.errors.account_amount;
    const accountExchangeRateError =
        form.errors.account_exchange_rate ??
        validation.errors.account_exchange_rate;

    return (
        <form
            id={'cheque-single-settlement-' + chequeId}
            noValidate
            onSubmit={submit}
            className="flex flex-col gap-2 rounded-md border p-3"
        >
            <p className="text-xs text-muted-foreground">
                چک {chequeNumber} · مبلغ {chequeAmount} {currency}
            </p>
            {requiresAccountConversion ? (
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="space-y-1 text-sm">
                        <span>
                            {translate(
                                locale,
                                'financialPayment.field.accountAmount',
                            )}{' '}
                            · {accountCurrency}
                        </span>
                        <MoneyInput
                            id={
                                'cheque-single-settlement-' +
                                chequeId +
                                '-account_amount'
                            }
                            value={form.data.account_amount}
                            onValueChange={(value) => {
                                form.setData('account_amount', value);
                                form.clearErrors('account_amount');
                                validation.clearFieldError('account_amount');
                            }}
                            currency={accountCurrency}
                            maximumFractionDigits={accountPrecision}
                            showTomanEquivalent={false}
                            required
                            min={accountPrecision === 0 ? '1' : '0.0001'}
                            density="compact"
                            aria-invalid={Boolean(accountAmountError)}
                            aria-describedby={
                                accountAmountError
                                    ? 'cheque-single-settlement-' +
                                      chequeId +
                                      '-account_amount-error'
                                    : undefined
                            }
                            onBlur={() =>
                                validation.validateField('account_amount')
                            }
                        />
                        <InputError
                            id={
                                'cheque-single-settlement-' +
                                chequeId +
                                '-account_amount-error'
                            }
                            role="alert"
                            message={accountAmountError}
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>
                            {translate(
                                locale,
                                'financialPayment.field.accountExchangeRate',
                            )}{' '}
                            · {baseCurrency}
                        </span>
                        <input
                            id={
                                'cheque-single-settlement-' +
                                chequeId +
                                '-account_exchange_rate'
                            }
                            value={form.data.account_exchange_rate}
                            onChange={(event) => {
                                form.setData(
                                    'account_exchange_rate',
                                    event.target.value,
                                );
                                form.clearErrors('account_exchange_rate');
                                validation.clearFieldError(
                                    'account_exchange_rate',
                                );
                            }}
                            onBlur={() =>
                                validation.validateField(
                                    'account_exchange_rate',
                                )
                            }
                            inputMode="decimal"
                            required
                            aria-invalid={Boolean(accountExchangeRateError)}
                            aria-describedby={
                                accountExchangeRateError
                                    ? 'cheque-single-settlement-' +
                                      chequeId +
                                      '-account_exchange_rate-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border bg-background px-3"
                        />
                        <InputError
                            id={
                                'cheque-single-settlement-' +
                                chequeId +
                                '-account_exchange_rate-error'
                            }
                            role="alert"
                            message={accountExchangeRateError}
                        />
                    </label>
                </div>
            ) : null}
            <button
                type="submit"
                disabled={form.processing}
                className="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
            >
                {form.processing ? 'در حال ثبت تسویه…' : 'ثبت تسویه در دفترکل'}
            </button>
        </form>
    );
}
function ChequeSettlementAllocationForm({
    workspaceId,
    chequeId,
    chequeNumber,
    direction,
    chequeAmount,
    currency,
    currencyPrecision,
    accountCurrency,
    baseCurrency,
    locale,
    initialDocumentId,
    documents,
}: {
    workspaceId: number;
    chequeId: number;
    chequeNumber: string;
    direction: 'incoming' | 'outgoing';
    chequeAmount: string;
    currency: string;
    currencyPrecision: number;
    accountCurrency: string;
    baseCurrency: string;
    locale: string;
    initialDocumentId: number | null;
    documents: AllocationDocument[];
}) {
    const form = useForm({
        allocations: [
            {
                document_id: initialDocumentId?.toString() ?? '',
                amount: '',
                account_amount: '',
                account_exchange_rate: '',
            },
        ],
    });
    const requiresAccountConversion =
        accountCurrency.toUpperCase() !== currency.toUpperCase() &&
        accountCurrency.toUpperCase() !== baseCurrency.toUpperCase();
    const accountPrecision = currencyFractionDigits(accountCurrency);
    const allocationValues = useMemo(() => {
        const values: Record<string, string> = {};
        form.data.allocations.forEach((allocation, index) => {
            values[`allocations.${index}.document_id`] = allocation.document_id;
            values[`allocations.${index}.amount`] = allocation.amount;
            values[`allocations.${index}.account_amount`] =
                allocation.account_amount;
            values[`allocations.${index}.account_exchange_rate`] =
                allocation.account_exchange_rate;
        });
        return values;
    }, [form.data.allocations]);
    const allocationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, string>> = {};
        form.data.allocations.forEach((_, index) => {
            schema[`allocations.${index}.document_id`] = {
                label: translate(
                    locale,
                    direction === 'incoming'
                        ? 'cheques.field.receivable'
                        : 'cheques.field.payable',
                ),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`allocations.${index}.amount`] = {
                label: translate(locale, 'cheques.field.amount'),
                type: 'number',
                required: true,
                min: currencyPrecision === 0 ? 1 : 0.0001,
                maxIntegerDigits: 16,
                decimalPlaces: currencyPrecision,
            };
            schema[`allocations.${index}.account_amount`] = {
                label: translate(
                    locale,
                    'financialPayment.field.accountAmount',
                ),
                type: 'number',
                required: requiresAccountConversion,
                min: accountPrecision === 0 ? 1 : 0.0001,
                maxIntegerDigits: 16,
                decimalPlaces: accountPrecision,
            };
            schema[`allocations.${index}.account_exchange_rate`] = {
                label: translate(
                    locale,
                    'financialPayment.field.accountExchangeRate',
                ),
                type: 'number',
                required: requiresAccountConversion,
                min: 0.0001,
                maxIntegerDigits: 16,
                decimalPlaces: 4,
            };
        });
        return schema;
    }, [
        accountPrecision,
        currencyPrecision,
        direction,
        form.data.allocations.length,
        locale,
        requiresAccountConversion,
    ]);
    const validation = useSmartFormValidation(
        allocationValues,
        allocationSchema,
        locale,
    );
    const allocationCountValidation = useSmartFormValidation(
        { allocations: form.data.allocations },
        {
            allocations: {
                label: translate(
                    locale,
                    direction === 'incoming'
                        ? 'cheques.field.receivable'
                        : 'cheques.field.payable',
                ),
                required: true,
                minItems: 2,
                maxItems: 20,
            },
        },
        locale,
    );
    const allocationServerErrors = form.errors as Record<
        string,
        string | undefined
    >;

    const selectedIds = form.data.allocations
        .map((allocation) => allocation.document_id.trim())
        .filter(Boolean);

    const scale = 10n ** BigInt(currencyPrecision);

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

        const fraction = (value % scale)
            .toString()
            .padStart(currencyPrecision, '0');
        return whole.toString() + '.' + fraction;
    }

    const chequeUnits = toUnits(chequeAmount) ?? 0n;
    const parsedAmounts = form.data.allocations.map((allocation) =>
        toUnits(allocation.amount),
    );
    const allocationsValid = parsedAmounts.every(
        (amount) => amount !== null && amount > 0n,
    );
    const allocatedUnits = parsedAmounts.reduce<bigint>(
        (total, amount) => total + (amount ?? 0n),
        0n,
    );
    const remainingUnits = chequeUnits - allocatedUnits;
    const documentIdsPresent = form.data.allocations.every((allocation) =>
        /^[1-9][0-9]*$/.test(allocation.document_id.trim()),
    );
    const uniqueDocuments = new Set(selectedIds).size === selectedIds.length;
    const exactAllocation =
        allocationsValid &&
        documentIdsPresent &&
        uniqueDocuments &&
        form.data.allocations.length >= 2 &&
        form.data.allocations.length <= 20 &&
        remainingUnits === 0n;

    const amountStep =
        currencyPrecision === 0
            ? '1'
            : '0.' + '0'.repeat(currencyPrecision - 1) + '1';

    function updateAllocation(
        index: number,
        field:
            | 'document_id'
            | 'amount'
            | 'account_amount'
            | 'account_exchange_rate',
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
        form.clearErrors();
        validation.clearFieldError(
            `allocations.${index}.${field}` as keyof typeof allocationValues,
        );
        allocationCountValidation.clearErrors();
    }

    function focusFirstInvalid(): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(
                    `#cheque-settlement-allocation-form-${chequeId} [aria-invalid="true"]`,
                )
                ?.focus();
        });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        const countIsValid = allocationCountValidation.validate();
        const fieldsAreValid = validation.validate();
        if (!countIsValid || !fieldsAreValid) {
            focusFirstInvalid();
            return;
        }

        if (!uniqueDocuments) {
            form.setError(
                'allocations',
                translate(locale, 'cheques.validation.allocationUnique'),
            );
            focusFirstInvalid();
            return;
        }

        if (!exactAllocation) {
            form.setError(
                'allocations',
                translate(locale, 'cheques.validation.allocationSum'),
            );
            focusFirstInvalid();
            return;
        }

        form.clearErrors('allocations');
        if (
            !window.confirm(
                translate(locale, 'cheques.confirm.settleAllocations', {
                    cheque: chequeNumber,
                    count: form.data.allocations.length,
                    amount: chequeAmount,
                    currency,
                }),
            )
        ) {
            return;
        }

        form.post(
            '/workspaces/' +
                workspaceId +
                '/cheques/' +
                chequeId +
                '/settle-allocations',
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.cheque.settlement.allocate',
                    );
                    form.reset();
                    validation.clearErrors();
                    allocationCountValidation.clearErrors();
                },
                onError: focusFirstInvalid,
            },
        );
    }

    return (
        <details className="w-full rounded-lg border p-3">
            <summary className="cursor-pointer text-sm font-medium">
                تسویه چندسندی · {chequeAmount} {currency}
            </summary>
            <form
                id={`cheque-settlement-allocation-form-${chequeId}`}
                noValidate
                onSubmit={submit}
                className="mt-3 space-y-3"
            >
                <p className="text-xs leading-5 text-muted-foreground">
                    چک {chequeNumber} ·{' '}
                    {direction === 'incoming' ? 'دریافتی' : 'صادره'} · جمع تمام
                    تخصیص‌ها باید دقیقاً {chequeAmount} {currency} باشد. هر سند یک
                    پرداخت و ثبت دفترکل جداگانه دریافت می‌کند. دقت ارز:{' '}
                    {currencyPrecision} رقم اعشار.
                </p>
                <div
                    id={`cheque-settlement-allocation-items-${chequeId}`}
                    role="group"
                    tabIndex={
                        allocationCountValidation.errors.allocations
                            ? -1
                            : undefined
                    }
                    aria-invalid={Boolean(
                        allocationCountValidation.errors.allocations,
                    )}
                    aria-describedby={
                        allocationCountValidation.errors.allocations
                            ? `cheque-settlement-allocation-count-error-${chequeId}`
                            : undefined
                    }
                    className="space-y-2"
                >
                    {form.data.allocations.map((allocation, index) => {
                        const duplicateDocument =
                            allocation.document_id.trim() !== '' &&
                            form.data.allocations.findIndex(
                                (entry) =>
                                    entry.document_id.trim() ===
                                    allocation.document_id.trim(),
                            ) !== index;
                        const documentError =
                            allocationServerErrors[
                                `allocations.${index}.document_id`
                            ] ??
                            validation.errors[
                                `allocations.${index}.document_id`
                            ] ??
                            (duplicateDocument
                                ? translate(
                                      locale,
                                      'cheques.validation.allocationUnique',
                                  )
                                : undefined);
                        const amountError =
                            allocationServerErrors[
                                `allocations.${index}.amount`
                            ] ??
                            validation.errors[`allocations.${index}.amount`];
                        const options = documents.filter(
                            (document) =>
                                document.id.toString() ===
                                    allocation.document_id ||
                                !selectedIds.includes(document.id.toString()),
                        );

                        return (
                            <div
                                key={index}
                                className="grid gap-2 rounded-lg bg-muted/30 p-2 md:grid-cols-2 xl:grid-cols-[minmax(12rem,1fr)_10rem_10rem_10rem_auto]"
                            >
                                <label className="space-y-1">
                                    <span className="block text-xs text-muted-foreground">
                                        {direction === 'incoming'
                                            ? 'سند دریافتنی'
                                            : 'سند پرداختنی'}
                                    </span>
                                    <select
                                        id={`cheque-allocation-document-${chequeId}-${index}`}
                                        required
                                        value={allocation.document_id}
                                        onChange={(event) =>
                                            updateAllocation(
                                                index,
                                                'document_id',
                                                event.target.value,
                                            )
                                        }
                                        onBlur={() =>
                                            validation.validateField(
                                                `allocations.${index}.document_id` as keyof typeof allocationValues,
                                            )
                                        }
                                        aria-invalid={Boolean(documentError)}
                                        aria-describedby={
                                            documentError
                                                ? `cheque-allocation-document-error-${chequeId}-${index}`
                                                : undefined
                                        }
                                        className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                    >
                                        <option value="">انتخاب سند</option>
                                        {options.map((document) => (
                                            <option
                                                key={document.id}
                                                value={document.id}
                                            >
                                                {document.document_number} ·
                                                مانده{' '}
                                                {document.remaining_amount}{' '}
                                                {document.currency}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        id={`cheque-allocation-document-error-${chequeId}-${index}`}
                                        role="alert"
                                        message={documentError}
                                    />
                                </label>
                                <label className="space-y-1">
                                    <span className="block text-xs text-muted-foreground">
                                        مبلغ تخصیص ({currency})
                                    </span>
                                    <input
                                        id={`cheque-allocation-amount-${chequeId}-${index}`}
                                        required
                                        inputMode="decimal"
                                        type="number"
                                        min={
                                            currencyPrecision === 0
                                                ? '1'
                                                : amountStep
                                        }
                                        max="9999999999999999"
                                        step={amountStep}
                                        value={allocation.amount}
                                        onChange={(event) =>
                                            updateAllocation(
                                                index,
                                                'amount',
                                                event.target.value,
                                            )
                                        }
                                        onBlur={() =>
                                            validation.validateField(
                                                `allocations.${index}.amount` as keyof typeof allocationValues,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            amountError ??
                                            form.errors.allocations,
                                        )}
                                        aria-describedby={
                                            amountError
                                                ? `cheque-allocation-amount-error-${chequeId}-${index}`
                                                : form.errors.allocations
                                                  ? `cheque-settlement-allocation-summary-error-${chequeId}`
                                                  : undefined
                                        }
                                        className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                    />
                                    <InputError
                                        id={`cheque-allocation-amount-error-${chequeId}-${index}`}
                                        role="alert"
                                        message={amountError}
                                    />
                                </label>
                                {requiresAccountConversion ? (
                                    <>
                                        <label className="space-y-1">
                                            <span className="block text-xs text-muted-foreground">
                                                {translate(
                                                    locale,
                                                    'financialPayment.field.accountAmount',
                                                )}{' '}
                                                · {accountCurrency}
                                            </span>
                                            <MoneyInput
                                                id={
                                                    'cheque-allocation-account-amount-' +
                                                    chequeId +
                                                    '-' +
                                                    index
                                                }
                                                value={
                                                    allocation.account_amount
                                                }
                                                onValueChange={(value) =>
                                                    updateAllocation(
                                                        index,
                                                        'account_amount',
                                                        value,
                                                    )
                                                }
                                                currency={accountCurrency}
                                                maximumFractionDigits={
                                                    accountPrecision
                                                }
                                                showTomanEquivalent={false}
                                                required
                                                min={
                                                    accountPrecision === 0
                                                        ? '1'
                                                        : '0.0001'
                                                }
                                                density="compact"
                                                aria-invalid={Boolean(
                                                    allocationServerErrors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_amount'
                                                    ] ??
                                                    validation.errors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_amount'
                                                    ],
                                                )}
                                            />
                                            <InputError
                                                id={
                                                    'cheque-allocation-account-amount-error-' +
                                                    chequeId +
                                                    '-' +
                                                    index
                                                }
                                                role="alert"
                                                message={
                                                    allocationServerErrors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_amount'
                                                    ] ??
                                                    validation.errors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_amount'
                                                    ]
                                                }
                                            />
                                        </label>
                                        <label className="space-y-1">
                                            <span className="block text-xs text-muted-foreground">
                                                {translate(
                                                    locale,
                                                    'financialPayment.field.accountExchangeRate',
                                                )}{' '}
                                                · {baseCurrency}
                                            </span>
                                            <input
                                                id={
                                                    'cheque-allocation-account-rate-' +
                                                    chequeId +
                                                    '-' +
                                                    index
                                                }
                                                required
                                                inputMode="decimal"
                                                value={
                                                    allocation.account_exchange_rate
                                                }
                                                onChange={(event) =>
                                                    updateAllocation(
                                                        index,
                                                        'account_exchange_rate',
                                                        event.target.value,
                                                    )
                                                }
                                                onBlur={() =>
                                                    validation.validateField(
                                                        ('allocations.' +
                                                            index +
                                                            '.account_exchange_rate') as keyof typeof allocationValues,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    allocationServerErrors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_exchange_rate'
                                                    ] ??
                                                    validation.errors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_exchange_rate'
                                                    ],
                                                )}
                                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                            />
                                            <InputError
                                                id={
                                                    'cheque-allocation-account-rate-error-' +
                                                    chequeId +
                                                    '-' +
                                                    index
                                                }
                                                role="alert"
                                                message={
                                                    allocationServerErrors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_exchange_rate'
                                                    ] ??
                                                    validation.errors[
                                                        'allocations.' +
                                                            index +
                                                            '.account_exchange_rate'
                                                    ]
                                                }
                                            />
                                        </label>
                                    </>
                                ) : null}
                                {form.data.allocations.length > 1 ? (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            form.setData(
                                                'allocations',
                                                form.data.allocations.filter(
                                                    (_, rowIndex) =>
                                                        rowIndex !== index,
                                                ),
                                            );
                                            form.clearErrors();
                                            validation.clearErrors();
                                            allocationCountValidation.clearErrors();
                                        }}
                                        className="self-end rounded-md border px-3 py-2 text-xs"
                                    >
                                        حذف ردیف
                                    </button>
                                ) : null}
                            </div>
                        );
                    })}
                    {allocationCountValidation.errors.allocations ? (
                        <InputError
                            id={`cheque-settlement-allocation-count-error-${chequeId}`}
                            role="alert"
                            message={
                                allocationCountValidation.errors.allocations
                            }
                        />
                    ) : null}
                </div>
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
                            ? 'جمع تخصیص‌ها با مبلغ چک برابر است.'
                            : 'جمع تخصیص‌ها باید دقیقاً با مبلغ چک برابر شود.'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        disabled={
                            form.data.allocations.length >= 20 ||
                            documents.length <= form.data.allocations.length
                        }
                        onClick={() => {
                            form.setData('allocations', [
                                ...form.data.allocations,
                                {
                                    document_id: '',
                                    amount: '',
                                    account_amount: '',
                                    account_exchange_rate: '',
                                },
                            ]);
                            form.clearErrors();
                            validation.clearErrors();
                            allocationCountValidation.clearErrors();
                        }}
                        className="rounded-md border px-3 py-2 text-xs disabled:opacity-50"
                    >
                        افزودن سند دیگر
                    </button>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="rounded-md bg-primary px-3 py-2 text-xs text-primary-foreground disabled:opacity-50"
                    >
                        {form.processing
                            ? 'در حال تسویه…'
                            : 'تسویه چک با تخصیص‌ها'}
                    </button>
                </div>
                {form.errors.allocations ? (
                    <p
                        id={`cheque-settlement-allocation-summary-error-${chequeId}`}
                        role="alert"
                        className="text-xs text-destructive"
                    >
                        {form.errors.allocations}
                    </p>
                ) : null}
                {(Object.keys(validation.errors).length > 0 ||
                    Object.keys(allocationCountValidation.errors).length > 0 ||
                    Object.entries(form.errors).some(([field]) =>
                        field.startsWith('allocations.'),
                    )) && (
                    <p role="alert" className="text-xs text-destructive">
                        {translate(locale, 'forms.validation.summary')}
                    </p>
                )}
            </form>
        </details>
    );
}
