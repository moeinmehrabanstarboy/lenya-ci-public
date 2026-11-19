export type TenantSummary = {
    id: number;
    name: string;
};

export type WorkspaceOrganization = {
    name: string;
    business_type: string | null;
};

export type WorkspaceSummary = {
    id: number;
    type: 'personal' | 'business';
    name: string;
    slug: string;
    branches_count: number;
    organization: WorkspaceOrganization | null;
};

export type Tenancy = {
    currentTenant: TenantSummary | null;
    tenants: TenantSummary[];
    workspaces: WorkspaceSummary[];
};