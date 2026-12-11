import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import '/resources/css/app.css';

const element = document.getElementById('app');

if (!element) {
    throw new Error('The Assistant 2 browser fixture root element is missing.');
}

const params = new URLSearchParams(window.location.search);
const requestedPage = params.get('page') ?? 'recurring';
const featureEnabled = params.get('feature') === 'on';

const recurringPage = {
    component: 'verticals/personal-finance/recurring/index',
    props: {
        workspace: { id: 42, name: 'فضای شخصی آزمایشی', type: 'personal' },
        timezoneDefault: 'Asia/Tehran',
        notifications: [],
        unreadNotificationCount: 0,
        rules: [
            {
                id: 7,
                title: 'اجاره ماهانه',
                type: 'expense',
                amount: '2500000.0000',
                currency: 'IRR',
                cadence: 'monthly',
                startDate: '2026-01-01',
                nextDueDate: '2026-12-01',
                nextDuePreview: '2026-12-01',
                dueTime: '09:00',
                endDate: null,
                timezone: 'Asia/Tehran',
                financialAccountId: 3,
                destinationAccountId: null,
                categoryId: 4,
                description: 'یادآوری آزمایشی',
                status: 'active',
                automaticPostingEnabled: false,
                revision: 1,
                createdAt: '2026-01-01T08:00:00Z',
            },
        ],
        occurrences: [
            {
                id: 9,
                ruleId: 7,
                title: 'اجاره ماهانه',
                type: 'expense',
                amount: '2500000.0000',
                currency: 'IRR',
                dueDate: '2026-11-01',
                dueTime: '09:00',
                status: 'posted',
                revision: 1,
                reviewedAt: '2026-11-01T08:00:00Z',
                note: 'سند دفترکل آزمایشی',
                ledgerEntryId: 88,
                postingStatus: 'posted',
                postingAttempts: 1,
                lastPostingError: null,
                postedAt: '2026-11-01T08:01:00Z',
            },
        ],
        financialAccounts: [
            { id: 3, name: 'حساب شخصی', currency: 'IRR', type: 'bank' },
        ],
        categories: [{ id: 4, name: 'اجاره', type: 'expense' }],
        cadences: ['weekly', 'biweekly', 'monthly', 'yearly'],
        types: ['income', 'expense', 'transfer'],
        automaticPostingEnabled: false,
        automaticPostingFeatureEnabled: featureEnabled,
    },
    url: '/personal-finance/recurring',
    version: null,
};

const bankPage = {
    component: 'workspaces/bank-reconciliation/index',
    props: {
        workspace: { id: 51, name: 'فروشگاه آزمایشی' },
        policy: { timezone: 'Asia/Tehran' },
        canManage: true,
        imports: [],
        accounts: [
            {
                id: 12,
                name: 'حساب بانکی شعبه',
                currency: 'IRR',
                is_active: true,
            },
        ],
        transactions: {
            data: [
                {
                    id: 21,
                    accountId: 12,
                    accountName: 'حساب بانکی شعبه',
                    date: '2026-12-10',
                    amount: '-1500000',
                    currency: 'IRR',
                    currencyPrecision: 0,
                    description: 'خرید مواد اولیه',
                    reference: 'BANK-REF-21',
                    status: 'unmatched',
                    matchedEntryId: null,
                    matchedChequeNumber: null,
                    matchedChequeAllocationCount: null,
                    matchedAllocationCount: 0,
                    reversedAllocations: [],
                    lastIgnoredBy: null,
                    lastIgnoredAt: null,
                    lastIgnoreReason: null,
                    chequeMatchable: false,
                    chequeMatchAmbiguous: false,
                    candidateSuggestions: [
                        {
                            ledgerEntryId: 90,
                            amount: '1650000',
                            difference: '150000',
                            description: 'خرید ثبت‌شده با اختلاف مبلغ',
                            occurredAt: '2026-12-10T08:30:00Z',
                        },
                    ],
                },
            ],
            links: [],
            current_page: 1,
            last_page: 1,
        },
        filters: { account_id: '', status: '' },
        errors: {},
        flash: {},
    },
    url: '/workspaces/51/bank-reconciliation',
    version: null,
};

