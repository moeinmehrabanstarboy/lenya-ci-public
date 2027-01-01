export type TenantSummary = {
    id: number;
    name: string;
};

export type WorkspaceOrganization = {
    name: string;
    business_type: string | null;
    industry_type?: string | null;
    contracting_type?: string | null;
};

export type WorkspaceProfileOption = {
    id: string;
    family: 'commercial' | 'industrial' | 'contracting';
    name: string;
    name_en: string;
    icon: string;
    description: string;
    primary_module: string;
    modules: string[];
    dashboard_path: string;
    business_type?: string | null;
    industry_type?: string;
    contracting_type?: string;
};

export type WorkspaceFamilyOption = {
    id: 'commercial' | 'industrial' | 'contracting';
    name: string;
    name_en: string;
    description: string;
};

export type WorkspaceSummary = {
    id: number;
    type: 'personal' | 'business';
    role: string;
    ownerName?: string | null;
    isCollaborative?: boolean;
    workspaceProfileFamily?: 'commercial' | 'industrial' | 'contracting' | null;
    workspaceProfile?: WorkspaceProfileOption | null;
    name: string;
    slug: string;
    branches_count: number;
    active_branches_count: number;
    defaultBranchId?: number | null;
    isReadOnly: boolean;
    isArchived: boolean;
    canRestore: boolean;
    canViewWorkspaceSettings: boolean;
    canViewBranches: boolean;
    canViewMembers: boolean;
    canViewFinancialAccounts: boolean;
    canReadOperations: boolean;
    canUseWorkspaceWideOperations?: boolean;
    canWriteOperations: boolean;
    canReadManufacturing: boolean;
    canWriteManufacturing: boolean;
    canReadProjects: boolean;
    canWriteProjects: boolean;
    canReadPayroll: boolean;
    canViewPayrollCompensation: boolean;
    canManagePayroll: boolean;
    canReadLoyalty: boolean;
    canReadRestaurant: boolean;
    canWriteRestaurant: boolean;
    canReadGaming: boolean;
    canWriteGaming?: boolean;
    canReadHospitality: boolean;
    canWriteHospitality?: boolean;
    canReadRental: boolean;
    canWriteRental: boolean;
    canReadStore: boolean;
    canAccessStore: boolean;
    canWriteStore: boolean;
    canViewReports: boolean;
    canManageWorkspaceSettings: boolean;
    canManageBranches: boolean;
    canManageMembers: boolean;
    canInviteMembers: boolean;
    canManageFinancialAccounts: boolean;
    organization: WorkspaceOrganization | null;
};

export type SubscriptionSummary = {
    status: string;
    plan: {
        code: string;
        name: string;
        tagline: string;
        level: number;
    };
    businessWorkspace: {
        mode: 'none' | 'limited' | 'multi';
        limit: number | null;
        used: number;
        canCreate: boolean;
    };
};

export type AccessibleWorkspaceSummary = {
    id: number;
    tenantId: number;
    tenantName: string;
    type: 'personal' | 'business';
    name: string;
    role: string;
};

export type WorkspaceOwnershipTransferSummary = {
    id: number;
    tenantId: number;
    tenantName: string | null;
    workspaceId: number;
    workspaceName: string | null;
    senderName: string | null;
    expiresAt: string;
};

export type Tenancy = {
    currentTenant: TenantSummary | null;
    tenants: TenantSummary[];
    personalWorkspace?: WorkspaceSummary | null;
    workspaces: WorkspaceSummary[];
    availableWorkspaces?: AccessibleWorkspaceSummary[];
    archivedWorkspaces?: WorkspaceSummary[];
    currentWorkspaceId: number | null;
    currentWorkspace: {
        id: number;
        name: string;
        type: 'personal' | 'business';
        isArchived: boolean;
    } | null;
    pendingOwnershipTransfers: WorkspaceOwnershipTransferSummary[];
    subscription: SubscriptionSummary | null;
};

export type BranchSummary = {
    id: number;
    name: string;
    code: string;
    phone: string | null;
    email: string | null;
    country_code: string;
    province: string | null;
    city: string | null;
    address: string | null;
    postal_code: string | null;
    is_main: boolean;
    status: string;
};
