const CONTEXTUAL_GUIDE_ARTICLES: readonly {
    pattern: RegExp;
    slug: string;
}[] = [
    { pattern: /^\/features(?:\/|$)/, slug: 'start-with-lenya' },
    { pattern: /^\/personal-account(?:\/|$)/, slug: 'account-profile' },
    {
        pattern:
            /^\/settings\/(?:profile|avatar|privacy|security|password|sessions)(?:\/|$)/,
        slug: 'account-profile',
    },
    {
        pattern: /^\/settings\/notifications(?:\/|$)/,
        slug: 'notifications-and-activity',
    },
    { pattern: /^\/settings\/feedback(?:\/|$)/, slug: 'troubleshooting' },
    { pattern: /^\/search(?:\/|$)/, slug: 'dashboard-and-workspaces' },
    { pattern: /^\/(?:pricing)(?:\/|$)/, slug: 'plans-and-subscriptions' },
    { pattern: /^\/docs(?:\/|$)/, slug: 'getting-started' },
    {
        pattern: /^\/(?:plans|subscription)(?:\/|$)/,
        slug: 'plans-and-subscriptions',
    },
    { pattern: /^\/missions(?:\/|$)/, slug: 'missions-and-rewards' },
    { pattern: /^\/club\/flame(?:\/|$)/, slug: 'flame-assistant' },
    { pattern: /^\/club\/games(?:\/|$)/, slug: 'missions-and-rewards' },
    { pattern: /^\/rewards(?:\/|$)/, slug: 'missions-and-rewards' },
    { pattern: /^\/club(?:\/|$)/, slug: 'start-with-lenya' },
    { pattern: /^\/admin(?:\/|$)/, slug: 'platform-growth-management' },
    { pattern: /^\/personal-finance(?:\/|$)/, slug: 'personal-finance' },
    { pattern: /^\/(?:ai|assistant)(?:\/|$)/, slug: 'flame-assistant' },
    {
        pattern:
            /^\/workspaces\/[^/]+(?:\/branches\/[^/]+)?\/restaurant(?:\/|$)/,
        slug: 'restaurant-operations',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+(?:\/branches\/[^/]+)?\/hospitality(?:\/(?!reservations\/new(?:\/|$))|$)/,
        slug: 'hospitality-operations',
    },
    {
        pattern: /^\/workspaces\/[^/]+(?:\/branches\/[^/]+)?\/gaming(?:\/|$)/,
        slug: 'gaming-center-operations',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/loyalty(?:\/|$)/,
        slug: 'loyalty-and-growth',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/manufacturing(?:\/|$)/,
        slug: 'manufacturing-and-production',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/projects(?:\/|$)/,
        slug: 'project-accounting',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store-catalog(?:\/|$)/,
        slug: 'store-catalog-and-inventory',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store(?:\/|$)/,
        slug: 'store-purchasing-and-sales',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/payroll(?:\/|$)/,
        slug: 'payroll-and-workforce',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations(?:\/|$)/,
        slug: 'business-operations',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/(?:financial-accounts|financial-payables|financial-receivables|cheques|tax-invoices|ledger|budgets|financial-categories|cost-centers|financial-reports)(?:\/|$)/,
        slug: 'advanced-finance',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/(?:members|roles|permissions|invitations)(?:\/|$)/,
        slug: 'members-and-access',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/(?:settings|organization|branding|branches|industry-pack)(?:\/|$)/,
        slug: 'workspaces-and-branches',
    },
    {
        pattern:
            /^\/(?:invitations|workspace-ownership-transfers|workspace\/switch|tenant\/switch)(?:\/|$)/,
        slug: 'workspaces-and-branches',
    },
    {
        pattern: /^\/dashboard\/activity(?:\/|$)/,
        slug: 'notifications-and-activity',
    },
    {
        pattern: /^\/announcements(?:\/|$)/,
        slug: 'announcements',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branch-reports$/,
        slug: 'financial-reports-and-data',
    },
    {
        pattern: /^\/branches\/[^/]+\/members(?:\/[^/]+)?$/,
        slug: 'members-and-access',
    },
    {
        pattern: /^\/branches\/[^/]+\/transfers(?:\/[^/]+)?$/,
        slug: 'workspaces-and-branches',
    },
    { pattern: /^\/tenant\/members(?:\/|$)/, slug: 'members-and-access' },
    { pattern: /^\/workspaces(?:\/|$)/, slug: 'workspaces-and-branches' },
];

