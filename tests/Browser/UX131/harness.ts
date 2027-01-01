import { createInertiaApp } from '@inertiajs/react';
import {
    Component,
    createElement,
    type ComponentType,
    type ReactNode,
} from 'react';
import { createRoot } from 'react-dom/client';

import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { AssistantShell } from '@/components/ai/assistant-host';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicArticleLayout from '@/layouts/public-article-layout';
import DocsLayout from '@/layouts/docs-layout';
import SettingsLayout from '@/layouts/settings/layout';

import '/resources/css/app.css';

type PageFixture = {
    component: string;
    props: Record<string, unknown>;
    inference: string;
};

type FixtureDocument = {
    schema_version: number;
    scope_page_count: number;
    pages: Record<string, PageFixture>;
};

type RenderStatus = {
    status: 'loading' | 'ready' | 'error';
    pagePath: string;
    message?: string;
};

type Ux131Window = Window & {
    __lenyaUx131RenderStatus?: RenderStatus;
    __lenyaUx131SetPresentation?: (
        direction: 'rtl' | 'ltr',
        theme: 'light' | 'dark',
    ) => Promise<void>;
};

type BoundaryProps = {
    children: ReactNode;
    pagePath: string;
};

type BoundaryState = {
    error: string | null;
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function mergeFixtureValue(baseValue: unknown, override: unknown): unknown {
    if (isRecord(baseValue) && isRecord(override)) {
        return mergeFixtureProps(baseValue, override);
    }

    if (Array.isArray(baseValue) && Array.isArray(override)) {
        if (override.length === 0) return baseValue;
        if (baseValue.length === 0) return override;

        return override.map((value, index) =>
            index < baseValue.length
                ? mergeFixtureValue(baseValue[index], value)
                : value,
        );
    }

    if (override === null || override === undefined) {
        return baseValue ?? override;
    }

    if (
        baseValue !== undefined &&
        baseValue !== null &&
        typeof baseValue !== typeof override
    ) {
        return override;
    }

    return override;
}

function mergeFixtureProps(
    base: Record<string, unknown>,
    overrides: Record<string, unknown>,
): Record<string, unknown> {
    const merged = { ...base };

    for (const [key, override] of Object.entries(overrides)) {
        merged[key] = mergeFixtureValue(merged[key], override);
    }

    return merged;
}

const qaUser = {
    id: 131131,
    name: 'Lenya UX131 Browser QA',
    email: 'ux131-browser@example.test',
    email_verified_at: '2026-12-29T12:00:00.000Z',
    activity_timezone: 'Asia/Tehran',
};

const qaTenant = {
    id: 131,
    name: 'سازمان آزمایشی پذیرش UX',
};

const qaBranch = {
    id: 131,
    name: 'شعبه آزمایشی',
    code: 'QA-131',
    is_main: true,
    isMain: true,
    status: 'active',
    is_active: true,
    isActive: true,
    timezone: 'Asia/Tehran',
    currency: 'IRR',
};

const qaAccount = {
    id: 131,
    name: 'حساب آزمایشی پذیرش',
    type: 'cash',
    currency: 'IRR',
    branch_id: 131,
    branchId: 131,
    is_active: true,
};

const qaWorkspace = {
    id: 131,
    tenant_id: 131,
    tenantId: 131,
    type: 'business',
    role: 'owner',
    name: 'فضای کاری آزمایشی پذیرش',
    slug: 'ux131-acceptance',
    currency: 'IRR',
    timezone: 'Asia/Tehran',
    workspaceProfileFamily: 'commercial',
    workspaceProfile: {
        id: 'commercial.retail',
        family: 'commercial',
        modules: [
            'branches',
            'members',
            'finance',
            'operations',
            'store',
            'reports',
            'payroll',
            'projects',
        ],
    },
    organization: {
        name: 'سازمان آزمایشی پذیرش UX',
        business_type: 'retail',
        industry_type: 'retail',
        contracting_type: null,
    },
    branches_count: 1,
    active_branches_count: 1,
    isArchived: false,
    isReadOnly: false,
    canRestore: false,
    canViewWorkspaceSettings: true,
    canViewBranches: true,
    canViewMembers: true,
    canViewFinancialAccounts: true,
    canManageWorkspaceSettings: true,
    canManageBranches: true,
    canManageMembers: true,
    canInviteMembers: true,
    canManageFinancialAccounts: true,
    canReadOperations: true,
    canUseWorkspaceWideOperations: true,
    canWriteOperations: true,
    canReadManufacturing: true,
    canWriteManufacturing: true,
    canReadProjects: true,
    canWriteProjects: true,
    canReadRestaurant: true,
    canWriteRestaurant: true,
    canReadStore: true,
    canAccessStore: true,
    canWriteStore: true,
    canReadGaming: true,
    canWriteGaming: true,
    canReadHospitality: true,
    canWriteHospitality: true,
    canReadPayroll: true,
    canViewPayrollCompensation: true,
    canManagePayroll: true,
    canReadLoyalty: true,
    canReadRental: true,
    canWriteRental: true,
    canViewReports: true,
    defaultBranchId: 131,
};

const qaPersonalWorkspace = {
    ...qaWorkspace,
    id: 130,
    type: 'personal',
    name: 'فضای شخصی آزمایشی',
    organization: {
        name: 'فضای شخصی آزمایشی',
        business_type: 'personal',
        industry_type: 'personal',
        contracting_type: null,
    },
};

const qaArchivedWorkspace = {
    ...qaWorkspace,
    id: 129,
    name: 'فضای بایگانی‌شده آزمایشی',
    isArchived: true,
    canRestore: true,
    organization: {
        name: 'سازمان بایگانی‌شده آزمایشی',
        business_type: 'retail',
        industry_type: 'retail',
        contracting_type: null,
    },
};

const qaCollection = {
    data: [
        {
            id: 131,
            name: 'داده آزمایشی پذیرش',
            code: 'QA-131',
            sku: 'QA-131',
            status: 'active',
            is_active: true,
            quantity: '1',
            unit: 'عدد',
            amount: '1000',
            currency: 'IRR',
            branch_id: 131,
            created_at: '2026-12-29T12:00:00.000Z',
            updated_at: '2026-12-29T12:00:00.000Z',
        },
    ],
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 1,
    from: 1,
    to: 1,
    links: [],
};

const browserWindow = window as Ux131Window;
const searchParams = new URLSearchParams(window.location.search);
const pagePath = searchParams.get('page') ?? '';
const requestedUrl = searchParams.get('url') ?? '';
const direction = searchParams.get('dir') === 'ltr' ? 'ltr' : 'rtl';
const theme = searchParams.get('theme') === 'dark' ? 'dark' : 'light';

class PageRenderBoundary extends Component<BoundaryProps, BoundaryState> {
    state: BoundaryState = { error: null };

    static getDerivedStateFromError(error: Error): BoundaryState {
        return { error: error.message };
    }

    componentDidCatch(error: Error): void {
        browserWindow.__lenyaUx131RenderStatus = {
            status: 'error',
            pagePath: this.props.pagePath,
            message: error.stack ?? error.message,
        };
    }

    render(): ReactNode {
        if (this.state.error) {
            return createElement(
                'div',
                { role: 'alert', 'data-ux131-render-error': '' },
                this.state.error,
            );
        }

        return this.props.children;
    }
}

browserWindow.__lenyaUx131RenderStatus = {
    status: 'loading',
    pagePath,
};

document.documentElement.lang = direction === 'rtl' ? 'fa' : 'en';
document.documentElement.dir = direction;
document.documentElement.classList.toggle('dark', theme === 'dark');
document.documentElement.dataset.lenyaPalette = 'default';
document.body.classList.add('font-sans', 'antialiased');

function layoutForPage(name: string) {
    switch (true) {
        case name === 'welcome':
            return null;
        case name === 'ai/index':
            return null;
        case name.startsWith('auth/'):
            return AuthLayout;
        case name.startsWith('articles/'):
            return PublicArticleLayout;
        case name.startsWith('docs/'):
            return DocsLayout;
        case name.startsWith('settings/'):
            return [AppLayout, SettingsLayout, AssistantShell];
        default:
            return [AppLayout, AssistantShell];
    }
}

const sharedFixtureProps: Record<string, unknown> = {
    auth: { user: qaUser },
    user: qaUser,
    errors: {},
    flash: { success: '', error: '' },
    locale: 'fa',
    direction: 'rtl',
    userActivityTimezone: 'Asia/Tehran',
    timezone: 'Asia/Tehran',
    workspace: qaWorkspace,
    branch: qaBranch,
    branches: [qaBranch],
    financialAccounts: [qaAccount],
    accounts: [qaAccount],
    financialAccount: qaAccount,
    policy: {
        currency: 'IRR',
        timezone: 'Asia/Tehran',
        currencyPrecision: 0,
        roundingMode: 'half_up',
    },
    currency: 'IRR',
    currencyPrecision: 0,
    today: '2026-12-29',
    asOf: '2026-12-29',
    filters: {
        search: '',
        q: '',
        stage: '',
        status: '',
        account_id: '',
        per_page: 15,
    },
    records: {
        products: qaCollection,
        balances: qaCollection,
        orders: qaCollection,
        parties: qaCollection,
        customers: qaCollection,
        suppliers: qaCollection,
        purchases: qaCollection,
        sales: qaCollection,
        inventory: qaCollection,
        warehouses: qaCollection,
        payments: qaCollection,
        transactions: qaCollection,
        transfers: qaCollection,
    },
    tenancy: {
        currentTenant: qaTenant,
        isTenantOwner: true,
        tenants: [qaTenant],
        personalWorkspace: qaPersonalWorkspace,
        workspaces: [qaWorkspace],
        availableWorkspaces: [
            {
                ...qaWorkspace,
                tenantName: qaTenant.name,
            },
        ],
        archivedWorkspaces: [qaArchivedWorkspace],
        currentWorkspaceId: 131,
        currentWorkspace: {
            id: 131,
            name: qaWorkspace.name,
            type: 'business',
            isArchived: false,
        },
        pendingOwnershipTransfers: [],
        subscription: {
            id: 131,
            status: 'active',
            isEffective: true,
            plan: {
                code: 'ux131_qa',
                name: 'آزمایشی',
                tagline: 'داده مصنوعی مرورگر',
                level: 1,
            },
            businessWorkspace: {
                mode: 'multi',
                limit: null,
                used: 1,
                canCreate: true,
            },
            features: {},
            quotas: {},
        },
    },
    growth: {
        isPlatformAdmin: true,
    },
    announcements: {
        unreadCount: 0,
        recent: [],
    },
    uxPreferences: {
        palette: 'default',
        contextualHelpDismissed: [],
        navigation: {
            pinned: [],
            recent: [],
            usage: {},
        },
        onboardingChecklist: {
            profile: 'completed',
            appearance: 'completed',
            workspace: 'completed',
            learning: 'completed',
        },
    },
    permissions: {
        canRequest: true,
        canManage: true,
        canView: true,
    },
    canManage: true,
    canCreate: true,
    canPay: true,
    canSettle: true,
    canViewFinancials: true,
    canManageFinancials: true,
    canManageInventory: true,
    canManageConfiguration: true,
    canManageRoles: true,
    canViewReports: true,
    canViewPayroll: true,
    canViewPayrollCompensation: true,
    canManagePayroll: true,
    canReadOperations: true,
    canWriteOperations: true,
    canReadManufacturing: true,
    canWriteManufacturing: true,
    canReadProjects: true,
    canWriteProjects: true,
    canReadRestaurant: true,
    canWriteRestaurant: true,
    canReadStore: true,
    canWriteStore: true,
    canReadGaming: true,
    canWriteGaming: true,
    canReadHospitality: true,
    canWriteHospitality: true,
};

async function mountPage(): Promise<void> {
    if (
        !pagePath.startsWith('resources/js/pages/') ||
        !pagePath.endsWith('.tsx')
    ) {
        throw new Error(
            'The requested UX131 page path is outside the inventory.',
        );
    }

    const fixtureResponse = await fetch(
        '/tests/Browser/UX131/page-props.generated.json',
        { cache: 'no-store' },
    );

    if (!fixtureResponse.ok) {
        throw new Error(
            'The generated TypeScript page fixtures are unavailable: ' +
                fixtureResponse.status,
        );
    }

    const fixtureDocument = (await fixtureResponse.json()) as FixtureDocument;

    if (fixtureDocument.scope_page_count !== 131) {
        throw new Error(
            'The fixture document does not contain the exact 131-page scope.',
        );
    }

    const pageFixture = fixtureDocument.pages[pagePath];

    if (!pageFixture) {
        throw new Error('No typed page fixture exists for ' + pagePath);
    }

    const modulePath = '/' + pagePath;
    const pageModuleLoader = import.meta.glob<{ default?: unknown }>(
        '/resources/js/pages/**/*.tsx',
    )[modulePath];

    if (!pageModuleLoader) {
        throw new Error('The Vite page module was not found: ' + modulePath);
    }

    const pageModule = await pageModuleLoader();

    if (pageModule.default === undefined || pageModule.default === null) {
        throw new Error(
            'The page module has no default React export: ' + pagePath,
        );
    }

    const rootElement = document.getElementById('app');

    if (!rootElement) {
        throw new Error('The UX131 page mount element is missing.');
    }

    const componentName = pageFixture.component;
    const fixtureProps = mergeFixtureProps(
        sharedFixtureProps,
        pageFixture.props,
    );
    fixtureProps.locale = direction === 'rtl' ? 'fa' : 'en';
    fixtureProps.direction = direction;
    const page = {
        component: componentName,
        props: fixtureProps,
        url: requestedUrl || '/__ux131_fixture/' + componentName,
        version: null,
    };

    await createInertiaApp({
        page,
        resolve: async (name) => {
            if (name !== componentName) {
                throw new Error(
                    'Unexpected Inertia fixture component: ' + name,
                );
            }

            return pageModule.default as never;
        },
        layout: layoutForPage,
        progress: false,
        strictMode: true,
        withApp(app) {
            return createElement(
                TooltipProvider,
                { delayDuration: 0 },
                app,
                createElement(Toaster),
            );
        },
        setup({ el, App, props }) {
            const root = createRoot(el);

            const renderPresentation = async (
                nextDirection: 'rtl' | 'ltr',
                nextTheme: 'light' | 'dark',
            ): Promise<void> => {
                const nextLocale = nextDirection === 'rtl' ? 'fa' : 'en';

                document.documentElement.lang = nextLocale;
                document.documentElement.dir = nextDirection;
                document.documentElement.classList.toggle(
                    'dark',
                    nextTheme === 'dark',
                );
                document.documentElement.dataset.lenyaPalette = 'default';

                browserWindow.__lenyaUx131RenderStatus = {
                    status: 'loading',
                    pagePath,
                };

                const nextPage = {
                    ...page,
                    props: {
                        ...page.props,
                        locale: nextLocale,
                        direction: nextDirection,
                    },
                };
                const nextAppProps = {
                    ...(props as Record<string, unknown>),
                    initialPage: nextPage,
                };

                root.render(
                    createElement(
                        PageRenderBoundary,
                        { pagePath },
                        createElement(
                            App as ComponentType<Record<string, unknown>>,
                            {
                                ...nextAppProps,
                                key: nextDirection + '-' + nextTheme,
                            },
                        ),
                    ),
                );

                await new Promise<void>((resolve) => {
                    requestAnimationFrame(() => {
                        requestAnimationFrame(() => {
                            const status =
                                browserWindow.__lenyaUx131RenderStatus;

                            if (status?.status === 'loading') {
                                browserWindow.__lenyaUx131RenderStatus = {
                                    status: 'ready',
                                    pagePath,
                                };
                            }

                            resolve();
                        });
                    });
                });
            };

            browserWindow.__lenyaUx131SetPresentation = renderPresentation;
            void renderPresentation(direction, theme);
        },
    });
}

void mountPage().catch((error: unknown) => {
    const message =
        error instanceof Error ? (error.stack ?? error.message) : String(error);

    browserWindow.__lenyaUx131RenderStatus = {
        status: 'error',
        pagePath,
        message,
    };

    const rootElement = document.getElementById('app');

    if (rootElement) {
        const alert = document.createElement('div');
        alert.setAttribute('role', 'alert');
        alert.setAttribute('data-ux131-render-error', '');
        alert.textContent = message;
        rootElement.replaceChildren(alert);
    }
});
