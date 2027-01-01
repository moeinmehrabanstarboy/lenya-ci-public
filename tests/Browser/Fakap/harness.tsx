import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';

import AppLayout from '@/layouts/app-layout';
import Dashboard from '@/pages/dashboard';
import GrowthPlans from '@/pages/admin/growth/plans/index';

import '/resources/css/app.css';

type WorkspaceOverrides = Record<string, unknown>;

function workspace(overrides: WorkspaceOverrides) {
    return {
        id: 1,
        type: 'business',
        role: 'owner',
        ownerName: null,
        isCollaborative: false,
        workspaceProfileFamily: 'commercial',
        workspaceProfile: null,
        name: 'فضای آزمایشی',
        slug: 'fixture-workspace',
        branches_count: 1,
        active_branches_count: 1,
        isReadOnly: false,
        isArchived: false,
        canRestore: false,
        canViewWorkspaceSettings: false,
        canViewBranches: false,
        canViewMembers: false,
        canViewFinancialAccounts: false,
        canReadOperations: false,
        canWriteOperations: false,
        canReadManufacturing: false,
        canWriteManufacturing: false,
        canReadProjects: false,
        canWriteProjects: false,
        canReadRestaurant: false,
        canWriteRestaurant: false,
        canReadGaming: false,
        canWriteGaming: false,
        canReadHospitality: false,
        canWriteHospitality: false,
        canReadStore: false,
        canAccessStore: false,
        canWriteStore: false,
        canViewReports: false,
        canManageWorkspaceSettings: false,
        canManageBranches: false,
        canManageMembers: false,
        canInviteMembers: false,
        canManageFinancialAccounts: false,
        organization: null,
        ...overrides,
    };
}

const personal = workspace({
    id: 1,
    type: 'personal',
    role: 'owner',
    name: 'فضای شخصی من',
    slug: 'personal-me',
    branches_count: 0,
    active_branches_count: 0,
    canViewFinancialAccounts: true,
});

const gaming = workspace({
    id: 11,
    name: 'گیم‌نت آریا',
    slug: 'gaming-arya',
    organization: { name: 'گیم‌نت آریا', business_type: 'gaming_center' },
    canReadGaming: true,
});

const factory = workspace({
    id: 12,
    name: 'کارخانه سپهر',
    slug: 'factory-sepehr',
    workspaceProfileFamily: 'industrial',
    workspaceProfile: {
        id: 'industrial-manufacturing',
        family: 'industrial',
        name: 'کارخانه',
        name_en: 'Manufacturing',
        icon: 'factory',
        description: 'تولید و ساخت',
        primary_module: 'manufacturing',
        modules: ['operations', 'manufacturing', 'inventory'],
        dashboard_path: '/workspaces/12/manufacturing',
    },
    organization: { name: 'کارخانه سپهر', business_type: null },
    canReadManufacturing: true,
});

const contractor = workspace({
    id: 13,
    name: 'پیمانکاری راه‌ساز',
    slug: 'contractor-rahsaz',
    workspaceProfileFamily: 'contracting',
    workspaceProfile: {
        id: 'contracting-company',
        family: 'contracting',
        name: 'شرکت پیمانکاری',
        name_en: 'Contracting company',
        icon: 'projects',
        description: 'مدیریت پروژه و قرارداد',
        primary_module: 'projects',
        modules: ['operations', 'projects', 'project_accounting'],
        dashboard_path: '/workspaces/13/projects',
    },
    organization: { name: 'پیمانکاری راه‌ساز', business_type: null },
    canReadProjects: true,
});

const shared = workspace({
    id: 14,
    name: 'فروشگاه مشارکتی',
    slug: 'shared-store',
    role: 'member',
    ownerName: 'مالک مجموعه دیگر',
    isCollaborative: true,
    organization: { name: 'فروشگاه مشارکتی', business_type: 'retail' },
    canReadStore: true,
});

const archived = workspace({
    id: 15,
    name: 'فروشگاه بایگانی‌شده',
    slug: 'archived-store',
    isArchived: true,
    active_branches_count: 0,
    branches_count: 2,
    organization: { name: 'فروشگاه بایگانی‌شده', business_type: 'retail' },
});

const workspaces = [personal, gaming, factory, contractor, shared];

