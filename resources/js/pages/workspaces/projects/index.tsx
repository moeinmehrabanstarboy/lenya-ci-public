import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    ArrowRight,
    ArrowUpRight,
    BriefcaseBusiness,
    Building2,
    ClipboardList,
    Download,
    Landmark,
    Plus,
    ReceiptText,
    RefreshCw,
    ShieldAlert,
    Users,
} from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import BulkActionConfirmDialog from '@/components/workspaces/core/BulkActionConfirmDialog';
import BulkActionToolbar from '@/components/workspaces/core/BulkActionToolbar';
import { useBulkSelection } from '@/hooks/use-bulk-selection';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    formatLocaleDate,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';

type Party = { id: number; name: string; type: string };
type Branch = { id: number; name: string; code: string };
type CostCenter = {
    id: number;
    code: string;
    name: string;
    branch_id: number | null;
};
type Project = {
    id: number;
    code: string;
    title: string;
    location: string | null;
    starts_on: string | null;
    ends_on: string | null;
    budget_amount: string | null;
    currency: string | null;
    status: string;
    client_name: string | null;
    contractor_name: string | null;
};
type PageProps = {
    workspace: { id: number; name: string; currency: string };
    canManage: boolean;
    canManageFinance: boolean;
    canViewFinance: boolean;
    canViewPartnerDirectory: boolean;
    projects: {
        data: Project[];
        current_page: number;
        last_page: number;
        total: number;
    };
    parties: Party[];
    branches: Branch[];
    costCenters: CostCenter[];
    flash?: { success?: string };
    locale?: string;
};
type SetupGuideKind = 'client' | 'contractor' | 'cost_center';
type ProjectForm = {
    title: string;
    branch_id: string;
    client_party_id: string;
    contractor_party_id: string;
    cost_center_id: string;
    location: string;
    starts_on: string;
    ends_on: string;
    budget_amount: string;
    currency: string;
    idempotency_key: string;
};
const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'project-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const statusLabels: Record<string, string> = {
    active: 'projects.directory.status.active',
    completed: 'projects.directory.status.completed',
    paused: 'projects.directory.status.paused',
    cancelled: 'projects.directory.status.cancelled',
};

function projectStatusLabel(status: string, locale: string): string {
    const key = statusLabels[status];

    return key ? translate(locale, key) : status;
}

function projectDateRange(project: Project, locale: string): string {
    return translate(locale, 'projects.directory.dateRange', {
        start: project.starts_on
            ? formatLocaleDate(project.starts_on, locale)
            : '—',
        end: project.ends_on ? formatLocaleDate(project.ends_on, locale) : '—',
    });
}

function Field({
    id,
    label,
    value,
    onChange,
    onBlur,
    error,
    type = 'text',
    required = false,
    min,
    step,
    readOnly = false,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    error?: string;
    type?: string;
    required?: boolean;
    min?: string;
    step?: string;
    readOnly?: boolean;
}) {
    const errorId = id + '-error';

    return (
        <div className="grid min-w-0 gap-1.5 text-sm">
            <label htmlFor={id} className="font-medium">
                {label}
            </label>
            <Input
                id={id}
                type={type as 'date' | 'datetime-local' | 'time'}
                required={required}
                min={min}
                step={step}
                readOnly={readOnly}
                value={value}
                aria-invalid={Boolean(error)}
                aria-describedby={error ? errorId : undefined}
                onBlur={onBlur}
                onChange={(event) => onChange(event.target.value)}
            />
            <InputError id={errorId} message={error} />
        </div>
    );
}
function SelectField({
    id,
    label,
    value,
    onChange,
    onBlur,
    error,
    options,
    required = false,
    onEmptyClick,
    emptyLabel,
    guideLabel,
    unselectedLabel,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    error?: string;
    options: { value: string; label: string }[];
    required?: boolean;
    onEmptyClick?: () => void;
    emptyLabel?: string;
    guideLabel?: string;
    unselectedLabel?: string;
}) {
    const errorId = id + '-error';

    return (
        <div className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            {options.length === 0 && onEmptyClick ? (
                <button
                    id={id}
                    type="button"
                    aria-label={label + ' — ' + (guideLabel ?? label)}
                    aria-haspopup="dialog"
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? errorId : undefined}
                    onClick={onEmptyClick}
                    className="flex h-11 w-full items-center justify-between gap-3 rounded-md border border-dashed border-primary/40 bg-primary/[0.035] px-3 text-start text-sm transition hover:border-primary hover:bg-primary/[0.07] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <span className="truncate text-muted-foreground">
                        {emptyLabel}
                    </span>
                    <span className="shrink-0 rounded-full bg-primary/10 px-2.5 py-1 text-[11px] font-semibold text-primary">
                        {guideLabel}
                    </span>
                </button>
            ) : (
                <select
                    id={id}
                    aria-label={label}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? errorId : undefined}
                    required={required}
                    value={value}
                    onBlur={onBlur}
                    onChange={(event) => onChange(event.target.value)}
                    className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <option value="">{unselectedLabel}</option>
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            )}
            <InputError id={errorId} message={error} />
        </div>
    );
}