export function resolveContextualArticle(url: string): string | null {
    const path = url.split(/[?#]/, 1)[0].replace(/\/+$/, '') || '/';

    return (
        CONTEXTUAL_GUIDE_ARTICLES.find(({ pattern }) => pattern.test(path))
            ?.slug ?? null
    );
}

const CONTEXTUAL_SPOTLIGHT_ROUTES: readonly {
    pattern: RegExp;
    targets: readonly string[];
}[] = [
    {
        pattern: /^\/admin\/growth$/,
        targets: [
            'admin-growth-overview',
            'admin-growth-kpis',
            'admin-growth-trends',
        ],
    },
    {
        pattern: /^\/admin\/growth\/leads$/,
        targets: [
            'admin-leads-overview',
            'admin-leads-filters',
            'admin-leads-results',
        ],
    },
    {
        pattern: /^\/admin\/growth\/plans$/,
        targets: [
            'admin-growth-plans-overview',
            'admin-growth-plans-list',
            'admin-growth-plans-storage',
        ],
    },
    {
        pattern: /^\/admin\/growth\/campaigns$/,
        targets: [
            'admin-growth-campaigns-overview',
            'admin-growth-campaigns-create',
            'admin-growth-campaigns-list',
        ],
    },
    {
        pattern: /^\/admin\/growth\/content$/,
        targets: [
            'admin-growth-content-overview',
            'admin-growth-content-pages',
            'admin-growth-content-edit',
        ],
    },
    {
        pattern: /^\/admin\/growth\/industries$/,
        targets: [
            'admin-growth-industries-overview',
            'admin-growth-industries-list',
            'admin-growth-industries-edit',
        ],
    },
    {
        pattern: /^\/admin\/growth\/experiments$/,
        targets: [
            'admin-growth-experiments-overview',
            'admin-growth-experiments-create',
            'admin-growth-experiments-list',
        ],
    },
    {
        pattern: /^\/admin\/growth\/demos$/,
        targets: [
            'admin-growth-demos-overview',
            'admin-growth-demos-scenarios',
            'admin-growth-demos-history',
        ],
    },
    {
        pattern: /^\/admin\/growth\/agent$/,
        targets: [
            'admin-growth-agent-overview',
            'admin-growth-agent-data',
            'admin-growth-agent-prompt',
        ],
    },
    {
        pattern: /^\/admin\/growth\/media$/,
        targets: [
            'admin-growth-media-overview',
            'admin-growth-media-upload',
            'admin-growth-media-library',
        ],
    },
    {
        pattern: /^\/personal-finance$/,
        targets: ['finance-overview'],
    },
    {
        pattern: /^\/personal-finance\/accounts$/,
        targets: [
            'finance-accounts-overview',
            'finance-accounts-create',
            'finance-accounts-list',
        ],
    },
    {
        pattern: /^\/personal-finance\/transactions$/,
        targets: [
            'finance-transactions-create',
            'finance-transactions',
            'finance-transactions-results',
        ],
    },
    {
        pattern: /^\/personal-finance\/reports$/,
        targets: [
            'finance-reports',
            'finance-reports-results',
            'finance-reports-export',
        ],
    },
    {
        pattern: /^\/personal-finance\/budgets$/,
        targets: [
            'finance-budgets-overview',
            'finance-budgets-create',
            'finance-budgets-list',
        ],
    },
    {
        pattern: /^\/personal-finance\/goals$/,
        targets: [
            'finance-goals-overview',
            'finance-goals-create',
            'finance-goals-list',
        ],
    },
    {
        pattern: /^\/personal-finance\/recurring$/,
        targets: [
            'finance-recurring-overview',
            'finance-recurring-create',
            'finance-recurring-list',
        ],
    },
    {
        pattern: /^\/personal-finance\/calendar$/,
        targets: ['finance-calendar-month', 'finance-calendar-events'],
    },
    {
        pattern: /^\/announcements(?:\/|$)/,
        targets: ['announcements-overview', 'announcements-inbox'],
    },
    {
        pattern: /^\/settings\/notifications(?:\/|$)/,
        targets: [
            'notification-settings-overview',
            'notification-settings-options',
        ],
    },
    {
        pattern: /^\/workspaces$/,
        targets: ['workspace-overview', 'workspace-actions', 'workspace-list'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/members$/,
        targets: [
            'workspace-overview',
            'workspace-invitations',
            'workspace-members',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/settings$/,
        targets: [
            'workspace-settings-overview',
            'workspace-settings-copy-link',
            'workspace-settings-rename',
            'workspace-settings-save',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/organization$/,
        targets: [
            'workspace-organization-overview',
            'organization-identity',
            'organization-contact',
            'organization-address',
            'organization-local-settings',
            'organization-status',
            'organization-review',
            'organization-save',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branding$/,
        targets: [
            'workspace-branding-overview',
            'workspace-branding-profile',
            'workspace-branding-assets',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/industry-pack$/,
        targets: [
            'industry-pack-overview',
            'industry-pack-status',
            'industry-pack-integrations',
            'industry-pack-role-permissions',
            'industry-pack-history',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/projects$/,
        targets: ['project-directory-overview', 'project-directory-list'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/projects\/\d+$/,
        targets: ['project-overview', 'project-wbs', 'project-progress'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations$/,
        targets: [
            'operations-overview-overview',
            'operations-overview-metrics',
            'operations-overview-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/procurement$/,
        targets: [
            'procurement-overview',
            'procurement-create',
            'procurement-request-form',
            'procurement-requests',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/parties$/,
        targets: [
            'operations-parties-overview',
            'operations-parties-navigation',
            'operations-parties-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/catalog$/,
        targets: [
            'operations-catalog-overview',
            'operations-catalog-navigation',
            'operations-catalog-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/inventory$/,
        targets: [
            'operations-inventory-overview',
            'operations-inventory-navigation',
            'operations-inventory-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/purchasing$/,
        targets: [
            'operations-purchasing-overview',
            'purchasing-order-draft',
            'purchasing-receive',
            'purchasing-orders',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/sales$/,
        targets: [
            'operations-sales-overview',
            'operations-sales-navigation',
            'operations-sales-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/cash-register$/,
        targets: [
            'operations-cash-register-overview',
            'cash-register-open-shift',
            'cash-register-movement',
            'cash-register-shifts',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations\/pos$/,
        targets: [
            'operations-pos-overview',
            'pos-sale-draft',
            'pos-finalization-account',
            'pos-finalization',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/manufacturing$/,
        targets: [
            'manufacturing-overview',
            'manufacturing-schedule',
            'manufacturing-navigation',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/manufacturing\/orders\/\d+$/,
        targets: [
            'manufacturing-order-overview',
            'manufacturing-order-progress',
            'manufacturing-order-schedule',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/purchase-payments$/,
        targets: [
            'purchase-payments-overview',
            'purchase-payments-orders',
            'purchase-payments-entry',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/reports$/,
        targets: [
            'store-reports-overview',
            'store-reports-filters',
            'store-reports-results',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/reports$/,
        targets: [
            'restaurant-reports-overview',
            'restaurant-reports-filters',
            'restaurant-reports-results',
        ],
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/(?:check-in|rates|rooms|room-types)$/,
        targets: [
            'hospitality-overview',
            'hospitality-metrics',
            'hospitality-navigation',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/reports$/,
        targets: [
            'hospitality-reports-overview',
            'hospitality-reports-filters',
            'hospitality-reports-results',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/reports$/,
        targets: [
            'gaming-reports-overview',
            'gaming-reports-filters',
            'gaming-reports-results',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store$/,
        targets: ['store-overview', 'store-metrics', 'store-sections'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/products$/,
        targets: [
            'operations-catalog-overview',
            'operations-catalog-navigation',
            'operations-catalog-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/inventory$/,
        targets: [
            'operations-inventory-overview',
            'operations-inventory-navigation',
            'operations-inventory-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/purchases$/,
        targets: [
            'operations-purchasing-overview',
            'operations-purchasing-navigation',
            'operations-purchasing-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/sales$/,
        targets: [
            'operations-pos-overview',
            'operations-pos-navigation',
            'operations-pos-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/returns$/,
        targets: [
            'operations-sales-overview',
            'operations-sales-navigation',
            'operations-sales-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/orders$/,
        targets: [
            'operations-sales-overview',
            'operations-sales-navigation',
            'operations-sales-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/customers$/,
        targets: [
            'operations-parties-overview',
            'operations-parties-navigation',
            'operations-parties-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store\/suppliers$/,
        targets: [
            'operations-parties-overview',
            'operations-parties-navigation',
            'operations-parties-primary-task',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/menu$/,
        targets: [
            'restaurant-overview',
            'restaurant-metrics',
            'restaurant-menu-content',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/floor$/,
        targets: [
            'restaurant-overview',
            'restaurant-metrics',
            'restaurant-floor-workspace',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/billing$/,
        targets: [
            'restaurant-overview',
            'restaurant-metrics',
            'restaurant-billing-queue',
        ],
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/reservations\/new$/,
        targets: [
            'hospitality-reservation-wizard-overview',
            'hospitality-reservation-wizard-steps',
            'hospitality-reservation-wizard-current-step',
        ],
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/reservations$/,
        targets: [
            'hospitality-overview',
            'hospitality-metrics',
            'hospitality-reservations-records',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/folio$/,
        targets: [
            'hospitality-overview',
            'hospitality-metrics',
            'hospitality-folio-stays',
        ],
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/housekeeping$/,
        targets: [
            'hospitality-overview',
            'hospitality-metrics',
            'hospitality-housekeeping-queue',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/tariffs$/,
        targets: [
            'gaming-overview',
            'gaming-metrics',
            'gaming-tariffs-configuration',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/stations$/,
        targets: [
            'gaming-overview',
            'gaming-metrics',
            'gaming-stations-control',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/sessions$/,
        targets: ['gaming-overview', 'gaming-metrics', 'gaming-sessions-list'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/orders$/,
        targets: [
            'restaurant-orders-overview',
            'restaurant-orders-status',
            'restaurant-orders-queue',
        ],
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/reservations$/,
        targets: [
            'restaurant-reservations-overview',
            'restaurant-reservations-create',
            'restaurant-reservations-list',
            'restaurant-reservations-waitlist',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant$/,
        targets: [
            'restaurant-overview',
            'restaurant-metrics',
            'restaurant-workflows',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality$/,
        targets: [
            'hospitality-overview',
            'hospitality-metrics',
            'hospitality-navigation',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/reservations$/,
        targets: [
            'gaming-reservations-overview',
            'gaming-reservations-create',
            'gaming-reservations-list',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/waitlist$/,
        targets: [
            'gaming-waitlist-overview',
            'gaming-waitlist-create',
            'gaming-waitlist-queue',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming$/,
        targets: [
            'gaming-overview',
            'gaming-metrics',
            'gaming-primary-workspace',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/loyalty$/,
        targets: ['loyalty-overview', 'loyalty-metrics', 'loyalty-members'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/loyalty\/members\/\d+$/,
        targets: [
            'loyalty-member-overview',
            'loyalty-member-metrics',
            'loyalty-member-activity',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/financial-payables$/,
        targets: ['financial-payables-overview', 'financial-payables-records'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/financial-receivables$/,
        targets: [
            'financial-receivables-overview',
            'financial-receivables-records',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/cheques$/,
        targets: [
            'financial-cheques-overview',
            'financial-cheques-filters',
            'financial-cheques-register',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/tax-invoices$/,
        targets: [
            'financial-tax-invoices-overview',
            'financial-tax-invoices-connection',
            'financial-tax-invoices-queue',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/financial-accounts$/,
        targets: [
            'financial-accounts-overview',
            'financial-accounts-create',
            'financial-accounts-list',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/financial-reports$/,
        targets: [
            'financial-reports-overview',
            'financial-reports-filters',
            'financial-reports-results',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/payroll\/reports$/,
        targets: [
            'payroll-report-overview',
            'payroll-report-filters',
            'payroll-report-results',
        ],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/payroll$/,
        targets: ['payroll-overview', 'payroll-people', 'payroll-periods'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches$/,
        targets: ['workspace-overview', 'workspace-actions', 'workspace-list'],
    },
    {
        pattern: /^\/branches\/[^/]+\/members$/,
        targets: [
            'workspace-overview',
            'workspace-actions',
            'workspace-members',
        ],
    },
    {
        pattern: /^\/branches\/[^/]+\/transfers$/,
        targets: ['workspace-overview', 'workspace-actions', 'workspace-list'],
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branch-reports$/,
        targets: [
            'branch-reports-overview',
            'branch-reports-filters',
            'branch-reports-results',
        ],
    },
];

/**
 * Return every target emitted by a route-aware Spotlight, including targets
 * that are added only for a specific permission state.
 */
export function getContextualSpotlightTargetIds(): string[] {
    return [
        ...new Set([
            ...CONTEXTUAL_SPOTLIGHT_ROUTES.flatMap(({ targets }) => targets),
            'workspace-access-roles',
            'industry-pack-required-modules',
            'industry-pack-capabilities',
        ]),
    ].sort();
}
export function resolveContextualSpotlightTargets(
    url: string,
    permissions: {
        canManage?: boolean;
        canManageConfiguration?: boolean;
        canCreate?: boolean;
        canManageRoles?: boolean;
        canManageInventory?: boolean;
        canPay?: boolean;
    } = {},
): string[] | null {
    const path = url.split(/[?#]/, 1)[0].replace(/\/+$/, '') || '/';
    const targets = CONTEXTUAL_SPOTLIGHT_ROUTES.find(({ pattern }) =>
        pattern.test(path),
    )?.targets;

    if (!targets) {
        return null;
    }

    if (
        /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/reservations\/new$/.test(
            path,
        ) &&
        permissions.canManage === false
    ) {
        return targets.filter(
            (target) => target === 'hospitality-reservation-wizard-overview',
        );
    }

    if (
        /^\/workspaces\/[^/]+\/members$/.test(path) &&
        permissions.canManageRoles === true
    ) {
        return [...targets, 'workspace-access-roles'];
    }

    if (
        /^\/workspaces\/[^/]+\/(?:operations\/inventory|store\/inventory)$/.test(
            path,
        ) &&
        permissions.canManageInventory === false
    ) {
        return targets.filter(
            (target) => target !== 'operations-inventory-primary-task',
        );
    }

    if (permissions.canManage === false) {
        const operationsWriteTargets: {
            pattern: RegExp;
            target: string;
        }[] = [
            {
                pattern: /^\/workspaces\/[^/]+\/operations\/parties$/,
                target: 'operations-parties-primary-task',
            },
            {
                pattern: /^\/workspaces\/[^/]+\/operations\/catalog$/,
                target: 'operations-catalog-primary-task',
            },
            {
                pattern: /^\/workspaces\/[^/]+\/operations\/sales$/,
                target: 'operations-sales-primary-task',
            },
            {
                pattern: /^\/workspaces\/[^/]+\/store\/products$/,
                target: 'operations-catalog-primary-task',
            },
            {
                pattern: /^\/workspaces\/[^/]+\/store\/purchases$/,
                target: 'operations-purchasing-primary-task',
            },
            {
                pattern: /^\/workspaces\/[^/]+\/store\/sales$/,
                target: 'operations-pos-primary-task',
            },
            {
                pattern: /^\/workspaces\/[^/]+\/store\/(?:returns|orders)$/,
                target: 'operations-sales-primary-task',
            },
            {
                pattern:
                    /^\/workspaces\/[^/]+\/store\/(?:customers|suppliers)$/,
                target: 'operations-parties-primary-task',
            },
        ];
        const writeTarget = operationsWriteTargets.find(({ pattern }) =>
            pattern.test(path),
        )?.target;

        if (writeTarget) {
            return targets.filter((target) => target !== writeTarget);
        }
    }

    if (
        /^\/workspaces\/[^/]+\/store\/purchase-payments$/.test(path) &&
        permissions.canPay === false
    ) {
        return targets.filter((target) => target !== 'purchase-payments-entry');
    }

    if (permissions.canManageConfiguration === false) {
        const configurationTargets = [
            {
                pattern:
                    /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/tariffs$/,
                targets: ['gaming-overview', 'gaming-metrics'],
            },
        ];
        const scopedTargets = configurationTargets.find(({ pattern }) =>
            pattern.test(path),
        )?.targets;

        if (scopedTargets) {
            return [...scopedTargets];
        }
    }

    if (permissions.canCreate === false) {
        const createRestrictedTargets = [
            {
                pattern: /^\/branches\/\d+\/transfers$/,
                targets: ['workspace-overview', 'workspace-list'],
            },
        ];
        const scopedTargets = createRestrictedTargets.find(({ pattern }) =>
            pattern.test(path),
        )?.targets;

        if (scopedTargets) {
            return [...scopedTargets];
        }
    }

    if (permissions.canManage === false) {
        const readOnlyTargets = [
            {
                pattern:
                    /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant\/reservations$/,
                targets: [
                    'restaurant-reservations-overview',
                    'restaurant-reservations-list',
                    'restaurant-reservations-waitlist',
                ],
            },
            {
                pattern:
                    /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality\/reservations\/new$/,
                targets: ['hospitality-reservation-wizard-overview'],
            },
            {
                pattern:
                    /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/reservations$/,
                targets: [
                    'gaming-reservations-overview',
                    'gaming-reservations-list',
                ],
            },
            {
                pattern:
                    /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/waitlist$/,
                targets: ['gaming-waitlist-overview', 'gaming-waitlist-queue'],
            },
            {
                pattern:
                    /^\/workspaces\/[^/]+\/branches\/[^/]+\/gaming\/stations$/,
                targets: ['gaming-overview', 'gaming-metrics'],
            },
            {
                pattern: /^\/workspaces\/[^/]+\/manufacturing\/orders\/\d+$/,
                targets: [
                    'manufacturing-order-overview',
                    'manufacturing-order-progress',
                ],
            },
            {
                pattern: /^\/workspaces\/[^/]+\/projects\/\d+$/,
                targets: ['project-overview', 'project-progress'],
            },
            {
                pattern: /^\/branches\/\d+\/members$/,
                targets: ['workspace-overview', 'workspace-members'],
            },
            {
                pattern: /^\/workspaces\/[^/]+\/branding$/,
                targets: [
                    'workspace-branding-overview',
                    'workspace-branding-assets',
                ],
            },
            {
                pattern: /^\/workspaces\/[^/]+\/industry-pack$/,
                targets: [
                    'industry-pack-overview',
                    'industry-pack-status',
                    'industry-pack-required-modules',
                    'industry-pack-capabilities',
                    'industry-pack-integrations',
                    'industry-pack-role-permissions',
                    'industry-pack-history',
                ],
            },
        ];
        const scopedTargets = readOnlyTargets.find(({ pattern }) =>
            pattern.test(path),
        )?.targets;

        if (scopedTargets) {
            return [...scopedTargets];
        }
    }

    return [...targets];
}