const tenancy = {
    currentTenant: { id: 10, name: 'حساب مالک' },
    tenants: [{ id: 10, name: 'حساب مالک' }],
    personalWorkspace: personal,
    workspaces,
    archivedWorkspaces: [archived],
    currentWorkspaceId: personal.id,
    currentWorkspace: {
        id: personal.id,
        name: personal.name,
        type: personal.type,
        isArchived: false,
    },
    pendingOwnershipTransfers: [],
    subscription: {
        status: 'active',
        plan: {
            code: 'growth_3',
            name: 'رشد',
            tagline: 'برای کسب‌وکارهای در حال توسعه',
            level: 2,
        },
        businessWorkspace: {
            mode: 'multi',
            limit: 3,
            used: 3,
            canCreate: false,
        },
    },
};

const planModules = [
    { key: 'operations', label: 'عملیات مشترک' },
    { key: 'store', label: 'فروشگاه' },
    { key: 'gaming', label: 'گیم‌نت' },
    { key: 'manufacturing', label: 'تولید و ساخت' },
    { key: 'inventory', label: 'انبار' },
    { key: 'projects', label: 'مدیریت پروژه' },
    { key: 'finance', label: 'امور مالی' },
];

const plans = [
    {
        id: 21,
        code: 'start',
        name: 'شروع',
        isActive: true,
        isPublished: true,
        businessWorkspaceLimit: 1,
        memberLimit: null,
        branchLimit: null,
        modules: ['operations', 'store', 'finance'],
        activeSubscriptions: 0,
        pendingPayments: 0,
        isProtected: false,
    },
    {
        id: 22,
        code: 'growth_3',
        name: 'رشد',
        isActive: true,
        isPublished: true,
        businessWorkspaceLimit: 3,
        memberLimit: null,
        branchLimit: null,
        modules: ['operations', 'store', 'gaming', 'finance'],
        activeSubscriptions: 4,
        pendingPayments: 0,
        isProtected: true,
    },
    {
        id: 23,
        code: 'professional',
        name: 'حرفه‌ای',
        isActive: true,
        isPublished: true,
        businessWorkspaceLimit: 10,
        memberLimit: null,
        branchLimit: null,
        modules: [
            'operations',
            'store',
            'manufacturing',
            'projects',
            'finance',
        ],
        activeSubscriptions: 0,
        pendingPayments: 0,
        isProtected: false,
    },
    {
        id: 24,
        code: 'enterprise',
        name: 'سازمانی',
        isActive: true,
        isPublished: false,
        businessWorkspaceLimit: null,
        memberLimit: null,
        branchLimit: null,
        modules: ['operations', 'finance'],
        activeSubscriptions: 0,
        pendingPayments: 0,
        isProtected: false,
    },
];

const query = new URLSearchParams(window.location.search);
const selectedPage = query.get('page') ?? 'dashboard';
const isPlans = selectedPage === 'plans';
const componentName = isPlans ? 'admin/growth/plans/index' : 'dashboard';
const componentProps = isPlans
    ? { plans, availableModules: planModules, enterpriseTenants: [], tenancy }
    : { tenancy };

const page = {
    component: componentName,
    props: {
        ...componentProps,
        auth: {
            user: {
                id: 1,
                name: 'کاربر آزمایشی لنیا',
                email: 'fixture@example.test',
                email_verified_at: null,
                created_at: '2025-01-01T00:00:00.000Z',
                updated_at: '2025-01-01T00:00:00.000Z',
            },
        },
        growth: { isPlatformAdmin: true },
        announcements: { unreadCount: 0, recent: [] },
        uxPreferences: {
            contextualHelpDismissed:
                query.get('first-run') === '1' ? [] : ['dashboard'],
        },
        sidebarOpen: true,
        errors: {},
    },
    url: isPlans ? '/admin/growth/plans' : '/dashboard',
    version: null,
};

Object.assign(window, { __LENYA_FAKAP_INITIAL_PAGE__: page });

function DashboardFixture(props: ComponentProps<typeof Dashboard>) {
    return (
        <>
            <Link
                href="/dashboard?spa-shell-test=1"
                data-testid="spa-navigation-probe"
            >
                آزمون جابه‌جایی SPA
            </Link>
            <Dashboard {...props} />
        </>
    );
}

const root = document.getElementById('app');

if (!root) {
    throw new Error('The Fakap browser fixture root element is missing.');
}

void createInertiaApp({
    page,
    layout: (name) => (name === 'admin/growth/plans/index' ? null : AppLayout),
    resolve: async (name) => {
        if (name === 'dashboard') return DashboardFixture;
        if (name === 'admin/growth/plans/index') return GrowthPlans;
        throw new Error('Unexpected Fakap fixture page: ' + name);
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