const payablesPage = {
    component: 'workspaces/financial-payables/index',
    props: {
        workspace: { id: 81, name: 'فروشگاه آزمایشی' },
        canManage: true,
        policy: {
            currency: 'IRR',
            timezone: 'Asia/Tehran',
            currencyPrecision: 0,
            roundingMode: 'half_up',
        },
        payables: [
            {
                id: 301,
                number: 'AP-301',
                sourceType: 'supplier',
                supplier: 'تأمین‌کننده آزمایشی',
                payrollEmployeeCode: null,
                payrollPeriodCode: null,
                purchaseOrderId: 41,
                receiptId: 51,
                issueDate: '2026-12-01',
                dueDate: '2026-12-15',
                currency: 'IRR',
                exchangeRate: '1.0000',
                total: '2500.0000',
                baseTotal: '2500.0000',
                paid: '0.0000',
                credited: '0.0000',
                remaining: '2500.0000',
                status: 'open',
                journalEntryId: 401,
                supplierPartyId: 77,
                branchId: 6,
                payments: [],
                creditAllocations: [],
            },
            {
                id: 302,
                number: 'AP-302',
                sourceType: 'supplier',
                supplier: 'تأمین‌کننده آزمایشی',
                payrollEmployeeCode: null,
                payrollPeriodCode: null,
                purchaseOrderId: 42,
                receiptId: 52,
                issueDate: '2026-12-02',
                dueDate: '2026-12-16',
                currency: 'IRR',
                exchangeRate: '1.0000',
                total: '5000.0000',
                baseTotal: '5000.0000',
                paid: '0.0000',
                credited: '0.0000',
                remaining: '5000.0000',
                status: 'partially_paid',
                journalEntryId: 402,
                supplierPartyId: 77,
                branchId: 6,
                payments: [],
                creditAllocations: [],
            },
            {
                id: 303,
                number: 'AP-303',
                sourceType: 'supplier',
                supplier: 'تأمین‌کننده دیگر',
                payrollEmployeeCode: null,
                payrollPeriodCode: null,
                purchaseOrderId: 43,
                receiptId: 53,
                issueDate: '2026-12-03',
                dueDate: '2026-12-17',
                currency: 'IRR',
                exchangeRate: '1.0000',
                total: '7000.0000',
                baseTotal: '7000.0000',
                paid: '0.0000',
                credited: '0.0000',
                remaining: '7000.0000',
                status: 'open',
                journalEntryId: 403,
                supplierPartyId: 88,
                branchId: 6,
                payments: [],
                creditAllocations: [],
            },
        ],
        settlements: [],
        supplierReturnCredits: [],
        accounts: [
            {
                id: 12,
                name: 'حساب بانکی شعبه',
                currency: 'IRR',
                branch_id: 6,
            },
        ],
        errors: {},
        flash: {},
    },
    url: '/workspaces/81/financial-payables',
    version: null,
};

const page =
    requestedPage === 'bank'
        ? bankPage
        : requestedPage === 'payables'
          ? payablesPage
          : recurringPage;

void createInertiaApp({
    page,
    resolve: async (name) => {
        if (name === 'verticals/personal-finance/recurring/index') {
            return (
                await import('@/pages/verticals/personal-finance/recurring/index')
            ).default;
        }

        if (name === 'workspaces/bank-reconciliation/index') {
            return (
                await import('@/pages/workspaces/bank-reconciliation/index')
            ).default;
        }

        if (name === 'workspaces/financial-payables/index') {
            return (await import('@/pages/workspaces/financial-payables/index'))
                .default;
        }

        throw new Error('Unexpected Assistant 2 fixture page: ' + name);
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