export default function ProjectsIndex() {
    const props = usePage().props as unknown as PageProps;
    const { workspace } = props;
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const numberLocale = locale === 'fa' ? 'fa-IR' : locale;
    const base = '/workspaces/' + workspace.id + '/projects';
    const projectIds = useMemo(
        () => props.projects.data.map((project) => project.id),
        [props.projects.data],
    );
    const projectSelection = useBulkSelection(projectIds, workspace.id, 50);
    const selectedProjectPreview = props.projects.data
        .filter((project) =>
            projectSelection.validSelectedIds.includes(project.id),
        )
        .map((project) => ({
            id: project.id,
            label: project.code + ' — ' + project.title,
            description: projectStatusLabel(project.status, locale),
        }));
    const exportQuery = projectSelection.validSelectedIds
        .map((id) => 'ids[]=' + encodeURIComponent(String(id)))
        .join('&');
    const exportUrl = base + '/export?' + exportQuery;
    const [bulkExportOpen, setBulkExportOpen] = useState(false);
    const startBulkExport = () => {
        if (projectSelection.validSelectedIds.length === 0) return;

        // This endpoint returns an attachment, so use a same-origin download
        // link instead of leaving the Inertia application through window.location.
        const downloadLink = document.createElement('a');
        downloadLink.href = exportUrl;
        downloadLink.download = '';
        downloadLink.hidden = true;
        document.body.appendChild(downloadLink);
        downloadLink.click();
        downloadLink.remove();

        setBulkExportOpen(false);
    };
    const form = useForm<ProjectForm>({
        title: '',
        branch_id: '',
        client_party_id: '',
        contractor_party_id: '',
        cost_center_id: '',
        location: '',
        starts_on: '',
        ends_on: '',
        budget_amount: '0',
        currency: workspace.currency,
        idempotency_key: key(),
    });
    const smartValidation = useSmartFormValidation(
        form.data,
        {
            title: {
                label: translate(locale, 'forms.field.projectTitle'),
                required: true,
                maxLength: 180,
            },
            branch_id: {
                label: translate(locale, 'forms.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
                required: !props.canViewPartnerDirectory,
            },
            client_party_id: {
                label: translate(locale, 'forms.field.client'),
                type: 'number',
                integer: true,
                min: 1,
            },
            contractor_party_id: {
                label: translate(locale, 'forms.field.contractor'),
                type: 'number',
                integer: true,
                min: 1,
            },
            cost_center_id: {
                label: translate(locale, 'forms.field.costCenter'),
                type: 'number',
                integer: true,
                min: 1,
            },
            location: {
                label: translate(locale, 'forms.field.location'),
                maxLength: 255,
            },
            starts_on: {
                label: translate(locale, 'forms.field.startsOn'),
                type: 'date',
            },
            ends_on: {
                label: translate(locale, 'forms.field.endsOn'),
                type: 'date',
                afterOrEqual: 'starts_on',
            },
            budget_amount: {
                label: translate(locale, 'forms.field.budget'),
                type: 'number',
                required: true,
                min: 0,
            },
        },
        locale,
    );
    const [setupDialog, setSetupDialog] = useState<SetupGuideKind | null>(null);
    const [refreshingReferences, setRefreshingReferences] = useState(false);
    const [refreshFeedback, setRefreshFeedback] = useState('');

    const clientOptions = props.parties
        .filter((party) => ['customer', 'both'].includes(party.type))
        .map((party) => ({ value: String(party.id), label: party.name }));
    const contractorOptions = props.parties
        .filter((party) => ['supplier', 'both'].includes(party.type))
        .map((party) => ({ value: String(party.id), label: party.name }));
    const visibleCostCenters = props.costCenters.filter(
        (center) =>
            !form.data.branch_id ||
            center.branch_id === null ||
            center.branch_id === Number(form.data.branch_id),
    );
    const hasReferenceOptions = (
        kind: SetupGuideKind,
        currentProps: PageProps,
    ): boolean => {
        if (kind === 'client') {
            return currentProps.parties.some((party) =>
                ['customer', 'both'].includes(party.type),
            );
        }
        if (kind === 'contractor') {
            return currentProps.parties.some((party) =>
                ['supplier', 'both'].includes(party.type),
            );
        }
        return currentProps.costCenters.some(
            (center) =>
                !form.data.branch_id ||
                center.branch_id === null ||
                center.branch_id === Number(form.data.branch_id),
        );
    };

    function refreshProjectReferences() {
        if (!setupDialog || refreshingReferences) return;
        setRefreshingReferences(true);
        setRefreshFeedback('');
        router.reload({
            only: ['parties', 'costCenters'],
            onSuccess: (page) => {
                const latestProps = page.props as unknown as PageProps;
                if (hasReferenceOptions(setupDialog, latestProps)) {
                    setSetupDialog(null);
                    setRefreshFeedback('');
                } else {
                    setRefreshFeedback(
                        translate(locale, 'projects.guide.refreshFailed'),
                    );
                }
            },
            onFinish: () => setRefreshingReferences(false),
        });
    }

    const setupGuide = setupDialog
        ? {
              client: {
                  title: translate(locale, 'projects.guide.clientTitle'),
                  destination: translate(
                      locale,
                      'projects.guide.partiesDestination',
                  ),
                  href: '/workspaces/' + workspace.id + '/operations/parties',
                  action: translate(locale, 'projects.guide.partiesAction'),
                  intro: translate(locale, 'projects.guide.clientIntro'),
                  create: translate(locale, 'projects.guide.clientCreate'),
                  permission: !props.canViewPartnerDirectory
                      ? translate(locale, 'projects.guide.partnerPermission')
                      : '',
              },
              contractor: {
                  title: translate(locale, 'projects.guide.contractorTitle'),
                  destination: translate(
                      locale,
                      'projects.guide.partiesDestination',
                  ),
                  href: '/workspaces/' + workspace.id + '/operations/parties',
                  action: translate(locale, 'projects.guide.partiesAction'),
                  intro: translate(locale, 'projects.guide.contractorIntro'),
                  create: translate(locale, 'projects.guide.contractorCreate'),
                  permission: !props.canViewPartnerDirectory
                      ? translate(locale, 'projects.guide.partnerPermission')
                      : '',
              },
              cost_center: {
                  title: translate(locale, 'projects.guide.costCenterTitle'),
                  destination: translate(
                      locale,
                      'projects.guide.ledgerDestination',
                  ),
                  href: '/workspaces/' + workspace.id + '/ledger#cost-centers',
                  action: translate(locale, 'projects.guide.ledgerAction'),
                  intro: translate(locale, 'projects.guide.costCenterIntro'),
                  create: translate(locale, 'projects.guide.costCenterCreate'),
                  permission:
                      !props.canManageFinance || !props.canViewFinance
                          ? translate(
                                locale,
                                'projects.guide.financePermission',
                            )
                          : '',
              },
          }[setupDialog]
        : null;

    function setProjectField<K extends keyof ProjectForm>(
        field: K,
        value: ProjectForm[K],
    ) {
        form.setData((current) => {
            const next = { ...current };
            next[field] = value;
            return next;
        });
        form.clearErrors(field);
        smartValidation.clearFieldError(field);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!smartValidation.validate()) {
            document
                .querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
            return;
        }

        form.post(base, {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse('projects', 'projects.project.create');
                form.reset(
                    'title',
                    'branch_id',
                    'client_party_id',
                    'contractor_party_id',
                    'cost_center_id',
                    'location',
                    'starts_on',
                    'ends_on',
                );
                form.setData('idempotency_key', key());
                smartValidation.clearErrors();
            },
        });
    }

    return (
        <>
            <Head
                title={
                    translate(locale, 'projects.directory.title') +
                    ' · ' +
                    workspace.name
                }
            />
            <div
                dir={direction}
                className="workspace-command-page workspace-command-page--projects mx-auto max-w-7xl min-w-0 space-y-6 p-4 pb-12 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>{translate(
                                                    locale,
                                                    'projects.directory.heading',
                                                )}</>}
                                    description={<>{translate(locale, 'projects.directory.summary', {
                                                workspace: workspace.name,
                                            })}</>}
                                    dataTourTarget="project-directory-overview"
                                    actions={<>
                <div className="space-y-2">
                                        <Link
                                            href="/dashboard"
                                            className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            <ArrowRight className="size-4" />
                                            {translate(
                                                locale,
                                                'projects.directory.backToWorkspaces',
                                            )}
                                        </Link>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <BriefcaseBusiness className="size-6 text-primary" />
                                            
                                            <Badge
                                                variant={
                                                    props.canManage ? 'default' : 'secondary'
                                                }
                                            >
                                                {props.canManage
                                                    ? translate(
                                                          locale,
                                                          'projects.directory.manageAccess',
                                                      )
                                                    : translate(
                                                          locale,
                                                          'projects.directory.viewOnly',
                                                      )}
                                            </Badge>
                                        </div>
                                        
                                    </div>
                                    {props.canViewFinance && (
                                        <Button asChild variant="outline">
                                            <Link href={base + '/reports/period'}>
                                                <ReceiptText className="me-2 size-4" />
                                                {translate(
                                                    locale,
                                                    'projects.directory.periodReport',
                                                )}
                                            </Link>
                                        </Button>
                                    )}
                </>}
                                ></PageContextHeader>

                {props.flash?.success && (
                    <p
                        role="status"
                        className="rounded-lg border border-emerald-500/30 bg-emerald-500/5 px-4 py-3 text-sm"
                    >
                        {props.flash.success}
                    </p>
                )}

                {props.canManage && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Plus className="size-4" />
                                {translate(locale, 'projects.create.cardTitle')}
                            </CardTitle>
                            <CardDescription>
                                {translate(
                                    locale,
                                    'projects.create.description',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {!props.canViewPartnerDirectory && (
                                <p className="mb-3 text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        'projects.create.directoryRestricted',
                                    )}
                                </p>
                            )}
                            <form
                                onSubmit={submit}
                                className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                            >
                                <Field
                                    id="project-title"
                                    label={translate(
                                        locale,
                                        'projects.create.field.title',
                                    )}
                                    value={form.data.title}
                                    onChange={(v) =>
                                        setProjectField('title', v)
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField('title')
                                    }
                                    error={
                                        smartValidation.errors.title ??
                                        form.errors.title
                                    }
                                    required
                                />
                                <SelectField
                                    id="project-branch"
                                    label={translate(
                                        locale,
                                        'projects.create.field.branch',
                                    )}
                                    unselectedLabel={translate(
                                        locale,
                                        'projects.create.unselected',
                                    )}
                                    required={!props.canViewPartnerDirectory}
                                    value={form.data.branch_id}
                                    onChange={(v) =>
                                        setProjectField('branch_id', v)
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField(
                                            'branch_id',
                                        )
                                    }
                                    error={
                                        smartValidation.errors.branch_id ??
                                        form.errors.branch_id
                                    }
                                    options={props.branches.map((branch) => ({
                                        value: String(branch.id),
                                        label:
                                            branch.name + ' · ' + branch.code,
                                    }))}
                                />
                                <SelectField
                                    id="project-client"
                                    label={translate(
                                        locale,
                                        'projects.create.field.client',
                                    )}
                                    unselectedLabel={translate(
                                        locale,
                                        'projects.create.unselected',
                                    )}
                                    value={form.data.client_party_id}
                                    onChange={(v) =>
                                        setProjectField('client_party_id', v)
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField(
                                            'client_party_id',
                                        )
                                    }
                                    error={
                                        smartValidation.errors
                                            .client_party_id ??
                                        form.errors.client_party_id
                                    }
                                    options={clientOptions}
                                    guideLabel={translate(
                                        locale,
                                        'projects.create.guideLabel',
                                    )}
                                    emptyLabel={translate(
                                        locale,
                                        'projects.create.empty.client',
                                    )}
                                    onEmptyClick={() =>
                                        setSetupDialog('client')
                                    }
                                />
                                <SelectField
                                    id="project-contractor"
                                    label={translate(
                                        locale,
                                        'projects.create.field.contractor',
                                    )}
                                    unselectedLabel={translate(
                                        locale,
                                        'projects.create.unselected',
                                    )}
                                    value={form.data.contractor_party_id}
                                    onChange={(v) =>
                                        setProjectField(
                                            'contractor_party_id',
                                            v,
                                        )
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField(
                                            'contractor_party_id',
                                        )
                                    }
                                    error={
                                        smartValidation.errors
                                            .contractor_party_id ??
                                        form.errors.contractor_party_id
                                    }
                                    options={contractorOptions}
                                    guideLabel={translate(
                                        locale,
                                        'projects.create.guideLabel',
                                    )}
                                    emptyLabel={translate(
                                        locale,
                                        'projects.create.empty.contractor',
                                    )}
                                    onEmptyClick={() =>
                                        setSetupDialog('contractor')
                                    }
                                />
                                <SelectField
                                    id="project-cost-center"
                                    label={translate(
                                        locale,
                                        'projects.create.field.costCenter',
                                    )}
                                    unselectedLabel={translate(
                                        locale,
                                        'projects.create.unselected',
                                    )}
                                    value={form.data.cost_center_id}
                                    onChange={(v) =>
                                        setProjectField('cost_center_id', v)
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField(
                                            'cost_center_id',
                                        )
                                    }
                                    error={
                                        smartValidation.errors.cost_center_id ??
                                        form.errors.cost_center_id
                                    }
                                    options={visibleCostCenters.map(
                                        (center) => ({
                                            value: String(center.id),
                                            label:
                                                center.code +
                                                ' · ' +
                                                center.name,
                                        }),
                                    )}
                                    guideLabel={translate(
                                        locale,
                                        'projects.create.guideLabel',
                                    )}
                                    emptyLabel={translate(
                                        locale,
                                        'projects.create.empty.costCenter',
                                    )}
                                    onEmptyClick={() =>
                                        setSetupDialog('cost_center')
                                    }
                                />
                                <Field
                                    id="project-location"
                                    label={translate(
                                        locale,
                                        'projects.create.field.location',
                                    )}
                                    value={form.data.location}
                                    onChange={(v) =>
                                        setProjectField('location', v)
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField(
                                            'location',
                                        )
                                    }
                                    error={
                                        smartValidation.errors.location ??
                                        form.errors.location
                                    }
                                />
                                <Field
                                    id="project-starts-on"
                                    label={translate(
                                        locale,
                                        'projects.create.field.startsOn',
                                    )}
                                    type="date"
                                    value={form.data.starts_on}
                                    onChange={(v) => {
                                        setProjectField('starts_on', v);
                                        smartValidation.clearFieldError(
                                            'ends_on',
                                        );
                                    }}
                                    onBlur={() =>
                                        smartValidation.validateField(
                                            'starts_on',
                                        )
                                    }
                                    error={
                                        smartValidation.errors.starts_on ??
                                        form.errors.starts_on
                                    }
                                />
                                <Field
                                    id="project-ends-on"
                                    label={translate(
                                        locale,
                                        'projects.create.field.endsOn',
                                    )}
                                    type="date"
                                    value={form.data.ends_on}
                                    onChange={(v) =>
                                        setProjectField('ends_on', v)
                                    }
                                    onBlur={() =>
                                        smartValidation.validateField('ends_on')
                                    }
                                    error={
                                        smartValidation.errors.ends_on ??
                                        form.errors.ends_on
                                    }
                                />
                                {props.canManageFinance && (
                                    <Field
                                        id="project-budget"
                                        label={translate(
                                            locale,
                                            'projects.create.field.budget',
                                            { currency: workspace.currency },
                                        )}
                                        type="number"
                                        min="0"
                                        step="0.0001"
                                        value={form.data.budget_amount}
                                        onChange={(v) =>
                                            setProjectField('budget_amount', v)
                                        }
                                        onBlur={() =>
                                            smartValidation.validateField(
                                                'budget_amount',
                                            )
                                        }
                                        error={
                                            smartValidation.errors
                                                .budget_amount ??
                                            form.errors.budget_amount
                                        }
                                        required
                                    />
                                )}
                                {!props.canManageFinance && (
                                    <p className="self-end text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'projects.create.budgetPermission',
                                        )}
                                    </p>
                                )}
                                <InputError
                                    message={
                                        form.errors.title ||
                                        form.errors.branch_id ||
                                        form.errors.cost_center_id ||
                                        form.errors.budget_amount ||
                                        form.errors.currency ||
                                        form.errors.idempotency_key
                                    }
                                />
                                <div className="sm:col-span-2 lg:col-span-3">
                                    <Button disabled={form.processing}>
                                        {form.processing
                                            ? translate(
                                                  locale,
                                                  'projects.create.submitting',
                                              )
                                            : translate(
                                                  locale,
                                                  'projects.create.submit',
                                              )}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Dialog
                    open={setupDialog !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setSetupDialog(null);
                            setRefreshFeedback('');
                        }
                    }}
                >
                    {setupDialog && setupGuide && (
                        <DialogContent className="max-h-[92vh] overflow-y-auto p-0 sm:max-w-2xl">
                            <div className="relative overflow-hidden border-b bg-gradient-to-l from-primary/10 via-background to-indigo-500/[0.06]">
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute -top-16 -left-12 size-48 rounded-full bg-primary/10 blur-3xl"
                                />
                                <div className="relative p-6 sm:p-8">
                                    <div className="flex items-center gap-3">
                                        <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl border border-primary/15 bg-background/80 text-primary shadow-sm">
                                            {setupDialog === 'cost_center' ? (
                                                <Landmark className="size-6" />
                                            ) : (
                                                <Users className="size-6" />
                                            )}
                                        </div>
                                        <div className="space-y-1">
                                            <p className="text-xs font-semibold tracking-wide text-primary">
                                                {translate(
                                                    locale,
                                                    'projects.guide.eyebrow',
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {workspace.name}
                                            </p>
                                        </div>
                                    </div>
                                    <DialogHeader className="mt-5 gap-3 text-start">
                                        <DialogTitle className="text-xl leading-8 font-bold sm:text-2xl">
                                            {translate(
                                                locale,
                                                'projects.guide.title',
                                                { name: setupGuide.title },
                                            )}
                                        </DialogTitle>
                                        <DialogDescription className="text-sm leading-7">
                                            {setupGuide.intro}
                                        </DialogDescription>
                                    </DialogHeader>
                                </div>
                            </div>

                            <div className="space-y-5 p-6 sm:p-8">
                                {setupGuide.permission ? (
                                    <div
                                        role="alert"
                                        className="flex gap-3 rounded-xl border border-amber-500/30 bg-amber-500/[0.07] p-4 text-sm leading-7"
                                    >
                                        <ShieldAlert className="mt-1 size-5 shrink-0 text-amber-600" />
                                        <p>{setupGuide.permission}</p>
                                    </div>
                                ) : (
                                    <>
                                        <div className="rounded-xl border bg-muted/25 p-4 sm:p-5">
                                            <div className="mb-4 flex items-center gap-2 font-semibold">
                                                <ClipboardList className="size-4 text-primary" />
                                                <span>
                                                    {translate(
                                                        locale,
                                                        'projects.guide.steps',
                                                    )}
                                                </span>
                                            </div>
                                            <ol className="space-y-4">
                                                <li className="flex gap-3">
                                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        {translate(
                                                            locale,
                                                            'projects.guide.number1',
                                                        )}
                                                    </span>
                                                    <div className="space-y-1">
                                                        <p className="text-sm font-semibold">
                                                            {translate(
                                                                locale,
                                                                'projects.guide.step1',
                                                            )}
                                                        </p>
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'projects.guide.step1Description',
                                                                {
                                                                    destination:
                                                                        setupGuide.destination,
                                                                },
                                                            )}
                                                        </p>
                                                    </div>
                                                </li>
                                                <li className="flex gap-3">
                                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        {translate(
                                                            locale,
                                                            'projects.guide.number2',
                                                        )}
                                                    </span>
                                                    <div className="space-y-1">
                                                        <p className="text-sm font-semibold">
                                                            {translate(
                                                                locale,
                                                                'projects.guide.step2',
                                                            )}
                                                        </p>
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            {setupGuide.create}
                                                        </p>
                                                    </div>
                                                </li>
                                                <li className="flex gap-3">
                                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        {translate(
                                                            locale,
                                                            'projects.guide.number3',
                                                        )}
                                                    </span>
                                                    <div className="space-y-1">
                                                        <p className="text-sm font-semibold">
                                                            {translate(
                                                                locale,
                                                                'projects.guide.step3',
                                                            )}
                                                        </p>
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'projects.guide.step3Description',
                                                            )}
                                                        </p>
                                                    </div>
                                                </li>
                                            </ol>
                                        </div>
                                        <div className="flex items-start gap-3 rounded-xl border border-primary/15 bg-primary/[0.04] p-4 text-sm leading-6 text-muted-foreground">
                                            <Building2 className="mt-0.5 size-5 shrink-0 text-primary" />
                                            <p>
                                                {translate(
                                                    locale,
                                                    'projects.guide.privacy',
                                                )}
                                            </p>
                                        </div>
                                    </>
                                )}

                                {refreshFeedback && (
                                    <p
                                        role="status"
                                        aria-live="polite"
                                        className="rounded-lg border border-amber-500/25 bg-amber-500/[0.06] px-4 py-3 text-sm leading-6"
                                    >
                                        {refreshFeedback}
                                    </p>
                                )}

                                <div className="flex flex-col-reverse gap-3 border-t pt-5 sm:flex-row sm:items-center sm:justify-between">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => {
                                            setSetupDialog(null);
                                            setRefreshFeedback('');
                                        }}
                                    >
                                        {translate(
                                            locale,
                                            'projects.guide.back',
                                        )}
                                    </Button>
                                    {setupGuide.permission ? null : (
                                        <div className="flex flex-col gap-2 sm:flex-row">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={refreshingReferences}
                                                onClick={
                                                    refreshProjectReferences
                                                }
                                            >
                                                <RefreshCw
                                                    className={
                                                        refreshingReferences
                                                            ? 'me-2 size-4 animate-spin'
                                                            : 'me-2 size-4'
                                                    }
                                                />
                                                {refreshingReferences
                                                    ? translate(
                                                          locale,
                                                          'projects.guide.refreshing',
                                                      )
                                                    : translate(
                                                          locale,
                                                          'projects.guide.refresh',
                                                      )}
                                            </Button>
                                            <Button asChild>
                                                <a
                                                    href={setupGuide.href}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {setupGuide.action}
                                                    <ArrowUpRight className="ms-2 size-4" />
                                                </a>
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </DialogContent>
                    )}
                </Dialog>

                <BulkActionConfirmDialog
                    open={bulkExportOpen}
                    onOpenChange={setBulkExportOpen}
                    title={translate(locale, 'projects.bulk.export.title')}
                    description={translate(
                        locale,
                        'projects.bulk.export.description',
                    )}
                    confirmLabel={translate(
                        locale,
                        'projects.bulk.export.confirm',
                    )}
                    cancelLabel={translate(
                        locale,
                        'projects.bulk.export.cancel',
                    )}
                    items={selectedProjectPreview}
                    direction={locale === 'fa' ? 'rtl' : 'ltr'}
                    numberLocale={locale === 'fa' ? 'fa-IR' : locale}
                    onConfirm={startBulkExport}
                />

                <Card>
                    <CardHeader data-lenya-tour-target="project-directory-list">
                        <CardTitle>
                            {translate(locale, 'projects.directory.listTitle')}
                        </CardTitle>
                        <CardDescription>
                            {translate(
                                locale,
                                'projects.directory.listDescription',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <BulkActionToolbar
                        selectedCount={projectSelection.selectedCount}
                        totalCount={projectIds.length}
                        allSelected={projectSelection.allSelected}
                        onToggleAll={projectSelection.toggleAll}
                        onClear={projectSelection.clear}
                        selectionLabel={translate(
                            locale,
                            'projects.bulk.selection',
                            {
                                count: projectSelection.selectedCount.toLocaleString(
                                    locale === 'fa' ? 'fa-IR' : locale,
                                ),
                            },
                        )}
                        totalLabel={translate(locale, 'projects.bulk.total', {
                            count: projectIds.length.toLocaleString(
                                locale === 'fa' ? 'fa-IR' : locale,
                            ),
                        })}
                        clearLabel={translate(locale, 'projects.bulk.clear')}
                        ariaLabel={translate(locale, 'projects.bulk.aria')}
                        selectAllAriaLabel={translate(
                            locale,
                            'projects.bulk.selectAll',
                        )}
                        limitReached={
                            projectSelection.selectionLimitReached &&
                            projectIds.length > projectSelection.selectedCount
                        }
                        limitReachedLabel={translate(
                            locale,
                            'bulkAction.selection.limitReached',
                            {
                                count: projectSelection.maxSelection.toLocaleString(
                                    locale === 'fa' ? 'fa-IR' : locale,
                                ),
                            },
                        )}
                    >
                        <Button
                            type="button"
                            size="sm"
                            disabled={projectSelection.selectedCount === 0}
                            onClick={() => setBulkExportOpen(true)}

                            className="min-h-11"
                        >
                            <Download className="size-4" aria-hidden="true" />
                            {translate(locale, 'projects.bulk.export')}
                        </Button>
                    </BulkActionToolbar>
                    <CardContent>
                        {props.projects.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                                {translate(locale, 'projects.directory.empty')}
                            </div>
                        ) : (
                            <>
                                <div className="hidden overflow-x-auto rounded-lg border lg:block">
                                    <table
                                        aria-label={translate(
                                            locale,
                                            'projects.bulk.tableAria',
                                        )}
                                        className="w-full min-w-[860px] text-start text-sm"
                                    >
                                        <thead className="bg-muted/50">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="w-10 px-3 py-3"
                                                >
                                                    <span className="sr-only">
                                                        {translate(
                                                            locale,
                                                            'projects.bulk.selectItem',
                                                        )}
                                                    </span>
                                                </th>
                                                {[
                                                    'code',
                                                    'title',
                                                    'client',
                                                    'contractor',
                                                    'dateRange',
                                                    ...(props.canViewFinance
                                                        ? ['budget']
                                                        : []),
                                                    'status',
                                                    'actions',
                                                ].map((column) => (
                                                    <th
                                                        key={column}
                                                        scope="col"
                                                        className="px-3 py-3 text-start font-medium text-muted-foreground"
                                                    >
                                                        {translate(
                                                            locale,
                                                            'projects.directory.column.' +
                                                                column,
                                                        )}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {props.projects.data.map(
                                                (project) => (
                                                    <tr key={project.id}>
                                                        <td className="px-3 py-3">
                                                            <Checkbox
                                                                checked={projectSelection.validSelectedIds.includes(
                                                                    project.id,
                                                                )}
                                                                onCheckedChange={(
                                                                    checked,
                                                                ) =>
                                                                    projectSelection.toggle(
                                                                        project.id,
                                                                        checked ===
                                                                            true,
                                                                    )
                                                                }
                                                                aria-label={
                                                                    translate(
                                                                        locale,
                                                                        'projects.bulk.selectItem',
                                                                    ) +
                                                                    ' ' +
                                                                    project.code +
                                                                    ' ' +
                                                                    project.title
                                                                }
                                                            />
                                                        </td>
                                                        <th
                                                            scope="row"
                                                            className="px-3 py-3 text-start font-medium"
                                                        >
                                                            {project.code}
                                                        </th>
                                                        <td className="px-3 py-3">
                                                            {project.title}
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            {project.client_name ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            {project.contractor_name ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3 py-3 text-xs">
                                                            {projectDateRange(
                                                                project,
                                                                locale,
                                                            )}
                                                        </td>
                                                        {props.canViewFinance && (
                                                            <td className="px-3 py-3 tabular-nums">
                                                                {project.budget_amount ??
                                                                    '—'}{' '}
                                                                {project.currency ??
                                                                    ''}
                                                            </td>
                                                        )}
                                                        <td className="px-3 py-3">
                                                            <Badge
                                                                variant={
                                                                    project.status ===
                                                                    'completed'
                                                                        ? 'default'
                                                                        : 'secondary'
                                                                }
                                                            >
                                                                {projectStatusLabel(
                                                                    project.status,
                                                                    locale,
                                                                )}
                                                            </Badge>
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            <Button
                                                                asChild
                                                                variant="outline"
                                                                size="sm"

                                                                className="min-h-11"
                                                            >
                                                                <Link
                                                                    href={
                                                                        base +
                                                                        '/' +
                                                                        project.id
                                                                    }
                                                                >
                                                                    {translate(
                                                                        locale,
                                                                        'projects.directory.details',
                                                                    )}
                                                                </Link>
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                                <ul
                                    className="space-y-3 lg:hidden"
                                    aria-label={translate(
                                        locale,
                                        'projects.bulk.tableAria',
                                    )}
                                >
                                    {props.projects.data.map((project) => (
                                        <li key={project.id}>
                                            <article className="rounded-xl border bg-card p-4">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="flex min-w-0 items-start gap-3">
                                                        <Checkbox
                                                            checked={projectSelection.validSelectedIds.includes(
                                                                project.id,
                                                            )}
                                                            onCheckedChange={(
                                                                checked,
                                                            ) =>
                                                                projectSelection.toggle(
                                                                    project.id,
                                                                    checked ===
                                                                        true,
                                                                )
                                                            }
                                                            aria-label={
                                                                translate(
                                                                    locale,
                                                                    'projects.bulk.selectItem',
                                                                ) +
                                                                ' ' +
                                                                project.code +
                                                                ' ' +
                                                                project.title
                                                            }
                                                            className="mt-1 shrink-0"
                                                        />
                                                        <div className="min-w-0">
                                                            <p className="text-xs text-muted-foreground">
                                                                {translate(
                                                                    locale,
                                                                    'projects.directory.column.code',
                                                                )}{' '}
                                                                · {project.code}
                                                            </p>
                                                            <h3 className="mt-1 leading-6 font-semibold break-words">
                                                                {project.title}
                                                            </h3>
                                                        </div>
                                                    </div>
                                                    <Badge
                                                        variant={
                                                            project.status ===
                                                            'completed'
                                                                ? 'default'
                                                                : 'secondary'
                                                        }
                                                        className="shrink-0"
                                                    >
                                                        {projectStatusLabel(
                                                            project.status,
                                                            locale,
                                                        )}
                                                    </Badge>
                                                </div>

                                                <dl className="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                                    <div className="min-w-0">
                                                        <dt className="text-xs text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'projects.directory.column.client',
                                                            )}
                                                        </dt>
                                                        <dd className="mt-1 font-medium break-words">
                                                            {project.client_name ??
                                                                '—'}
                                                        </dd>
                                                    </div>
                                                    <div className="min-w-0">
                                                        <dt className="text-xs text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'projects.directory.column.contractor',
                                                            )}
                                                        </dt>
                                                        <dd className="mt-1 font-medium break-words">
                                                            {project.contractor_name ??
                                                                '—'}
                                                        </dd>
                                                    </div>
                                                    <div className="min-w-0">
                                                        <dt className="text-xs text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'projects.directory.column.dateRange',
                                                            )}
                                                        </dt>
                                                        <dd className="mt-1 break-words">
                                                            {projectDateRange(
                                                                project,
                                                                locale,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    {props.canViewFinance && (
                                                        <div className="min-w-0">
                                                            <dt className="text-xs text-muted-foreground">
                                                                {translate(
                                                                    locale,
                                                                    'projects.directory.column.budget',
                                                                )}
                                                            </dt>
                                                            <dd className="mt-1 font-medium break-words tabular-nums">
                                                                {project.budget_amount ??
                                                                    '—'}{' '}
                                                                {project.currency ??
                                                                    ''}
                                                            </dd>
                                                        </div>
                                                    )}
                                                </dl>

                                                <div className="mt-4 flex justify-end border-t pt-3">
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                        size="sm"

                                                        className="min-h-11"
                                                    >
                                                        <Link
                                                            href={
                                                                base +
                                                                '/' +
                                                                project.id
                                                            }
                                                        >
                                                            {translate(
                                                                locale,
                                                                'projects.directory.details',
                                                            )}
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </article>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                        <p className="mt-3 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                'projects.directory.pagination',
                                {
                                    total: props.projects.total.toLocaleString(
                                        numberLocale,
                                    ),
                                    current:
                                        props.projects.current_page.toLocaleString(
                                            numberLocale,
                                        ),
                                    last: props.projects.last_page.toLocaleString(
                                        numberLocale,
                                    ),
                                },
                            )}
                        </p>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
