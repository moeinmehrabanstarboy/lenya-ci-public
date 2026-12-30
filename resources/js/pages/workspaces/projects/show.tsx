import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ArrowRight, BriefcaseBusiness, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import MediaDropzone from '@/components/media/media-dropzone';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';

type Project = {
    id: number;
    code: string;
    title: string;
    currency: string;
    budget_amount: string | null;
    branch_id: number | null;
    starts_on: string | null;
    ends_on: string | null;
    location: string | null;
    status: string;
    cost_center_id: number | null;
};
type Party = { id: number; name: string; type: string };
type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type Category = { id: number; name: string; type: 'income' | 'expense' };
type Contract = {
    id: number;
    contract_number: string;
    contract_type: 'main' | 'subcontract';
    counterparty_party_id: number;
    status: string;
};
type ContractRevision = {
    id: number;
    contract_id: number;
    revision_number: number;
    contract_amount: string;
    currency: string;
    advance_percent: string;
    retention_percent: string;
    guarantee_amount: string;
    status: string;
    starts_on: string | null;
    ends_on: string | null;
    change_summary: string | null;
    terms: string | null;
};
type ContractMilestone = {
    id: number;
    contract_revision_id: number;
    sequence: number;
    title: string;
    amount: string;
    planned_on: string | null;
    invoiced_amount: string;
    paid_amount: string;
    remaining_to_invoice: string;
    remaining_to_receive: string;
    balance_amount: string;
    status: 'scheduled' | 'invoiced' | 'partially_paid' | 'paid' | 'overdue';
};
type ContractGuarantee = {
    id: number;
    contract_id: number;
    contract_revision_id: number;
    contract_milestone_id: number | null;
    contract_milestone_sequence: number | null;
    contract_milestone_title: string | null;
    document_id: number | null;
    document_name: string | null;
    guarantee_type: string;
    instrument_type: string;
    reference_number: string;
    issuer_name: string;
    amount: string;
    currency: string;
    issued_on: string;
    expires_on: string;
    status: 'active' | 'released';
    display_status: 'active' | 'released' | 'expired';
    release_note: string | null;
};
type WbsStageChange = {
    id: number;
    stage_id: number;
    wbs_revision_id: number;
    previous_values: Record<string, string | number | null>;
    new_values: Record<string, string | number | null>;
    created_at: string;
};
type WbsRevision = {
    id: number;
    revision_number: number;
    based_on_revision_id: number | null;
    status: 'draft' | 'approved' | 'superseded';
    change_reason: string | null;
    created_at: string;
    approved_at: string | null;
};
type StageAssignee = { id: number; name: string };
type Stage = {
    id: number;
    wbs_revision_id: number;
    parent_stage_id: number | null;
    code: string;
    title: string;
    weight_percent: string;
    budget_amount: string | null;
    status: string;
    planned_start_on: string | null;
    planned_finish_on: string | null;
    sort_order: number;
    assignee_user_id?: number | null;
    assignee_name?: string | null;
};
type ProgressReportItem = {
    stage_id: number;
    stage_code: string;
    stage_title: string;
    physical_progress_percent: string;
    financial_progress_percent: string | null;
    notes: string | null;
};
type ProgressReport = {
    id: number;
    report_number: string;
    correction_of_id: number | null;
    correction_of_report_number: string | null;
    wbs_revision_id: number;
    period_start: string;
    period_end: string;
    summary: string | null;
    status: string;
    weighted_physical_progress: string | null;
    weighted_financial_progress: string | null;
    rejection_reason?: string | null;
    rejected_at?: string | null;
    rejected_by?: number | null;
    rejected_by_name?: string | null;
    submitted_by_name?: string | null;
    approved_by_name?: string | null;
    items: ProgressReportItem[];
    planned_physical_progress?: string | null;
    physical_schedule_variance?: string | null;
};
type Valuation = {
    id: number;
    contract_id: number;
    contract_revision_id: number;
    valuation_number: string;
    valuation_type: string;
    currency: string;
    gross_amount: string;
    net_amount: string;
    retention_amount: string;
    received_amount: string;
    retention_released_at?: string | null;
    retention_release_note?: string | null;
    remaining_payable_amount: string;
    can_release_retention: boolean;
    has_active_correction: boolean;
    status: string;
    correction_of_id: number | null;
    correction_of_valuation_number?: string | null;
    cancelled_correction_of_id?: number | null;
};
type ValuationPayment = {
    id: number;
    valuation_id: number;
    valuation_number: string;
    amount: string;
    currency: string;
    received_at: string;
    note: string | null;
    financial_account_name: string;
    ledger_entry_id: number;
};
type LedgerEntryOption = {
    id: number;
    type: string;
    amount: string;
    currency: string;
    description: string;
    occurred_at: string;
    allocated_amount: string;
};
type DocumentRow = {
    id: number;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    created_at: string;
};
type DailyLog = {
    id: number;
    log_date: string;
    stage_id: number | null;
    work_description: string;
    issues: string | null;
    weather: string | null;
    workforce_count: number;
};
type ProgressItem = {
    stage_id: string;
    physical_progress_percent: string;
    financial_progress_percent: string;
    notes: string;
};
type Props = {
    workspaceId: number;
    project: Project;
    progress: {
        physical: string;
        financial: string;
        period_end: string;
    } | null;
    schedule: { is_delayed: boolean; planned_end: string | null };
    canManage: boolean;
    canManageFinance: boolean;
    canViewFinance: boolean;
    canViewPartnerDirectory: boolean;
    parties: Party[];
    financialAccounts: Account[];
    financialCategories: Category[];
    ledgerEntries: LedgerEntryOption[];
    financial: {
        income: string;
        expenses: string;
        profit: string;
        budget: string;
        currency: string;
    } | null;
    contracts: Contract[];
    contractRevisions: ContractRevision[];
    contractMilestones: ContractMilestone[];
    contractGuarantees: ContractGuarantee[];
    valuations: Valuation[];
    valuationPayments: ValuationPayment[];
    stages: Stage[];
    wbsStages: Stage[];
    stageAssignees: StageAssignee[];
    wbsRevisions: WbsRevision[];
    wbsStageChanges: WbsStageChange[];
    progressReports: ProgressReport[];
    progressTrend: ProgressReport[];
    documents: DocumentRow[];
    dailyLogs: DailyLog[];
    flash?: { success?: string };
    locale?: string;
};
type ContractForm = {
    contract_number: string;
    contract_type: 'main' | 'subcontract';
    counterparty_party_id: string;
    idempotency_key: string;
};
type ContractMilestoneForm = {
    title: string;
    amount: string;
    planned_on: string;
};
type RevisionForm = {
    contract_amount: string;
    currency: string;
    advance_percent: string;
    retention_percent: string;
    guarantee_amount: string;
    starts_on: string;
    ends_on: string;
    terms: string;
    change_summary: string;
    milestones: ContractMilestoneForm[];
    idempotency_key: string;
};
type GuaranteeForm = {
    contract_revision_id: string;
    contract_milestone_id: string;
    guarantee_type: 'advance' | 'performance' | 'retention' | 'other';
    instrument_type:
        | 'bank_guarantee'
        | 'cash'
        | 'check'
        | 'promissory_note'
        | 'other';
    reference_number: string;
    issuer_name: string;
    amount: string;
    document_id: string;
    issued_on: string;
    expires_on: string;
    notes: string;
    idempotency_key: string;
};
type StageEditForm = {
    parent_stage_id: string;
    title: string;
    weight_percent: string;
    budget_amount: string;
    planned_start_on: string;
    planned_finish_on: string;
    sort_order: string;
    idempotency_key: string;
};
type StageForm = {
    parent_stage_id: string;
    title: string;
    weight_percent: string;
    budget_amount: string;
    planned_start_on: string;
    planned_finish_on: string;
    sort_order: string;
    idempotency_key: string;
};
type WbsRevisionForm = {
    reason: string;
    idempotency_key: string;
};
type ProgressForm = {
    period_start: string;
    period_end: string;
    summary: string;
    correction_of_id: number | null;
    items: ProgressItem[];
    idempotency_key: string;
};
type DailyForm = {
    stage_id: string;
    log_date: string;
    work_description: string;
    issues: string;
    weather: string;
    workforce_count: string;
    idempotency_key: string;
};
type TransactionForm = {
    type: 'income' | 'expense';
    amount: string;
    currency: string;
    financial_account_id: string;
    category_id: string;
    description: string;
    occurred_at: string;
    idempotency_key: string;
};
type ValuationForm = {
    contract_revision_id: string;
    valuation_type: 'interim' | 'final';
    period_start: string;
    period_end: string;
    due_on: string;
    correction_of_id: string;
    advance_recovery: string;
    retention_amount: string;
    deductions_amount: string;
    items: {
        stage_id: string;
        contract_milestone_id: string;
        description: string;
        quantity: string;
        unit_rate: string;
    }[];
    idempotency_key: string;
};
type SettlementForm = {
    valuation_id: string;
    amount: string;
    financial_account_id: string;
    received_at: string;
    note: string;
    idempotency_key: string;
};
type RetentionReleaseForm = {
    release_note: string;
};
type AllocationForm = {
    ledger_entry_id: string;
    allocation_type: 'income' | 'expense';
    allocated_amount: string;
    currency: string;
    idempotency_key: string;
};

const key = (prefix: string) =>
    globalThis.crypto?.randomUUID?.() ??
    prefix + '-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const statusLabels: Record<string, string> = {
    superseded: 'نسخه پیشین',
    active: 'فعال',
    draft: 'پیش‌نویس',
    approved: 'تأییدشده',
    submitted: 'ارسال‌شده',
    rejected: 'برگشت‌خورده برای اصلاح',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
    settled: 'تسویه‌شده',
    partially_paid: 'تسویه جزئی',
    scheduled: 'برنامه‌ریزی‌شده',
    invoiced: 'صورتحساب‌شده',
    paid: 'پرداخت‌شده',
    overdue: 'سررسید گذشته',
    expired: 'منقضی‌شده',
    released: 'آزادشده',
    interim: 'موقت',
    final: 'قطعی',
};

function Field({
    label,
    value,
    onChange,
    type = 'text',
    required = false,
    min,
    max,
    step,
    placeholder,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    required?: boolean;
    min?: string;
    max?: string;
    step?: string;
    placeholder?: string;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            <Input
                type={type as 'date' | 'datetime-local' | 'time'}
                required={required}
                min={min}
                max={max}
                step={step}
                placeholder={placeholder}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </label>
    );
}
function SelectField({
    label,
    value,
    onChange,
    options,
    required = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            <select
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <option value="">انتخاب کنید</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}
function Empty({ children }: { children: string }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
function sendConfirmed(
    url: string,
    prefix: string,
    featureKey: string,
    confirmMessage: string,
    body: Record<string, unknown> = {},
): void {
    if (!window.confirm(confirmMessage)) return;

    router.post(
        url,
        { ...body, idempotency_key: key(prefix) },
        {
            preserveScroll: true,
            onSuccess: () => recordPlatformFeatureUse('projects', featureKey),
        },
    );
}

export default function ProjectShow() {
    const props = usePage().props as unknown as Props;
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const project = props.project;
    const base = '/workspaces/' + props.workspaceId + '/projects';
    const projectBase = base + '/' + project.id;
    const approvedStages = props.stages.filter(
        (stage) => stage.status === 'approved',
    );
    const leafStages = useMemo(
        () =>
            approvedStages.filter(
                (stage) =>
                    !approvedStages.some(
                        (child) => child.parent_stage_id === stage.id,
                    ),
            ),
        [props.stages],
    );
    const approvedWbsRevision = props.wbsRevisions.find(
        (revision) => revision.status === 'approved',
    );
    const draftWbsRevision = props.wbsRevisions.find(
        (revision) => revision.status === 'draft',
    );
    const approvedRevisions = props.contractRevisions.filter(
        (revision) => revision.status === 'approved',
    );

    const contractForm = useForm<ContractForm>({
        contract_number: '',
        contract_type: 'main',
        counterparty_party_id: '',
        idempotency_key: key('project-contract'),
    });
    const [selectedContract, setSelectedContract] = useState('');
    const [guaranteeContract, setGuaranteeContract] = useState(
        props.contracts[0] ? String(props.contracts[0].id) : '',
    );
    const guaranteeForm = useForm<GuaranteeForm>({
        contract_revision_id: '',
        contract_milestone_id: '',
        guarantee_type: 'performance',
        instrument_type: 'bank_guarantee',
        reference_number: '',
        issuer_name: '',
        amount: '',
        document_id: '',
        issued_on: new Date().toISOString().slice(0, 10),
        expires_on: '',
        notes: '',
        idempotency_key: key('project-guarantee'),
    });
    const guaranteeRevisions = approvedRevisions.filter(
        (revision) => revision.contract_id === Number(guaranteeContract),
    );
    const guaranteeMilestones = props.contractMilestones.filter(
        (milestone) =>
            milestone.contract_revision_id ===
            Number(guaranteeForm.data.contract_revision_id),
    );
    const revisionForm = useForm<RevisionForm>({
        contract_amount: '',
        currency: project.currency,
        advance_percent: '0',
        retention_percent: '0',
        guarantee_amount: '0',
        starts_on: '',
        ends_on: '',
        terms: '',
        change_summary: '',
        milestones: [],
        idempotency_key: key('project-revision'),
    });
    const guaranteeReleaseForm = useForm<{ release_note: string }>({
        release_note: '',
    });
    const wbsRevisionForm = useForm<WbsRevisionForm>({
        reason: '',
        idempotency_key: key('project-wbs-revision'),
    });
    const [editingStageId, setEditingStageId] = useState<number | null>(null);
    const [savingStageAssignmentId, setSavingStageAssignmentId] = useState<
        number | null
    >(null);
    const [stageAssignmentFeedback, setStageAssignmentFeedback] = useState<{
        stageId: number;
        state: 'saved' | 'failed';
    } | null>(null);
    const stageEditForm = useForm<StageEditForm>({
        parent_stage_id: '',
        title: '',
        weight_percent: '0',
        budget_amount: '0',
        planned_start_on: '',
        planned_finish_on: '',
        sort_order: '0',
        idempotency_key: key('project-stage-update'),
    });
    const stageForm = useForm<StageForm>({
        parent_stage_id: '',
        title: '',
        weight_percent: '0',
        budget_amount: '0',
        planned_start_on: '',
        planned_finish_on: '',
        sort_order: String(props.wbsStages.length),
        idempotency_key: key('project-stage'),
    });
    const progressForm = useForm<ProgressForm>({
        period_start: new Date().toISOString().slice(0, 10),
        period_end: new Date().toISOString().slice(0, 10),
        summary: '',
        correction_of_id: null,
        items: leafStages.map((stage) => ({
            stage_id: String(stage.id),
            physical_progress_percent: '0',
            financial_progress_percent: '0',
            notes: '',
        })),
        idempotency_key: key('project-progress'),
    });

    useEffect(() => {
        const expectedIds = leafStages.map((stage) => String(stage.id));
        const currentIds = progressForm.data.items.map((item) => item.stage_id);
        if (
            expectedIds.length !== currentIds.length ||
            expectedIds.some((id, index) => id !== currentIds[index])
        ) {
            progressForm.setData(
                'items',
                leafStages.map((stage) => ({
                    stage_id: String(stage.id),
                    physical_progress_percent: '0',
                    financial_progress_percent: '0',
                    notes: '',
                })),
            );
        }
    }, [leafStages]);
    const dailyForm = useForm<DailyForm>({
        stage_id: '',
        log_date: new Date().toISOString().slice(0, 10),
        work_description: '',
        issues: '',
        weather: '',
        workforce_count: '0',
        idempotency_key: key('project-daily'),
    });
    const transactionForm = useForm<TransactionForm>({
        type: 'expense',
        amount: '',
        currency: project.currency,
        financial_account_id: '',
        category_id: '',
        description: '',
        occurred_at: new Date().toISOString().slice(0, 16),
        idempotency_key: key('project-txn'),
    });
    const valuationForm = useForm<ValuationForm>({
        contract_revision_id: '',
        valuation_type: 'interim',
        period_start: new Date().toISOString().slice(0, 10),
        period_end: new Date().toISOString().slice(0, 10),
        due_on: '',
        correction_of_id: '',
        advance_recovery: '',
        retention_amount: '',
        deductions_amount: '0',
        items: [
            {
                stage_id: '',
                contract_milestone_id: '',
                description: '',
                quantity: '1',
                unit_rate: '',
            },
        ],
        idempotency_key: key('project-valuation'),
    });
    const settlementForm = useForm<SettlementForm>({
        valuation_id: '',
        amount: '',
        financial_account_id: '',
        received_at: new Date().toISOString().slice(0, 16),
        note: '',
        idempotency_key: key('project-settlement'),
    });
    const retentionReleaseForm = useForm<RetentionReleaseForm>({
        release_note: '',
    });
    const allocationForm = useForm<AllocationForm>({
        ledger_entry_id: '',
        allocation_type: 'expense',
        allocated_amount: '',
        currency: project.currency,
        idempotency_key: key('project-allocation'),
    });
    const documentForm = useForm<{
        file: File | null;
        progress_report_id: string;
        idempotency_key: string;
    }>({
        file: null,
        progress_report_id: '',
        idempotency_key: key('project-document'),
    });
    const [pendingDocumentFiles, setPendingDocumentFiles] = useState<File[]>(
        [],
    );
    const [documentBatchProgress, setDocumentBatchProgress] = useState<
        number | null
    >(null);

    function submitContract(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        contractForm.post(projectBase + '/contracts', {
            preserveScroll: true,
            onSuccess: () => {
                contractForm.reset('contract_number', 'counterparty_party_id');
                contractForm.setData(
                    'idempotency_key',
                    key('project-contract'),
                );
            },
        });
    }
    function submitRevision(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selectedContract) return;
        revisionForm.post(
            base + '/contracts/' + selectedContract + '/revisions',
            {
                preserveScroll: true,
                onSuccess: () => {
                    revisionForm.reset(
                        'contract_amount',
                        'starts_on',
                        'ends_on',
                        'terms',
                        'change_summary',
                        'milestones',
                    );
                    revisionForm.setData(
                        'idempotency_key',
                        key('project-revision'),
                    );
                },
            },
        );
    }

    function cloneApprovedRevision(revision: ContractRevision) {
        const milestones = props.contractMilestones
            .filter(
                (milestone) => milestone.contract_revision_id === revision.id,
            )
            .sort((left, right) => left.sequence - right.sequence)
            .map((milestone) => ({
                title: milestone.title,
                amount: milestone.amount,
                planned_on: milestone.planned_on ?? '',
            }));

        setSelectedContract(String(revision.contract_id));
        revisionForm.setData({
            contract_amount: revision.contract_amount,
            currency: revision.currency,
            advance_percent: revision.advance_percent,
            retention_percent: revision.retention_percent,
            guarantee_amount: revision.guarantee_amount,
            starts_on: revision.starts_on ?? '',
            ends_on: revision.ends_on ?? '',
            terms: revision.terms ?? '',
            change_summary: '',
            milestones,
            idempotency_key: key('project-revision'),
        });
    }

    function submitGuarantee(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!guaranteeContract || !guaranteeForm.data.contract_revision_id)
            return;
        guaranteeForm.post(
            base + '/contracts/' + guaranteeContract + '/guarantees',
            {
                preserveScroll: true,
                onSuccess: () => {
                    guaranteeForm.reset(
                        'reference_number',
                        'issuer_name',
                        'amount',
                        'document_id',
                        'contract_milestone_id',
                        'expires_on',
                        'notes',
                    );
                    guaranteeForm.setData(
                        'idempotency_key',
                        key('project-guarantee'),
                    );
                },
            },
        );
    }
    function releaseGuarantee(guaranteeId: number) {
        guaranteeReleaseForm.setData('release_note', '');
        guaranteeReleaseForm.post(
            base + '/guarantees/' + guaranteeId + '/release',
            {
                preserveScroll: true,
            },
        );
    }
    function submitWbsRevision(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        wbsRevisionForm.post(projectBase + '/wbs-revisions', {
            preserveScroll: true,
            onSuccess: () => {
                wbsRevisionForm.reset('reason');
                wbsRevisionForm.setData(
                    'idempotency_key',
                    key('project-wbs-revision'),
                );
            },
        });
    }
    function beginStageEdit(stage: Stage) {
        setEditingStageId(stage.id);
        stageEditForm.setData({
            parent_stage_id:
                stage.parent_stage_id === null
                    ? ''
                    : String(stage.parent_stage_id),
            title: stage.title,
            weight_percent: stage.weight_percent,
            budget_amount: stage.budget_amount ?? '0',
            planned_start_on: stage.planned_start_on ?? '',
            planned_finish_on: stage.planned_finish_on ?? '',
            sort_order: String(stage.sort_order),
            idempotency_key: key('project-stage-update'),
        });
    }
    function submitStageEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (editingStageId === null) return;
        stageEditForm.patch(projectBase + '/stages/' + editingStageId, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingStageId(null);
                stageEditForm.setData(
                    'idempotency_key',
                    key('project-stage-update'),
                );
            },
        });
    }
    function updateStageAssignee(stage: Stage, value: string) {
        if (savingStageAssignmentId !== null) return;

        setSavingStageAssignmentId(stage.id);
        setStageAssignmentFeedback(null);
        router.patch(
            projectBase + '/stages/' + stage.id + '/assignee',
            { assignee_user_id: value === '' ? null : Number(value) },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStageAssignmentFeedback({
                        stageId: stage.id,
                        state: 'saved',
                    }),
                onError: () =>
                    setStageAssignmentFeedback({
                        stageId: stage.id,
                        state: 'failed',
                    }),
                onFinish: () => setSavingStageAssignmentId(null),
            },
        );
    }
    function submitStage(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        stageForm.post(projectBase + '/stages', {
            preserveScroll: true,
            onSuccess: () => {
                stageForm.reset(
                    'parent_stage_id',
                    'title',
                    'planned_start_on',
                    'planned_finish_on',
                );
                stageForm.setData('idempotency_key', key('project-stage'));
            },
        });
    }
    function submitProgress(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        progressForm.post(projectBase + '/progress', {
            preserveScroll: true,
            onSuccess: () => {
                progressForm.reset('summary');
                progressForm.setData('correction_of_id', null);
                progressForm.setData(
                    'idempotency_key',
                    key('project-progress'),
                );
            },
        });
    }
    function cloneRejectedProgressReport(report: ProgressReport) {
        const correctedItems = leafStages.map((stage) => {
            const previous = report.items.find(
                (item) => item.stage_code === stage.code,
            );

            return {
                stage_id: String(stage.id),
                physical_progress_percent:
                    previous?.physical_progress_percent ?? '0',
                financial_progress_percent:
                    previous?.financial_progress_percent ?? '0',
                notes: previous?.notes ?? '',
            };
        });

        progressForm.setData('period_start', report.period_start);
        progressForm.setData('period_end', report.period_end);
        progressForm.setData('correction_of_id', report.id);
        progressForm.setData(
            'summary',
            'اصلاح گزارش ' +
                report.report_number +
                (report.summary ? ': ' + report.summary : ''),
        );
        progressForm.setData('items', correctedItems);
        progressForm.setData('idempotency_key', key('project-progress'));

        document.getElementById('progress-report-form')?.scrollIntoView({
            behavior: 'smooth',
            block: 'start',
        });
    }

    function submitDaily(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        dailyForm.post(projectBase + '/daily-logs', {
            preserveScroll: true,
            onSuccess: () => {
                dailyForm.reset('work_description', 'issues', 'weather');
                dailyForm.setData('idempotency_key', key('project-daily'));
            },
        });
    }
    function submitTransaction(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        transactionForm.post(projectBase + '/transactions', {
            preserveScroll: true,
            onSuccess: () => {
                transactionForm.reset('amount', 'description');
                transactionForm.setData('idempotency_key', key('project-txn'));
            },
        });
    }
    function submitValuation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const contract = props.contractRevisions.find(
            (revision) =>
                revision.id === Number(valuationForm.data.contract_revision_id),
        );
        if (!contract) return;
        valuationForm.post(
            base +
                '/' +
                project.id +
                '/contracts/' +
                contract.contract_id +
                '/valuations',
            {
                preserveScroll: true,
                onSuccess: () => {
                    valuationForm.reset(
                        'contract_revision_id',
                        'due_on',
                        'correction_of_id',
                        'items',
                    );
                    valuationForm.setData('items', [
                        {
                            stage_id: '',
                            contract_milestone_id: '',
                            description: '',
                            quantity: '1',
                            unit_rate: '',
                        },
                    ]);
                    valuationForm.setData(
                        'idempotency_key',
                        key('project-valuation'),
                    );
                },
            },
        );
    }
    function submitRetentionRelease(
        event: FormEvent<HTMLFormElement>,
        valuationId: number,
    ) {
        event.preventDefault();
        retentionReleaseForm.post(
            base + '/valuations/' + valuationId + '/retention/release',
            {
                preserveScroll: true,
                onSuccess: () => retentionReleaseForm.reset('release_note'),
            },
        );
    }
    function submitSettlement(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!settlementForm.data.valuation_id) return;
        settlementForm.post(
            base +
                '/valuations/' +
                settlementForm.data.valuation_id +
                '/settlements',
            {
                preserveScroll: true,
                onSuccess: () => {
                    settlementForm.reset('amount', 'note');
                    settlementForm.setData(
                        'idempotency_key',
                        key('project-settlement'),
                    );
                },
            },
        );
    }
    function submitAllocation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!allocationForm.data.ledger_entry_id) return;
        allocationForm.post(
            projectBase +
                '/ledger-entries/' +
                allocationForm.data.ledger_entry_id +
                '/allocate',
            {
                preserveScroll: true,
                onSuccess: () => {
                    allocationForm.reset('ledger_entry_id', 'allocated_amount');
                    allocationForm.setData(
                        'idempotency_key',
                        key('project-allocation'),
                    );
                },
            },
        );
    }
    async function submitDocument(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (documentForm.processing || pendingDocumentFiles.length === 0)
            return;

        const files = pendingDocumentFiles;
        const totalBytes = files.reduce((total, file) => total + file.size, 0);
        let uploadedBytes = 0;
        setDocumentBatchProgress(0);

        try {
            for (let index = 0; index < files.length; index += 1) {
                const file = files[index];
                let succeeded = false;
                documentForm.clearErrors();
                documentForm.transform((data) => ({
                    ...data,
                    file,
                    idempotency_key: key('project-document'),
                }));

                await new Promise<void>((resolve) => {
                    documentForm.post(projectBase + '/documents', {
                        forceFormData: true,
                        preserveScroll: true,
                        onProgress: (progress) => {
                            const currentBytes =
                                uploadedBytes +
                                (file.size * (progress?.percentage ?? 0)) / 100;
                            setDocumentBatchProgress(
                                totalBytes > 0
                                    ? Math.min(
                                          100,
                                          Math.round(
                                              (currentBytes / totalBytes) * 100,
                                          ),
                                      )
                                    : 0,
                            );
                        },
                        onSuccess: () => {
                            succeeded = true;
                        },
                        onFinish: () => resolve(),
                    });
                });

                if (!succeeded) {
                    setPendingDocumentFiles(files.slice(index));
                    return;
                }

                uploadedBytes += file.size;
                setPendingDocumentFiles(files.slice(index + 1));
                setDocumentBatchProgress(
                    totalBytes > 0
                        ? Math.min(
                              100,
                              Math.round((uploadedBytes / totalBytes) * 100),
                          )
                        : 100,
                );
            }

            documentForm.reset();
            documentForm.setData('idempotency_key', key('project-document'));
            setPendingDocumentFiles([]);
        } finally {
            setDocumentBatchProgress(null);
        }
    }

    return (
        <>
            <Head title={project.title + ' · پروژه'} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--projects mx-auto max-w-7xl min-w-0 space-y-6 p-4 pb-12 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>{project.title}</>}
                                    description={<>{project.location ?? 'محل پروژه ثبت نشده'} ·{' '}
                                        {project.starts_on
                                            ? formatPersianDate(project.starts_on)
                                            : 'شروع نامشخص'}{' '}
                                        تا{' '}
                                        {project.ends_on
                                            ? formatPersianDate(project.ends_on)
                                            : 'پایان نامشخص'}</>}
                                    backAction={<>
                <Link
                                        href={base}
                                        className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                    >
                                        <ArrowRight className="size-4" />
                                        بازگشت به فهرست پروژه‌ها
                                    </Link>
                </>}
                                    dataTourTarget="project-overview"
                                    actions={<>
                <div className="flex flex-wrap items-center gap-2">
                                        <BriefcaseBusiness className="size-6 text-primary" />
                                        
                                        <Badge variant="outline">{project.code}</Badge>
                                        {props.schedule.is_delayed && (
                                            <Badge variant="destructive">دارای تأخیر</Badge>
                                        )}
                                    </div>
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

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                پیشرفت فیزیکی تأییدشده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {props.progress?.physical ?? '—'}
                                {props.progress ? '%' : ''}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {props.progress?.period_end ??
                                    'گزارشی تأیید نشده'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                پیشرفت مالی تأییدشده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {props.progress?.financial ?? '—'}
                                {props.progress ? '%' : ''}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                بودجه پروژه
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {props.canViewFinance
                                    ? project.budget_amount +
                                      ' ' +
                                      project.currency
                                    : 'محرمانه'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                پایان برنامه‌ای
                            </p>
                            <p className="mt-1 text-lg font-bold">
                                {props.schedule.planned_end ?? 'تعیین نشده'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {props.schedule.is_delayed
                                    ? 'از تاریخ پایان عبور شده است'
                                    : 'در بازه برنامه‌ای'}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {props.canViewFinance && props.financial && (
                    <Card>
                        <CardHeader>
                            <CardTitle>خلاصه مالی پروژه</CardTitle>
                            <CardDescription>
                                ارقام از تخصیص اسناد دفترکل مشترک و سندهای
                                معکوس‌شده محاسبه می‌شوند.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-lg border p-4">
                                <p className="text-xs text-muted-foreground">
                                    درآمد خالص
                                </p>
                                <p className="mt-1 text-xl font-bold tabular-nums">
                                    {props.financial.income} {project.currency}
                                </p>
                            </div>
                            <div className="rounded-lg border p-4">
                                <p className="text-xs text-muted-foreground">
                                    هزینه خالص
                                </p>
                                <p className="mt-1 text-xl font-bold tabular-nums">
                                    {props.financial.expenses}{' '}
                                    {project.currency}
                                </p>
                            </div>
                            <div className="rounded-lg border p-4">
                                <p className="text-xs text-muted-foreground">
                                    سود / زیان
                                </p>
                                <p className="mt-1 text-xl font-bold tabular-nums">
                                    {props.financial.profit} {project.currency}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {props.canManageFinance && (
                    <div className="grid gap-5 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    ثبت قرارداد اصلی یا پیمان جزء
                                </CardTitle>
                                <CardDescription>
                                    طرف حساب‌ها از فهرست مشتریان و تأمین‌کنندگان
                                    همین Workspace انتخاب می‌شوند.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitContract}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <Field
                                        label="شماره قرارداد"
                                        required
                                        value={
                                            contractForm.data.contract_number
                                        }
                                        onChange={(v) =>
                                            contractForm.setData(
                                                'contract_number',
                                                v,
                                            )
                                        }
                                    />
                                    <SelectField
                                        label="نوع قرارداد"
                                        value={contractForm.data.contract_type}
                                        onChange={(v) =>
                                            contractForm.setData(
                                                'contract_type',
                                                v as ContractForm['contract_type'],
                                            )
                                        }
                                        options={[
                                            {
                                                value: 'main',
                                                label: 'قرارداد اصلی با کارفرما',
                                            },
                                            {
                                                value: 'subcontract',
                                                label: 'قرارداد پیمانکار جزء',
                                            },
                                        ]}
                                    />
                                    {!props.canViewPartnerDirectory && (
                                        <p className="text-xs text-muted-foreground sm:col-span-2">
                                            فقط طرف‌حساب‌های مرتبط و فعال همین
                                            پروژه نمایش داده می‌شوند. برای افزودن
                                            طرف‌حساب جدید، مدیر فضای کاری باید آن
                                            را ثبت و به پروژه متصل کند.
                                        </p>
                                    )}
                                    <SelectField
                                        label="طرف قرارداد"
                                        required
                                        value={
                                            contractForm.data
                                                .counterparty_party_id
                                        }
                                        onChange={(v) =>
                                            contractForm.setData(
                                                'counterparty_party_id',
                                                v,
                                            )
                                        }
                                        options={props.parties
                                            .filter((party) =>
                                                contractForm.data
                                                    .contract_type === 'main'
                                                    ? [
                                                          'customer',
                                                          'both',
                                                      ].includes(party.type)
                                                    : [
                                                          'supplier',
                                                          'both',
                                                      ].includes(party.type),
                                            )
                                            .map((party) => ({
                                                value: String(party.id),
                                                label: party.name,
                                            }))}
                                    />
                                    <div className="flex items-end">
                                        <Button
                                            disabled={contractForm.processing}
                                        >
                                            ثبت قرارداد
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle>نسخه و الحاقیه قرارداد</CardTitle>
                                <CardDescription>
                                    هر نسخه مستقل ذخیره و جداگانه تأیید می‌شود؛
                                    نسخه پیشین بازنویسی نمی‌شود. مبلغ هر نسخه،
                                    مبلغ کامل قرارداد پس از اصلاح است، نه مبلغ
                                    افزایشی الحاقیه.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitRevision}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <SelectField
                                        label="قرارداد"
                                        required
                                        value={selectedContract}
                                        onChange={setSelectedContract}
                                        options={props.contracts.map(
                                            (contract) => ({
                                                value: String(contract.id),
                                                label:
                                                    contract.contract_number +
                                                    (contract.contract_type ===
                                                    'main'
                                                        ? ' · اصلی'
                                                        : ' · پیمان جزء'),
                                            }),
                                        )}
                                    />
                                    <div className="space-y-1">
                                        <Field
                                            label={
                                                'مبلغ کامل قرارداد پس از اصلاح (' +
                                                project.currency +
                                                ')'
                                            }
                                            required
                                            type="number"
                                            min="0.0001"
                                            step="0.0001"
                                            value={
                                                revisionForm.data
                                                    .contract_amount
                                            }
                                            onChange={(v) =>
                                                revisionForm.setData(
                                                    'contract_amount',
                                                    v,
                                                )
                                            }
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            سقف پیش‌پرداخت نسخه جدید نباید از
                                            مبالغ قبلاً مستهلک‌شده کمتر باشد.
                                        </p>
                                    </div>
                                    <Field
                                        label="درصد پیش‌پرداخت"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.0001"
                                        value={
                                            revisionForm.data.advance_percent
                                        }
                                        onChange={(v) =>
                                            revisionForm.setData(
                                                'advance_percent',
                                                v,
                                            )
                                        }
                                    />
                                    <Field
                                        label="درصد سپرده حسن انجام کار"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.0001"
                                        value={
                                            revisionForm.data.retention_percent
                                        }
                                        onChange={(v) =>
                                            revisionForm.setData(
                                                'retention_percent',
                                                v,
                                            )
                                        }
                                    />
                                    <Field
                                        label="مبلغ تضمین"
                                        type="number"
                                        min="0"
                                        step="0.0001"
                                        value={
                                            revisionForm.data.guarantee_amount
                                        }
                                        onChange={(v) =>
                                            revisionForm.setData(
                                                'guarantee_amount',
                                                v,
                                            )
                                        }
                                    />
                                    <Field
                                        label="تاریخ شروع"
                                        type="date"
                                        value={revisionForm.data.starts_on}
                                        onChange={(v) =>
                                            revisionForm.setData('starts_on', v)
                                        }
                                    />
                                    <Field
                                        label="تاریخ پایان"
                                        type="date"
                                        value={revisionForm.data.ends_on}
                                        onChange={(v) =>
                                            revisionForm.setData('ends_on', v)
                                        }
                                    />
                                    <Field
                                        label="خلاصه تغییر / الحاقیه"
                                        required={approvedRevisions.some(
                                            (revision) =>
                                                revision.contract_id ===
                                                Number(selectedContract),
                                        )}
                                        value={revisionForm.data.change_summary}
                                        onChange={(v) =>
                                            revisionForm.setData(
                                                'change_summary',
                                                v,
                                            )
                                        }
                                    />
                                    <div className="sm:col-span-2">
                                        <Label htmlFor="contract-terms">
                                            شرایط قرارداد
                                        </Label>
                                        <textarea
                                            id="contract-terms"
                                            value={revisionForm.data.terms}
                                            onChange={(event) =>
                                                revisionForm.setData(
                                                    'terms',
                                                    event.target.value,
                                                )
                                            }
                                            className="min-h-24 w-full rounded-md border border-input bg-background p-3 text-sm"
                                        />
                                    </div>
                                    <div className="space-y-3 rounded-lg border p-3 sm:col-span-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="font-medium">
                                                    برنامه پرداخت‌های مرحله‌ای
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    مجموع مبالغ مراحل نباید از
                                                    مبلغ همین نسخه قرارداد بیشتر
                                                    شود؛ کنترل نهایی در سرور
                                                    انجام می‌شود.
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    revisionForm.setData(
                                                        'milestones',
                                                        [
                                                            ...revisionForm.data
                                                                .milestones,
                                                            {
                                                                title: '',
                                                                amount: '',
                                                                planned_on: '',
                                                            },
                                                        ],
                                                    )
                                                }

                                                className="min-h-11"
                                            >
                                                افزودن مرحله پرداخت
                                            </Button>
                                        </div>
                                        {revisionForm.data.milestones.length ===
                                            0 && (
                                            <p className="rounded-md border border-dashed p-3 text-center text-xs text-muted-foreground">
                                                برای این نسخه پرداخت مرحله‌ای
                                                تعریف نشده است.
                                            </p>
                                        )}
                                        {revisionForm.data.milestones.map(
                                            (milestone, index) => (
                                                <div
                                                    key={index}
                                                    className="grid gap-3 rounded-md bg-muted/30 p-3 sm:grid-cols-[1.4fr_1fr_1fr_auto]"
                                                >
                                                    <Field
                                                        label="عنوان مرحله پرداخت"
                                                        required
                                                        value={milestone.title}
                                                        onChange={(value) =>
                                                            revisionForm.setData(
                                                                'milestones',
                                                                revisionForm.data.milestones.map(
                                                                    (item, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...item,
                                                                                  title: value,
                                                                              }
                                                                            : item,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                    <Field
                                                        label={
                                                            'مبلغ (' +
                                                            project.currency +
                                                            ')'
                                                        }
                                                        required
                                                        type="number"
                                                        min="0.0001"
                                                        step="0.0001"
                                                        value={milestone.amount}
                                                        onChange={(value) =>
                                                            revisionForm.setData(
                                                                'milestones',
                                                                revisionForm.data.milestones.map(
                                                                    (item, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...item,
                                                                                  amount: value,
                                                                              }
                                                                            : item,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                    <Field
                                                        label="تاریخ برنامه‌ای"
                                                        type="date"
                                                        value={
                                                            milestone.planned_on
                                                        }
                                                        onChange={(value) =>
                                                            revisionForm.setData(
                                                                'milestones',
                                                                revisionForm.data.milestones.map(
                                                                    (item, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...item,
                                                                                  planned_on:
                                                                                      value,
                                                                              }
                                                                            : item,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                    <div className="flex items-end">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() =>
                                                                revisionForm.setData(
                                                                    'milestones',
                                                                    revisionForm.data.milestones.filter(
                                                                        (
                                                                            _,
                                                                            i,
                                                                        ) =>
                                                                            i !==
                                                                            index,
                                                                    ),
                                                                )
                                                            }

                                                            className="min-h-11"
                                                        >
                                                            حذف
                                                        </Button>
                                                    </div>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                    <div className="sm:col-span-2">
                                        <InputError
                                            message={
                                                revisionForm.errors
                                                    .contract_amount ||
                                                revisionForm.errors
                                                    .advance_percent ||
                                                revisionForm.errors
                                                    .retention_percent ||
                                                revisionForm.errors
                                                    .change_summary ||
                                                revisionForm.errors
                                                    .milestones ||
                                                (
                                                    revisionForm.errors as unknown as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                ).contract_revision ||
                                                (
                                                    revisionForm.errors as unknown as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                ).contract_id ||
                                                (
                                                    revisionForm.errors as unknown as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                ).currency ||
                                                (
                                                    revisionForm.errors as unknown as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                ).idempotency_key
                                            }
                                        />
                                        <Button
                                            disabled={
                                                revisionForm.processing ||
                                                !selectedContract
                                            }
                                        >
                                            {revisionForm.processing
                                                ? 'در حال ثبت…'
                                                : 'ثبت نسخه پیش‌نویس'}
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>قراردادها و نسخه‌های مصوب</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {props.contracts.length === 0 ? (
                            <Empty>قراردادی ثبت نشده است.</Empty>
                        ) : (
                            props.contracts.map((contract) => (
                                <div
                                    key={contract.id}
                                    className="space-y-2 rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <div>
                                            <p className="font-semibold">
                                                {contract.contract_number}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {contract.contract_type ===
                                                'main'
                                                    ? 'قرارداد اصلی'
                                                    : 'پیمان جزء'}{' '}
                                                · طرف حساب #
                                                {contract.counterparty_party_id}
                                            </p>
                                        </div>
                                        <Badge variant="secondary">
                                            {statusLabels[contract.status] ??
                                                contract.status}
                                        </Badge>
                                    </div>
                                    {props.contractRevisions
                                        .filter(
                                            (revision) =>
                                                revision.contract_id ===
                                                contract.id,
                                        )
                                        .map((revision) => {
                                            const previousRevision =
                                                props.contractRevisions
                                                    .filter(
                                                        (candidate) =>
                                                            candidate.contract_id ===
                                                                revision.contract_id &&
                                                            candidate.revision_number <
                                                                revision.revision_number,
                                                    )
                                                    .sort(
                                                        (left, right) =>
                                                            right.revision_number -
                                                            left.revision_number,
                                                    )[0] ?? null;

                                            return (
                                                <div
                                                    key={revision.id}
                                                    className="flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-sm"
                                                >
                                                    <div className="min-w-0">
                                                        <p>
                                                            نسخه{' '}
                                                            {revision.revision_number.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            ·{' '}
                                                            {
                                                                revision.contract_amount
                                                            }{' '}
                                                            {revision.currency}{' '}
                                                            · پیش‌پرداخت{' '}
                                                            {
                                                                revision.advance_percent
                                                            }
                                                            % · سپرده{' '}
                                                            {
                                                                revision.retention_percent
                                                            }
                                                            %
                                                        </p>
                                                        {revision.change_summary && (
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                شرح اصلاحیه:{' '}
                                                                {
                                                                    revision.change_summary
                                                                }
                                                            </p>
                                                        )}
                                                        {revision.terms && (
                                                            <details className="mt-1 text-xs">
                                                                <summary className="cursor-pointer font-medium">
                                                                    مشاهده شرایط
                                                                    این نسخه
                                                                </summary>
                                                                <p className="mt-2 rounded-md bg-muted/30 p-2 whitespace-pre-wrap text-muted-foreground">
                                                                    {
                                                                        revision.terms
                                                                    }
                                                                </p>
                                                            </details>
                                                        )}
                                                        {previousRevision && (
                                                            <div className="mt-2 rounded-lg bg-muted/30 p-3">
                                                                <p className="mb-2 text-xs font-semibold">
                                                                    مقایسه با
                                                                    نسخه قبلی
                                                                    (نسخه{' '}
                                                                    {previousRevision.revision_number.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    )
                                                                </p>
                                                                <div className="grid gap-2 text-xs sm:grid-cols-2 lg:grid-cols-3">
                                                                    <div>
                                                                        <p className="text-muted-foreground">
                                                                            مبلغ
                                                                            قرارداد
                                                                        </p>
                                                                        <p className="tabular-nums">
                                                                            قبلی:{' '}
                                                                            {
                                                                                previousRevision.contract_amount
                                                                            }{' '}
                                                                            {
                                                                                previousRevision.currency
                                                                            }
                                                                        </p>
                                                                        <p className="font-medium tabular-nums">
                                                                            جدید:{' '}
                                                                            {
                                                                                revision.contract_amount
                                                                            }{' '}
                                                                            {
                                                                                revision.currency
                                                                            }
                                                                        </p>
                                                                    </div>
                                                                    <div>
                                                                        <p className="text-muted-foreground">
                                                                            درصد
                                                                            پیش‌پرداخت
                                                                        </p>
                                                                        <p>
                                                                            قبلی:{' '}
                                                                            {
                                                                                previousRevision.advance_percent
                                                                            }
                                                                            %
                                                                        </p>
                                                                        <p className="font-medium">
                                                                            جدید:{' '}
                                                                            {
                                                                                revision.advance_percent
                                                                            }
                                                                            %
                                                                        </p>
                                                                    </div>
                                                                    <div>
                                                                        <p className="text-muted-foreground">
                                                                            درصد
                                                                            سپرده
                                                                        </p>
                                                                        <p>
                                                                            قبلی:{' '}
                                                                            {
                                                                                previousRevision.retention_percent
                                                                            }
                                                                            %
                                                                        </p>
                                                                        <p className="font-medium">
                                                                            جدید:{' '}
                                                                            {
                                                                                revision.retention_percent
                                                                            }
                                                                            %
                                                                        </p>
                                                                    </div>
                                                                    <div>
                                                                        <p className="text-muted-foreground">
                                                                            سقف
                                                                            ضمانت
                                                                        </p>
                                                                        <p className="tabular-nums">
                                                                            قبلی:{' '}
                                                                            {
                                                                                previousRevision.guarantee_amount
                                                                            }{' '}
                                                                            {
                                                                                previousRevision.currency
                                                                            }
                                                                        </p>
                                                                        <p className="font-medium tabular-nums">
                                                                            جدید:{' '}
                                                                            {
                                                                                revision.guarantee_amount
                                                                            }{' '}
                                                                            {
                                                                                revision.currency
                                                                            }
                                                                        </p>
                                                                    </div>
                                                                    <div>
                                                                        <p className="text-muted-foreground">
                                                                            شروع
                                                                            قرارداد
                                                                        </p>
                                                                        <p>
                                                                            قبلی:{' '}
                                                                            {previousRevision.starts_on
                                                                                ? formatPersianDate(
                                                                                      previousRevision.starts_on,
                                                                                  )
                                                                                : 'ثبت نشده'}
                                                                        </p>
                                                                        <p className="font-medium">
                                                                            جدید:{' '}
                                                                            {revision.starts_on
                                                                                ? formatPersianDate(
                                                                                      revision.starts_on,
                                                                                  )
                                                                                : 'ثبت نشده'}
                                                                        </p>
                                                                    </div>
                                                                    <div>
                                                                        <p className="text-muted-foreground">
                                                                            پایان
                                                                            قرارداد
                                                                        </p>
                                                                        <p>
                                                                            قبلی:{' '}
                                                                            {previousRevision.ends_on
                                                                                ? formatPersianDate(
                                                                                      previousRevision.ends_on,
                                                                                  )
                                                                                : 'ثبت نشده'}
                                                                        </p>
                                                                        <p className="font-medium">
                                                                            جدید:{' '}
                                                                            {revision.ends_on
                                                                                ? formatPersianDate(
                                                                                      revision.ends_on,
                                                                                  )
                                                                                : 'ثبت نشده'}
                                                                        </p>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        )}
                                                        {props.contractMilestones.filter(
                                                            (milestone) =>
                                                                milestone.contract_revision_id ===
                                                                revision.id,
                                                        ).length > 0 && (
                                                            <div className="mt-2 flex flex-wrap gap-2">
                                                                {props.contractMilestones
                                                                    .filter(
                                                                        (
                                                                            milestone,
                                                                        ) =>
                                                                            milestone.contract_revision_id ===
                                                                            revision.id,
                                                                    )
                                                                    .map(
                                                                        (
                                                                            milestone,
                                                                        ) => (
                                                                            <div
                                                                                key={
                                                                                    milestone.id
                                                                                }
                                                                                className="min-w-[220px] flex-1 rounded-lg border p-3"
                                                                            >
                                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                                    <p className="text-sm font-medium">
                                                                                        {milestone.sequence.toLocaleString(
                                                                                            'fa-IR',
                                                                                        )}
                                                                                        .{' '}
                                                                                        {
                                                                                            milestone.title
                                                                                        }
                                                                                    </p>
                                                                                    <Badge
                                                                                        variant={
                                                                                            milestone.status ===
                                                                                            'paid'
                                                                                                ? 'default'
                                                                                                : milestone.status ===
                                                                                                    'overdue'
                                                                                                  ? 'destructive'
                                                                                                  : 'secondary'
                                                                                        }
                                                                                    >
                                                                                        {statusLabels[
                                                                                            milestone
                                                                                                .status
                                                                                        ] ??
                                                                                            milestone.status}
                                                                                    </Badge>
                                                                                </div>
                                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                                    سقف{' '}
                                                                                    {
                                                                                        milestone.amount
                                                                                    }{' '}
                                                                                    {
                                                                                        revision.currency
                                                                                    }{' '}
                                                                                    ·
                                                                                    سررسید{' '}
                                                                                    {milestone.planned_on
                                                                                        ? formatPersianDate(
                                                                                              milestone.planned_on,
                                                                                          )
                                                                                        : 'بدون تاریخ'}
                                                                                </p>
                                                                                <div className="mt-3 grid grid-cols-2 gap-2 text-xs">
                                                                                    <div>
                                                                                        <p className="text-muted-foreground">
                                                                                            صورتحساب‌شده
                                                                                        </p>
                                                                                        <strong className="tabular-nums">
                                                                                            {
                                                                                                milestone.invoiced_amount
                                                                                            }
                                                                                        </strong>
                                                                                    </div>
                                                                                    <div>
                                                                                        <p className="text-muted-foreground">
                                                                                            دریافت‌شده
                                                                                        </p>
                                                                                        <strong className="tabular-nums">
                                                                                            {
                                                                                                milestone.paid_amount
                                                                                            }
                                                                                        </strong>
                                                                                    </div>
                                                                                    <div>
                                                                                        <p className="text-muted-foreground">
                                                                                            باقی‌مانده
                                                                                            قابل
                                                                                            صورتحساب
                                                                                        </p>
                                                                                        <strong className="tabular-nums">
                                                                                            {
                                                                                                milestone.remaining_to_invoice
                                                                                            }
                                                                                        </strong>
                                                                                    </div>
                                                                                    <div>
                                                                                        <p className="text-muted-foreground">
                                                                                            مانده
                                                                                            قرارداد
                                                                                        </p>
                                                                                        <strong className="tabular-nums">
                                                                                            {
                                                                                                milestone.balance_amount
                                                                                            }
                                                                                        </strong>
                                                                                    </div>
                                                                                </div>
                                                                                <p className="mt-2 text-xs text-muted-foreground">
                                                                                    دریافتنی
                                                                                    فعلی:{' '}
                                                                                    <strong className="tabular-nums">
                                                                                        {
                                                                                            milestone.remaining_to_receive
                                                                                        }
                                                                                    </strong>{' '}
                                                                                    {
                                                                                        revision.currency
                                                                                    }
                                                                                </p>
                                                                            </div>
                                                                        ),
                                                                    )}
                                                            </div>
                                                        )}
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <Badge
                                                            variant={
                                                                revision.status ===
                                                                'approved'
                                                                    ? 'default'
                                                                    : 'secondary'
                                                            }
                                                        >
                                                            {statusLabels[
                                                                revision.status
                                                            ] ??
                                                                revision.status}
                                                        </Badge>
                                                        {props.canManageFinance &&
                                                            revision.status ===
                                                                'approved' &&
                                                            !props.contractRevisions.some(
                                                                (candidate) =>
                                                                    candidate.contract_id ===
                                                                        revision.contract_id &&
                                                                    candidate.status ===
                                                                        'draft',
                                                            ) && (
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        cloneApprovedRevision(
                                                                            revision,
                                                                        )
                                                                    }

                                                                    className="min-h-11"
                                                                >
                                                                    ایجاد اصلاحیه
                                                                    از این نسخه
                                                                </Button>
                                                            )}
                                                        {props.canManageFinance &&
                                                            revision.status ===
                                                                'draft' && (
                                                                <>
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() =>
                                                                            sendConfirmed(
                                                                                base +
                                                                                    '/contract-revisions/' +
                                                                                    revision.id +
                                                                                    '/approve',
                                                                                'contract-approve',
                                                                                'projects.contract_revision.approve',
                                                                                translate(
                                                                                    locale,
                                                                                    'projects.confirm.approveContractRevision',
                                                                                    {
                                                                                        revision:
                                                                                            revision.revision_number,
                                                                                    },
                                                                                ),
                                                                            )
                                                                        }

                                                                        className="min-h-11"
                                                                    >
                                                                        تأیید
                                                                        نسخه
                                                                    </Button>
                                                                    <Button
                                                                        size="sm"
                                                                        variant="ghost"
                                                                        onClick={() => {
                                                                            if (
                                                                                window.confirm(
                                                                                    'این پیش‌نویس لغو شود؟ سابقه آن حفظ می‌شود و می‌توانید نسخه جدیدی بسازید.',
                                                                                )
                                                                            ) {
                                                                                router.post(
                                                                                    base +
                                                                                        '/contract-revisions/' +
                                                                                        revision.id +
                                                                                        '/cancel',
                                                                                    {},
                                                                                    {
                                                                                        preserveScroll: true,
                                                                                    },
                                                                                );
                                                                            }
                                                                        }}

                                                                        className="min-h-11"
                                                                    >
                                                                        لغو
                                                                        پیش‌نویس
                                                                    </Button>
                                                                </>
                                                            )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>ضمانت‌نامه‌ها و آزادسازی</CardTitle>
                        <CardDescription>
                            سقف مبلغ ضمانت با نسخه مصوب قرارداد کنترل می‌شود؛
                            ضمانت‌های منقضی و آزادشده در سوابق باقی می‌مانند.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {props.canManageFinance && (
                            <form
                                onSubmit={submitGuarantee}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <SelectField
                                    label="قرارداد"
                                    required
                                    value={guaranteeContract}
                                    onChange={(value) => {
                                        setGuaranteeContract(value);
                                        guaranteeForm.setData({
                                            ...guaranteeForm.data,
                                            contract_revision_id: '',
                                            contract_milestone_id: '',
                                        });
                                    }}
                                    options={props.contracts.map(
                                        (contract) => ({
                                            value: String(contract.id),
                                            label: contract.contract_number,
                                        }),
                                    )}
                                />
                                <SelectField
                                    label="نسخه مصوب"
                                    required
                                    value={
                                        guaranteeForm.data.contract_revision_id
                                    }
                                    onChange={(value) =>
                                        guaranteeForm.setData({
                                            ...guaranteeForm.data,
                                            contract_revision_id: value,
                                            contract_milestone_id: '',
                                        })
                                    }
                                    options={guaranteeRevisions.map(
                                        (revision) => ({
                                            value: String(revision.id),
                                            label:
                                                'نسخه ' +
                                                revision.revision_number.toLocaleString(
                                                    'fa-IR',
                                                ) +
                                                ' · سقف ' +
                                                revision.guarantee_amount +
                                                ' ' +
                                                revision.currency,
                                        }),
                                    )}
                                />
                                <SelectField
                                    label="مرحله مرتبط (اختیاری)"
                                    value={
                                        guaranteeForm.data.contract_milestone_id
                                    }
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'contract_milestone_id',
                                            value,
                                        )
                                    }
                                    options={[
                                        {
                                            value: '',
                                            label: 'بدون مرحله مرتبط',
                                        },
                                        ...guaranteeMilestones.map(
                                            (milestone) => ({
                                                value: String(milestone.id),
                                                label:
                                                    'مرحله ' +
                                                    milestone.sequence.toLocaleString(
                                                        'fa-IR',
                                                    ) +
                                                    ' · ' +
                                                    milestone.title,
                                            }),
                                        ),
                                    ]}
                                />
                                <SelectField
                                    label="نوع ضمانت"
                                    required
                                    value={guaranteeForm.data.guarantee_type}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'guarantee_type',
                                            value as GuaranteeForm['guarantee_type'],
                                        )
                                    }
                                    options={[
                                        {
                                            value: 'advance',
                                            label: 'پیش‌پرداخت',
                                        },
                                        {
                                            value: 'performance',
                                            label: 'حسن انجام کار',
                                        },
                                        {
                                            value: 'retention',
                                            label: 'سپرده / کسور',
                                        },
                                        { value: 'other', label: 'سایر' },
                                    ]}
                                />
                                <SelectField
                                    label="نوع سند"
                                    required
                                    value={guaranteeForm.data.instrument_type}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'instrument_type',
                                            value as GuaranteeForm['instrument_type'],
                                        )
                                    }
                                    options={[
                                        {
                                            value: 'bank_guarantee',
                                            label: 'ضمانت‌نامه بانکی',
                                        },
                                        { value: 'cash', label: 'وجه نقد' },
                                        { value: 'check', label: 'چک' },
                                        {
                                            value: 'promissory_note',
                                            label: 'سفته',
                                        },
                                        { value: 'other', label: 'سایر' },
                                    ]}
                                />
                                <Field
                                    label="شماره مرجع ضمانت"
                                    required
                                    value={guaranteeForm.data.reference_number}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'reference_number',
                                            value,
                                        )
                                    }
                                />
                                <Field
                                    label="صادرکننده"
                                    required
                                    value={guaranteeForm.data.issuer_name}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'issuer_name',
                                            value,
                                        )
                                    }
                                />
                                <Field
                                    label={
                                        'مبلغ ضمانت (' + project.currency + ')'
                                    }
                                    required
                                    type="number"
                                    min="0.0001"
                                    step="0.0001"
                                    value={guaranteeForm.data.amount}
                                    onChange={(value) =>
                                        guaranteeForm.setData('amount', value)
                                    }
                                />
                                <Field
                                    label="تاریخ صدور"
                                    required
                                    type="date"
                                    value={guaranteeForm.data.issued_on}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'issued_on',
                                            value,
                                        )
                                    }
                                />
                                <Field
                                    label="تاریخ انقضا"
                                    required
                                    type="date"
                                    value={guaranteeForm.data.expires_on}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'expires_on',
                                            value,
                                        )
                                    }
                                />
                                <SelectField
                                    label="مدرک پشتیبان (اختیاری)"
                                    value={guaranteeForm.data.document_id}
                                    onChange={(value) =>
                                        guaranteeForm.setData(
                                            'document_id',
                                            value,
                                        )
                                    }
                                    options={[
                                        { value: '', label: 'بدون مدرک پیوست' },
                                        ...props.documents.map((document) => ({
                                            value: String(document.id),
                                            label: document.original_name,
                                        })),
                                    ]}
                                />
                                <Field
                                    label="توضیحات"
                                    value={guaranteeForm.data.notes}
                                    onChange={(value) =>
                                        guaranteeForm.setData('notes', value)
                                    }
                                />
                                <div className="flex items-end">
                                    <Button
                                        disabled={
                                            guaranteeForm.processing ||
                                            guaranteeRevisions.length === 0
                                        }
                                    >
                                        ثبت ضمانت‌نامه
                                    </Button>
                                </div>
                                <InputError
                                    message={
                                        guaranteeForm.errors.amount ||
                                        guaranteeForm.errors.document_id ||
                                        guaranteeForm.errors
                                            .contract_milestone_id ||
                                        guaranteeForm.errors
                                            .contract_revision_id ||
                                        guaranteeForm.errors.expires_on ||
                                        guaranteeForm.errors.idempotency_key
                                    }
                                />
                            </form>
                        )}
                        {props.contractGuarantees.length === 0 ? (
                            <Empty>
                                برای قراردادهای این پروژه ضمانتی ثبت نشده است.
                            </Empty>
                        ) : (
                            <div className="space-y-2">
                                {props.contractGuarantees.map((guarantee) => (
                                    <div
                                        key={guarantee.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {guarantee.reference_number} ·{' '}
                                                {guarantee.issuer_name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {guarantee.amount}{' '}
                                                {guarantee.currency} · صدور{' '}
                                                {formatPersianDate(
                                                    guarantee.issued_on,
                                                )}{' '}
                                                · انقضا{' '}
                                                {formatPersianDate(
                                                    guarantee.expires_on,
                                                )}
                                            </p>
                                            {guarantee.contract_milestone_title && (
                                                <p className="text-xs text-muted-foreground">
                                                    مرحله مرتبط:{' '}
                                                    {guarantee.contract_milestone_sequence?.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    ·{' '}
                                                    {
                                                        guarantee.contract_milestone_title
                                                    }
                                                </p>
                                            )}
                                            {guarantee.document_id &&
                                                guarantee.document_name && (
                                                    <p className="mt-1 text-xs">
                                                        <Link
                                                            href={
                                                                base +
                                                                '/documents/' +
                                                                guarantee.document_id
                                                            }
                                                            title="دریافت فایل پیوست ضمانت‌نامه"
                                                            className="text-primary underline-offset-4 hover:underline"
                                                        >
                                                            دریافت مدرک پشتیبان:{' '}
                                                            {
                                                                guarantee.document_name
                                                            }
                                                        </Link>
                                                    </p>
                                                )}
                                            <p className="text-xs text-muted-foreground">
                                                {guarantee.guarantee_type ===
                                                'advance'
                                                    ? 'پیش‌پرداخت'
                                                    : guarantee.guarantee_type ===
                                                        'performance'
                                                      ? 'حسن انجام کار'
                                                      : guarantee.guarantee_type ===
                                                          'retention'
                                                        ? 'سپرده / کسور'
                                                        : 'سایر'}{' '}
                                                ·{' '}
                                                {guarantee.instrument_type ===
                                                'bank_guarantee'
                                                    ? 'ضمانت‌نامه بانکی'
                                                    : guarantee.instrument_type ===
                                                        'cash'
                                                      ? 'وجه نقد'
                                                      : guarantee.instrument_type ===
                                                          'check'
                                                        ? 'چک'
                                                        : guarantee.instrument_type ===
                                                            'promissory_note'
                                                          ? 'سفته'
                                                          : 'سایر'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge
                                                variant={
                                                    guarantee.display_status ===
                                                    'active'
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {statusLabels[
                                                    guarantee.display_status
                                                ] ?? guarantee.display_status}
                                            </Badge>
                                            {props.canManageFinance &&
                                                guarantee.status ===
                                                    'active' && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            guaranteeReleaseForm.processing
                                                        }
                                                        onClick={() =>
                                                            releaseGuarantee(
                                                                guarantee.id,
                                                            )
                                                        }

                                                        className="min-h-11"
                                                    >
                                                        آزادسازی
                                                    </Button>
                                                )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-5 lg:grid-cols-2">
                    <Card>
                        <CardHeader data-lenya-tour-target="project-wbs">
                            <CardTitle>ساختار شکست کار (WBS)</CardTitle>
                            <CardDescription>
                                وزن مراحل نهایی باید پیش از ثبت پیشرفت دقیقاً ۱۰۰
                                درصد شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {props.wbsRevisions.length > 0 && (
                                <section
                                    className="space-y-2 rounded-lg border p-3"
                                    aria-label="تاریخچه نسخه‌های ساختار شکست"
                                >
                                    <p className="text-sm font-medium">
                                        تاریخچه نسخه‌های WBS
                                    </p>
                                    <div className="space-y-2">
                                        {props.wbsRevisions.map((revision) => (
                                            <div
                                                key={revision.id}
                                                className="flex flex-wrap items-center justify-between gap-2 text-sm"
                                            >
                                                <div className="min-w-0">
                                                    <p className="font-medium">
                                                        نسخه{' '}
                                                        {revision.revision_number.toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {revision.change_reason ??
                                                            'بدون توضیح'}
                                                    </p>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge
                                                        variant={
                                                            revision.status ===
                                                            'approved'
                                                                ? 'default'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {statusLabels[
                                                            revision.status
                                                        ] ?? revision.status}
                                                    </Badge>
                                                    {props.canManage &&
                                                        revision.status ===
                                                            'draft' && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => {
                                                                    if (
                                                                        window.confirm(
                                                                            'این پیش‌نویس WBS لغو شود؟ مراحل و تاریخچه برای حسابرسی حفظ می‌شوند.',
                                                                        )
                                                                    ) {
                                                                        router.post(
                                                                            base +
                                                                                '/wbs-revisions/' +
                                                                                revision.id +
                                                                                '/cancel',
                                                                            {},
                                                                            {
                                                                                preserveScroll: true,
                                                                            },
                                                                        );
                                                                    }
                                                                }}

                                                                className="min-h-11"
                                                            >
                                                                لغو پیش‌نویس
                                                            </Button>
                                                        )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}
                            {props.wbsStageChanges.length > 0 && (
                                <section
                                    className="space-y-2 rounded-lg border p-3"
                                    aria-label="تاریخچه تغییرات مراحل"
                                >
                                    <p className="text-sm font-medium">
                                        تغییرات ثبت‌شده مراحل
                                    </p>
                                    <div className="space-y-2">
                                        {props.wbsStageChanges.map((change) => (
                                            <div
                                                key={change.id}
                                                className="rounded-md bg-muted/40 p-2 text-xs"
                                            >
                                                <p className="font-medium">
                                                    {String(
                                                        change.previous_values
                                                            .code ?? '',
                                                    )}{' '}
                                                    ·{' '}
                                                    {String(
                                                        change.previous_values
                                                            .title ?? '',
                                                    )}
                                                    {' ← '}
                                                    {String(
                                                        change.new_values
                                                            .title ?? '',
                                                    )}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    وزن:{' '}
                                                    {String(
                                                        change.previous_values
                                                            .weight_percent ??
                                                            '—',
                                                    )}
                                                    ٪ ←{' '}
                                                    {String(
                                                        change.new_values
                                                            .weight_percent ??
                                                            '—',
                                                    )}
                                                    ٪{' · '}
                                                    {formatPersianDateTime(
                                                        change.created_at,
                                                    )}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}
                            {props.canManage &&
                                (!approvedWbsRevision || draftWbsRevision) && (
                                    <form
                                        onSubmit={submitStage}
                                        className="grid gap-3 sm:grid-cols-2"
                                    >
                                        <Field
                                            label="عنوان مرحله"
                                            required
                                            value={stageForm.data.title}
                                            onChange={(v) =>
                                                stageForm.setData('title', v)
                                            }
                                        />
                                        <SelectField
                                            label="مرحله والد (اختیاری)"
                                            value={
                                                stageForm.data.parent_stage_id
                                            }
                                            onChange={(v) =>
                                                stageForm.setData(
                                                    'parent_stage_id',
                                                    v,
                                                )
                                            }
                                            options={props.wbsStages.map(
                                                (stage) => ({
                                                    value: String(stage.id),
                                                    label:
                                                        stage.code +
                                                        ' · ' +
                                                        stage.title,
                                                }),
                                            )}
                                        />
                                        <Field
                                            label="وزن (%)"
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.0001"
                                            value={
                                                stageForm.data.weight_percent
                                            }
                                            onChange={(v) =>
                                                stageForm.setData(
                                                    'weight_percent',
                                                    v,
                                                )
                                            }
                                            required
                                        />
                                        {props.canManageFinance && (
                                            <Field
                                                label={
                                                    'بودجه (' +
                                                    project.currency +
                                                    ')'
                                                }
                                                type="number"
                                                min="0"
                                                step="0.0001"
                                                value={
                                                    stageForm.data.budget_amount
                                                }
                                                onChange={(v) =>
                                                    stageForm.setData(
                                                        'budget_amount',
                                                        v,
                                                    )
                                                }
                                            />
                                        )}
                                        <Field
                                            label="شروع برنامه‌ای"
                                            type="date"
                                            value={
                                                stageForm.data.planned_start_on
                                            }
                                            onChange={(v) =>
                                                stageForm.setData(
                                                    'planned_start_on',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="پایان برنامه‌ای"
                                            type="date"
                                            value={
                                                stageForm.data.planned_finish_on
                                            }
                                            onChange={(v) =>
                                                stageForm.setData(
                                                    'planned_finish_on',
                                                    v,
                                                )
                                            }
                                        />
                                        <div className="sm:col-span-2">
                                            <Button
                                                disabled={stageForm.processing}
                                            >
                                                افزودن مرحله
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            {props.canManage &&
                                approvedWbsRevision &&
                                !draftWbsRevision && (
                                    <form
                                        onSubmit={submitWbsRevision}
                                        className="space-y-3 rounded-xl border border-dashed p-4"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                ساخت نسخه جدید WBS
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                نسخه{' '}
                                                {approvedWbsRevision.revision_number.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                مصوب و قفل است. نسخه جدید از روی
                                                آن کپی می‌شود و تا زمان تصویب،
                                                گزارش‌های پیشرفت همچنان به نسخه
                                                قبلی متصل می‌مانند.
                                            </p>
                                        </div>
                                        <Field
                                            label="دلیل تغییرات"
                                            value={wbsRevisionForm.data.reason}
                                            onChange={(v) =>
                                                wbsRevisionForm.setData(
                                                    'reason',
                                                    v,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                wbsRevisionForm.errors.reason ||
                                                wbsRevisionForm.errors
                                                    .idempotency_key
                                            }
                                        />
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={
                                                wbsRevisionForm.processing
                                            }
                                        >
                                            ایجاد پیش‌نویس نسخه جدید
                                        </Button>
                                    </form>
                                )}
                            {draftWbsRevision && (
                                <div className="rounded-lg border border-dashed p-3 text-sm">
                                    <p className="font-medium">
                                        نسخه پیش‌نویس{' '}
                                        {draftWbsRevision.revision_number.toLocaleString(
                                            'fa-IR',
                                        )}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {draftWbsRevision.change_reason}
                                    </p>
                                </div>
                            )}
                            {props.wbsStages.length === 0 ? (
                                <Empty>مرحله‌ای تعریف نشده است.</Empty>
                            ) : (
                                <div className="space-y-2">
                                    {props.wbsStages.map((stage) => (
                                        <div
                                            key={stage.id}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium">
                                                    {stage.code} · {stage.title}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    وزن {stage.weight_percent}%
                                                    · بودجه{' '}
                                                    {props.canViewFinance
                                                        ? stage.budget_amount +
                                                          ' ' +
                                                          project.currency
                                                        : 'محرمانه'}{' '}
                                                    ·{' '}
                                                    {stage.planned_start_on ??
                                                        '—'}{' '}
                                                    تا{' '}
                                                    {stage.planned_finish_on ??
                                                        '—'}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    variant={
                                                        stage.status ===
                                                        'approved'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {statusLabels[
                                                        stage.status
                                                    ] ?? stage.status}
                                                </Badge>
                                                {props.canManage &&
                                                    draftWbsRevision &&
                                                    stage.status ===
                                                        'draft' && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                beginStageEdit(
                                                                    stage,
                                                                )
                                                            }

                                                            className="min-h-11"
                                                        >
                                                            {translate(
                                                                locale,
                                                                'workspace.project.stageEdit.open',
                                                            )}
                                                        </Button>
                                                    )}
                                            </div>
                                            {stage.assignee_name && (
                                                <p className="w-full text-xs text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        'workspace.project.stageAssignment.label',
                                                    )}
                                                    : {stage.assignee_name}
                                                </p>
                                            )}
                                            {props.canManage &&
                                                props.stageAssignees.length >
                                                    0 && (
                                                    <div className="w-full max-w-sm space-y-1">
                                                        <label className="grid gap-1.5 text-sm">
                                                            <span className="font-medium">
                                                                {translate(
                                                                    locale,
                                                                    'workspace.project.stageAssignment.label',
                                                                )}
                                                            </span>
                                                            <select
                                                                dir={direction}
                                                                aria-label={
                                                                    translate(
                                                                        locale,
                                                                        'workspace.project.stageAssignment.selectAria',
                                                                    ) +
                                                                    ': ' +
                                                                    stage.title
                                                                }
                                                                value={
                                                                    stage.assignee_user_id ==
                                                                    null
                                                                        ? ''
                                                                        : String(
                                                                              stage.assignee_user_id,
                                                                          )
                                                                }
                                                                disabled={
                                                                    savingStageAssignmentId !==
                                                                    null
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateStageAssignee(
                                                                        stage,
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                            >
                                                                <option value="">
                                                                    {translate(
                                                                        locale,
                                                                        'workspace.project.stageAssignment.unassigned',
                                                                    )}
                                                                </option>
                                                                {props.stageAssignees.map(
                                                                    (
                                                                        assignee,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                assignee.id
                                                                            }
                                                                            value={String(
                                                                                assignee.id,
                                                                            )}
                                                                        >
                                                                            {
                                                                                assignee.name
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                        {savingStageAssignmentId ===
                                                            stage.id && (
                                                            <p
                                                                role="status"
                                                                aria-live="polite"
                                                                className="text-xs text-muted-foreground"
                                                            >
                                                                {translate(
                                                                    locale,
                                                                    'workspace.project.stageAssignment.saving',
                                                                )}
                                                            </p>
                                                        )}
                                                        {stageAssignmentFeedback?.stageId ===
                                                            stage.id && (
                                                            <p
                                                                role="status"
                                                                aria-live="polite"
                                                                className="text-xs text-muted-foreground"
                                                            >
                                                                {translate(
                                                                    locale,
                                                                    stageAssignmentFeedback.state ===
                                                                        'saved'
                                                                        ? 'workspace.project.stageAssignment.saved'
                                                                        : 'workspace.project.stageAssignment.failed',
                                                                )}
                                                            </p>
                                                        )}
                                                    </div>
                                                )}
                                            {editingStageId === stage.id && (
                                                <form
                                                    onSubmit={submitStageEdit}
                                                    dir={direction}
                                                    aria-label={translate(
                                                        locale,
                                                        'workspace.project.stageEdit.formLabel',
                                                    )}
                                                    className="grid w-full gap-3 border-t pt-3 sm:grid-cols-2"
                                                >
                                                    <p className="text-xs text-muted-foreground sm:col-span-2">
                                                        {translate(
                                                            locale,
                                                            'workspace.project.stageEdit.immutableCode',
                                                        )}
                                                    </p>
                                                    <Field
                                                        label={translate(
                                                            locale,
                                                            'workspace.project.stageEdit.title',
                                                        )}
                                                        value={
                                                            stageEditForm.data
                                                                .title
                                                        }
                                                        onChange={(v) =>
                                                            stageEditForm.setData(
                                                                'title',
                                                                v,
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <SelectField
                                                        label={translate(
                                                            locale,
                                                            'workspace.project.stageEdit.parent',
                                                        )}
                                                        value={
                                                            stageEditForm.data
                                                                .parent_stage_id
                                                        }
                                                        onChange={(v) =>
                                                            stageEditForm.setData(
                                                                'parent_stage_id',
                                                                v,
                                                            )
                                                        }
                                                        options={props.wbsStages
                                                            .filter(
                                                                (candidate) =>
                                                                    candidate.id !==
                                                                    stage.id,
                                                            )
                                                            .map(
                                                                (
                                                                    candidate,
                                                                ) => ({
                                                                    value: String(
                                                                        candidate.id,
                                                                    ),
                                                                    label:
                                                                        candidate.code +
                                                                        ' · ' +
                                                                        candidate.title,
                                                                }),
                                                            )}
                                                    />
                                                    <Field
                                                        label={translate(
                                                            locale,
                                                            'workspace.project.stageEdit.weight',
                                                        )}
                                                        type="number"
                                                        min="0"
                                                        max="100"
                                                        step="0.0001"
                                                        value={
                                                            stageEditForm.data
                                                                .weight_percent
                                                        }
                                                        onChange={(v) =>
                                                            stageEditForm.setData(
                                                                'weight_percent',
                                                                v,
                                                            )
                                                        }
                                                        required
                                                    />
                                                    {props.canManageFinance && (
                                                        <Field
                                                            label={translate(
                                                                locale,
                                                                'workspace.project.stageEdit.budget',
                                                                {
                                                                    currency:
                                                                        project.currency,
                                                                },
                                                            )}
                                                            type="number"
                                                            min="0"
                                                            step="0.0001"
                                                            value={
                                                                stageEditForm
                                                                    .data
                                                                    .budget_amount
                                                            }
                                                            onChange={(v) =>
                                                                stageEditForm.setData(
                                                                    'budget_amount',
                                                                    v,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                    <Field
                                                        label={translate(
                                                            locale,
                                                            'workspace.project.stageEdit.plannedStart',
                                                        )}
                                                        type="date"
                                                        value={
                                                            stageEditForm.data
                                                                .planned_start_on
                                                        }
                                                        onChange={(v) =>
                                                            stageEditForm.setData(
                                                                'planned_start_on',
                                                                v,
                                                            )
                                                        }
                                                    />
                                                    <Field
                                                        label={translate(
                                                            locale,
                                                            'workspace.project.stageEdit.plannedFinish',
                                                        )}
                                                        type="date"
                                                        value={
                                                            stageEditForm.data
                                                                .planned_finish_on
                                                        }
                                                        onChange={(v) =>
                                                            stageEditForm.setData(
                                                                'planned_finish_on',
                                                                v,
                                                            )
                                                        }
                                                    />
                                                    <div className="flex flex-wrap gap-2 sm:col-span-2">
                                                        <Button
                                                            type="submit"
                                                            disabled={
                                                                stageEditForm.processing
                                                            }
                                                        >
                                                            {translate(
                                                                locale,
                                                                'workspace.project.stageEdit.save',
                                                            )}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setEditingStageId(
                                                                    null,
                                                                )
                                                            }
                                                        >
                                                            {translate(
                                                                locale,
                                                                'workspace.project.stageEdit.cancel',
                                                            )}
                                                        </Button>
                                                        <InputError
                                                            message={
                                                                stageEditForm
                                                                    .errors
                                                                    .title ||
                                                                stageEditForm
                                                                    .errors
                                                                    .parent_stage_id ||
                                                                stageEditForm
                                                                    .errors
                                                                    .weight_percent ||
                                                                stageEditForm
                                                                    .errors
                                                                    .budget_amount ||
                                                                stageEditForm
                                                                    .errors
                                                                    .planned_finish_on
                                                            }
                                                        />
                                                    </div>
                                                </form>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                            {props.canManage &&
                                props.wbsStages.some(
                                    (stage) => stage.status === 'draft',
                                ) && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            sendConfirmed(
                                                projectBase +
                                                    '/stages/approve-weights',
                                                'stage-weights',
                                                'projects.stage_weights.approve',
                                                translate(
                                                    locale,
                                                    'projects.confirm.approveStageWeights',
                                                    { project: project.title },
                                                ),
                                                {
                                                    wbs_revision_id:
                                                        draftWbsRevision?.id,
                                                },
                                            )
                                        }
                                    >
                                        <ShieldCheck className="ml-2 size-4" />
                                        تصویب وزن مراحل (جمع وزن برگ‌ها = ۱۰۰٪)
                                    </Button>
                                )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader data-lenya-tour-target="project-progress">
                            <CardTitle>گزارش پیشرفت دوره‌ای</CardTitle>
                            <CardDescription>
                                درصد کل فقط پس از تأیید گزارش و با وزن مصوب
                                مراحل محاسبه می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {props.canManage && leafStages.length > 0 && (
                                <form
                                    id="progress-report-form"
                                    onSubmit={submitProgress}
                                    className="space-y-3"
                                >
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field
                                            label="شروع دوره"
                                            type="date"
                                            required
                                            value={
                                                progressForm.data.period_start
                                            }
                                            onChange={(v) =>
                                                progressForm.setData(
                                                    'period_start',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="پایان دوره"
                                            type="date"
                                            required
                                            value={progressForm.data.period_end}
                                            onChange={(v) =>
                                                progressForm.setData(
                                                    'period_end',
                                                    v,
                                                )
                                            }
                                        />
                                    </div>
                                    {leafStages.map((stage, index) => (
                                        <div
                                            key={stage.id}
                                            className="rounded-lg border p-3"
                                        >
                                            <p className="mb-2 font-medium">
                                                {stage.code} · {stage.title}{' '}
                                                <span className="text-xs text-muted-foreground">
                                                    (وزن {stage.weight_percent}
                                                    ٪)
                                                </span>
                                            </p>
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <Field
                                                    label="پیشرفت فیزیکی (%)"
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.0001"
                                                    value={
                                                        progressForm.data.items[
                                                            index
                                                        ]
                                                            ?.physical_progress_percent ??
                                                        '0'
                                                    }
                                                    onChange={(v) =>
                                                        progressForm.setData(
                                                            'items',
                                                            progressForm.data.items.map(
                                                                (item, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...item,
                                                                              physical_progress_percent:
                                                                                  v,
                                                                          }
                                                                        : item,
                                                            ),
                                                        )
                                                    }
                                                />
                                                {props.canManageFinance && (
                                                    <Field
                                                        label="پیشرفت مالی (%)"
                                                        type="number"
                                                        min="0"
                                                        max="100"
                                                        step="0.0001"
                                                        value={
                                                            progressForm.data
                                                                .items[index]
                                                                ?.financial_progress_percent ??
                                                            '0'
                                                        }
                                                        onChange={(v) =>
                                                            progressForm.setData(
                                                                'items',
                                                                progressForm.data.items.map(
                                                                    (item, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...item,
                                                                                  financial_progress_percent:
                                                                                      v,
                                                                              }
                                                                            : item,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                )}
                                                {!props.canManageFinance && (
                                                    <p className="self-end text-xs text-muted-foreground">
                                                        ثبت پیشرفت مالی نیازمند
                                                        مجوز مدیریت مالی است.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                    <Field
                                        label="خلاصه گزارش"
                                        value={progressForm.data.summary}
                                        onChange={(v) =>
                                            progressForm.setData('summary', v)
                                        }
                                    />
                                    <Button disabled={progressForm.processing}>
                                        ارسال گزارش برای تأیید
                                    </Button>
                                    <InputError
                                        message={
                                            progressForm.errors.items ||
                                            progressForm.errors.period_end ||
                                            progressForm.errors.idempotency_key
                                        }
                                    />
                                </form>
                            )}
                            {leafStages.length === 0 && (
                                <Empty>
                                    پس از تعریف مراحل و تصویب مجموع وزن نهایی
                                    برابر ۱۰۰٪، امکان ثبت گزارش پیشرفت فعال
                                    می‌شود.
                                </Empty>
                            )}
                            <section
                                className="space-y-3 rounded-xl border p-4"
                                aria-labelledby="progress-trend-title"
                            >
                                <div>
                                    <h3
                                        id="progress-trend-title"
                                        className="font-semibold"
                                    >
                                        روند پیشرفت تأییدشده
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        حداکثر ۲۴ گزارش آخر؛ فقط گزارش‌های
                                        تأییدشده در نمودار نمایش داده می‌شوند.
                                    </p>
                                </div>
                                {props.progressTrend.length === 0 ? (
                                    <Empty>
                                        برای نمایش روند، گزارش پیشرفت تأییدشده
                                        ثبت کنید.
                                    </Empty>
                                ) : (
                                    <div className="space-y-3">
                                        {props.progressTrend.map((point) => {
                                            const physical = Math.min(
                                                100,
                                                Math.max(
                                                    0,
                                                    Number(
                                                        point.weighted_physical_progress ??
                                                            0,
                                                    ),
                                                ),
                                            );
                                            const planned =
                                                point.planned_physical_progress ===
                                                null
                                                    ? null
                                                    : Math.min(
                                                          100,
                                                          Math.max(
                                                              0,
                                                              Number(
                                                                  point.planned_physical_progress,
                                                              ),
                                                          ),
                                                      );
                                            const variance =
                                                point.physical_schedule_variance ===
                                                null
                                                    ? null
                                                    : Number(
                                                          point.physical_schedule_variance,
                                                      );
                                            const financial =
                                                props.canViewFinance
                                                    ? Math.min(
                                                          100,
                                                          Math.max(
                                                              0,
                                                              Number(
                                                                  point.weighted_financial_progress ??
                                                                      0,
                                                              ),
                                                          ),
                                                      )
                                                    : null;
                                            return (
                                                <div
                                                    key={point.id}
                                                    className="space-y-1"
                                                >
                                                    <div className="flex flex-wrap justify-between gap-2 text-xs">
                                                        <span>
                                                            {point.period_end}
                                                        </span>
                                                        <span>
                                                            فیزیکی{' '}
                                                            {physical.toFixed(
                                                                2,
                                                            )}
                                                            ٪
                                                            {planned === null
                                                                ? ''
                                                                : ` · برنامه ${planned.toFixed(2)}٪ · انحراف ${variance !== null && variance >= 0 ? '+' : ''}${variance?.toFixed(2)}٪`}
                                                            {financial === null
                                                                ? ''
                                                                : ` · مالی ${financial.toFixed(2)}٪`}
                                                        </span>
                                                    </div>
                                                    <div
                                                        className="h-2 overflow-hidden rounded-full bg-muted"
                                                        role="img"
                                                        aria-label={`پیشرفت فیزیکی ${physical.toFixed(2)} درصد`}
                                                    >
                                                        <div
                                                            className="h-full rounded-full bg-primary"
                                                            style={{
                                                                width: `${physical}%`,
                                                            }}
                                                        />
                                                    </div>
                                                    {planned !== null && (
                                                        <div
                                                            className="h-1.5 overflow-hidden rounded-full bg-muted"
                                                            role="img"
                                                            aria-label={`پیشرفت برنامه‌ریزی‌شده ${planned.toFixed(2)} درصد`}
                                                        >
                                                            <div
                                                                className="h-full rounded-full bg-sky-600"
                                                                style={{
                                                                    width: `${planned}%`,
                                                                }}
                                                            />
                                                        </div>
                                                    )}
                                                    {financial !== null && (
                                                        <div
                                                            className="h-1.5 overflow-hidden rounded-full bg-muted"
                                                            role="img"
                                                            aria-label={`پیشرفت مالی ${financial.toFixed(2)} درصد`}
                                                        >
                                                            <div
                                                                className="h-full rounded-full bg-emerald-600"
                                                                style={{
                                                                    width: `${financial}%`,
                                                                }}
                                                            />
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </section>
                            <div className="space-y-2">
                                {props.progressReports.length === 0 ? (
                                    <Empty>گزارش پیشرفتی ثبت نشده است.</Empty>
                                ) : (
                                    props.progressReports.map((report) => (
                                        <div
                                            key={report.id}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium">
                                                    {report.report_number}
                                                </p>
                                                {report.correction_of_id !==
                                                    null && (
                                                    <p className="text-xs text-primary">
                                                        اصلاحیه گزارش{' '}
                                                        {report.correction_of_report_number ??
                                                            '#' +
                                                                report.correction_of_id.toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                    </p>
                                                )}
                                                <p className="text-xs text-muted-foreground">
                                                    {report.period_start} تا{' '}
                                                    {report.period_end} · فیزیکی{' '}
                                                    {report.weighted_physical_progress ??
                                                        'در انتظار تأیید'}{' '}
                                                    · مالی{' '}
                                                    {report.weighted_financial_progress ??
                                                        '—'}
                                                </p>
                                                <details className="mt-2 text-xs">
                                                    <summary className="cursor-pointer font-medium text-muted-foreground">
                                                        مشاهده اقلام گزارش (
                                                        {report.items.length.toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                        )
                                                    </summary>
                                                    <div className="mt-2 space-y-1 rounded-md bg-muted/30 p-2">
                                                        {report.items.map(
                                                            (item) => (
                                                                <div
                                                                    key={
                                                                        item.stage_id
                                                                    }
                                                                    className="grid gap-1 border-b py-2 last:border-b-0 sm:grid-cols-[1fr_auto_auto] sm:items-center"
                                                                >
                                                                    <span className="font-medium">
                                                                        {
                                                                            item.stage_code
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            item.stage_title
                                                                        }
                                                                    </span>
                                                                    <span className="text-muted-foreground tabular-nums">
                                                                        فیزیکی{' '}
                                                                        {
                                                                            item.physical_progress_percent
                                                                        }
                                                                        ٪
                                                                    </span>
                                                                    {item.financial_progress_percent !==
                                                                        null && (
                                                                        <span className="text-muted-foreground tabular-nums">
                                                                            مالی{' '}
                                                                            {
                                                                                item.financial_progress_percent
                                                                            }
                                                                            ٪
                                                                        </span>
                                                                    )}
                                                                    {item.notes && (
                                                                        <p className="text-muted-foreground sm:col-span-3">
                                                                            {
                                                                                item.notes
                                                                            }
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </details>
                                                {report.status === 'rejected' &&
                                                    report.rejection_reason && (
                                                        <p className="mt-1 text-xs text-destructive">
                                                            دلیل برگشت:{' '}
                                                            {
                                                                report.rejection_reason
                                                            }
                                                            {report.rejected_by_name
                                                                ? ' · توسط ' +
                                                                  report.rejected_by_name
                                                                : ''}
                                                            {report.rejected_at
                                                                ? ' · ' +
                                                                  report.rejected_at
                                                                : ''}
                                                        </p>
                                                    )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant={
                                                        report.status ===
                                                        'approved'
                                                            ? 'default'
                                                            : report.status ===
                                                                'rejected'
                                                              ? 'destructive'
                                                              : 'secondary'
                                                    }
                                                >
                                                    {statusLabels[
                                                        report.status
                                                    ] ?? report.status}
                                                </Badge>
                                                {props.canManage &&
                                                    report.status ===
                                                        'rejected' && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                cloneRejectedProgressReport(
                                                                    report,
                                                                )
                                                            }
                                                            disabled={
                                                                leafStages.length ===
                                                                0
                                                            }

                                                            className="min-h-11"
                                                        >
                                                            تهیه گزارش اصلاحی
                                                        </Button>
                                                    )}
                                                {props.canManage &&
                                                    report.status ===
                                                        'submitted' && (
                                                        <>
                                                            <Button
                                                                size="sm"
                                                                onClick={() =>
                                                                    sendConfirmed(
                                                                        base +
                                                                            '/progress-reports/' +
                                                                            report.id +
                                                                            '/approve',
                                                                        'progress-approve',
                                                                        'projects.progress_report.approve',
                                                                        translate(
                                                                            locale,
                                                                            'projects.confirm.approveProgress',
                                                                            {
                                                                                report: report.id,
                                                                            },
                                                                        ),
                                                                    )
                                                                }

                                                                className="min-h-11"
                                                            >
                                                                تأیید گزارش
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => {
                                                                    const reason =
                                                                        window.prompt(
                                                                            translate(
                                                                                locale,
                                                                                'projects.prompt.progressRejectionReason',
                                                                            ),
                                                                        );
                                                                    if (
                                                                        reason ===
                                                                        null
                                                                    )
                                                                        return;
                                                                    if (
                                                                        reason.trim()
                                                                            .length <
                                                                        5
                                                                    ) {
                                                                        window.alert(
                                                                            translate(
                                                                                locale,
                                                                                'projects.validation.progressRejectionReason',
                                                                            ),
                                                                        );
                                                                        return;
                                                                    }
                                                                    if (
                                                                        !window.confirm(
                                                                            translate(
                                                                                locale,
                                                                                'projects.confirm.rejectProgress',
                                                                                {
                                                                                    report: report.id,
                                                                                    reason: reason.trim(),
                                                                                },
                                                                            ),
                                                                        )
                                                                    ) {
                                                                        return;
                                                                    }
                                                                    router.post(
                                                                        base +
                                                                            '/progress-reports/' +
                                                                            report.id +
                                                                            '/reject',
                                                                        {
                                                                            rejection_reason:
                                                                                reason.trim(),
                                                                        },
                                                                        {
                                                                            preserveScroll: true,
                                                                            onSuccess:
                                                                                () =>
                                                                                    recordPlatformFeatureUse(
                                                                                        'projects',
                                                                                        'projects.progress_report.reject',
                                                                                    ),
                                                                        },
                                                                    );
                                                                }}

                                                                className="min-h-11"
                                                            >
                                                                برگشت برای اصلاح
                                                            </Button>
                                                        </>
                                                    )}
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-5 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>گزارش روزانه کارگاه</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {props.canManage && (
                                <form
                                    onSubmit={submitDaily}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <Field
                                        label="تاریخ"
                                        type="date"
                                        required
                                        value={dailyForm.data.log_date}
                                        onChange={(v) =>
                                            dailyForm.setData('log_date', v)
                                        }
                                    />
                                    <SelectField
                                        label="مرحله"
                                        value={dailyForm.data.stage_id}
                                        onChange={(v) =>
                                            dailyForm.setData('stage_id', v)
                                        }
                                        options={props.stages.map((stage) => ({
                                            value: String(stage.id),
                                            label:
                                                stage.code +
                                                ' · ' +
                                                stage.title,
                                        }))}
                                    />
                                    <div className="sm:col-span-2">
                                        <Label>شرح فعالیت</Label>
                                        <textarea
                                            required
                                            value={
                                                dailyForm.data.work_description
                                            }
                                            onChange={(event) =>
                                                dailyForm.setData(
                                                    'work_description',
                                                    event.target.value,
                                                )
                                            }
                                            className="min-h-24 w-full rounded-md border border-input bg-background p-3 text-sm"
                                        />
                                    </div>
                                    <Field
                                        label="آب‌وهوا"
                                        value={dailyForm.data.weather}
                                        onChange={(v) =>
                                            dailyForm.setData('weather', v)
                                        }
                                    />
                                    <Field
                                        label="تعداد نیروی کار"
                                        type="number"
                                        min="0"
                                        value={dailyForm.data.workforce_count}
                                        onChange={(v) =>
                                            dailyForm.setData(
                                                'workforce_count',
                                                v,
                                            )
                                        }
                                    />
                                    <div className="sm:col-span-2">
                                        <Field
                                            label="موانع و موارد خاص"
                                            value={dailyForm.data.issues}
                                            onChange={(v) =>
                                                dailyForm.setData('issues', v)
                                            }
                                        />
                                    </div>
                                    <Button disabled={dailyForm.processing}>
                                        ثبت گزارش روزانه
                                    </Button>
                                </form>
                            )}
                            {props.dailyLogs.length === 0 ? (
                                <Empty>گزارش روزانه‌ای ثبت نشده است.</Empty>
                            ) : (
                                props.dailyLogs.slice(0, 8).map((log) => (
                                    <div
                                        key={log.id}
                                        className="rounded-lg border p-3 text-sm"
                                    >
                                        <p className="font-medium">
                                            {formatPersianDate(log.log_date)} ·{' '}
                                            {log.workforce_count} نفر
                                        </p>
                                        <p className="mt-1">
                                            {log.work_description}
                                        </p>
                                        {log.issues && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                موانع: {log.issues}
                                            </p>
                                        )}
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>اسناد و مدارک پروژه</CardTitle>
                            <CardDescription>
                                فایل‌ها در فضای خصوصی ذخیره می‌شوند و دریافت آن‌ها
                                دوباره مجوز پروژه را بررسی می‌کند.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {props.canManage && (
                                <form
                                    onSubmit={submitDocument}
                                    className="space-y-3"
                                >
                                    <MediaDropzone
                                        title="افزودن مدارک به پرونده پروژه"
                                        description="تا ۱۰ فایل PDF، JPG، PNG، DOCX یا XLSX را هم‌زمان انتخاب کنید؛ حداکثر ۲۰ مگابایت برای هر فایل."
                                        accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx"
                                        files={pendingDocumentFiles}
                                        onFilesChange={setPendingDocumentFiles}
                                        multiple
                                        maxFiles={10}
                                        maxFileSize={20 * 1024 * 1024}
                                        disabled={documentForm.processing}
                                        uploading={documentForm.processing}
                                        progress={
                                            documentBatchProgress ??
                                            documentForm.progress?.percentage ??
                                            null
                                        }
                                        error={documentForm.errors.file ?? null}
                                    />
                                    <Button
                                        disabled={
                                            documentForm.processing ||
                                            pendingDocumentFiles.length === 0
                                        }
                                    >
                                        {documentForm.processing
                                            ? 'در حال بارگذاری مدارک…'
                                            : 'افزودن ' +
                                              pendingDocumentFiles.length.toLocaleString(
                                                  'fa-IR',
                                              ) +
                                              ' مدرک'}
                                    </Button>
                                </form>
                            )}
                            {documentForm.errors.progress_report_id && (
                                <p
                                    className="text-sm text-destructive"
                                    role="alert"
                                >
                                    {documentForm.errors.progress_report_id}
                                </p>
                            )}
                            {props.documents.length === 0 ? (
                                <Empty>مدرکی بارگذاری نشده است.</Empty>
                            ) : (
                                props.documents.map((doc) => (
                                    <div
                                        key={doc.id}
                                        className="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-sm"
                                    >
                                        <span>
                                            {doc.original_name} ·{' '}
                                            {(doc.size_bytes / 1024).toFixed(0)}{' '}
                                            KB
                                        </span>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"

                                            className="min-h-11"
                                        >
                                            <Link
                                                href={
                                                    base +
                                                    '/documents/' +
                                                    doc.id
                                                }
                                            >
                                                دریافت
                                            </Link>
                                        </Button>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>

                {props.canManageFinance && (
                    <div className="grid gap-5 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    ثبت درآمد یا هزینه در دفترکل
                                </CardTitle>
                                <CardDescription>
                                    سند مالی هم‌زمان در دفترکل مشترک ثبت و به این
                                    پروژه تخصیص داده می‌شود.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitTransaction}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <SelectField
                                        label="نوع سند"
                                        value={transactionForm.data.type}
                                        onChange={(v) => {
                                            const type =
                                                v as TransactionForm['type'];
                                            transactionForm.setData(
                                                (current) => ({
                                                    ...current,
                                                    type,
                                                    category_id: '',
                                                }),
                                            );
                                        }}
                                        options={[
                                            { value: 'income', label: 'درآمد' },
                                            {
                                                value: 'expense',
                                                label: 'هزینه',
                                            },
                                        ]}
                                    />
                                    <Field
                                        label="مبلغ"
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        required
                                        value={transactionForm.data.amount}
                                        onChange={(v) =>
                                            transactionForm.setData('amount', v)
                                        }
                                    />
                                    <SelectField
                                        label="حساب مالی"
                                        required
                                        value={
                                            transactionForm.data
                                                .financial_account_id
                                        }
                                        onChange={(v) =>
                                            transactionForm.setData(
                                                'financial_account_id',
                                                v,
                                            )
                                        }
                                        options={props.financialAccounts.map(
                                            (account) => ({
                                                value: String(account.id),
                                                label: account.name,
                                            }),
                                        )}
                                    />
                                    <SelectField
                                        label="دسته‌بندی"
                                        required
                                        value={transactionForm.data.category_id}
                                        onChange={(v) =>
                                            transactionForm.setData(
                                                'category_id',
                                                v,
                                            )
                                        }
                                        options={props.financialCategories
                                            .filter(
                                                (category) =>
                                                    category.type ===
                                                    transactionForm.data.type,
                                            )
                                            .map((category) => ({
                                                value: String(category.id),
                                                label: category.name,
                                            }))}
                                    />
                                    <Field
                                        label="شرح"
                                        required
                                        value={transactionForm.data.description}
                                        onChange={(v) =>
                                            transactionForm.setData(
                                                'description',
                                                v,
                                            )
                                        }
                                    />
                                    <Field
                                        label="تاریخ"
                                        type="datetime-local"
                                        value={transactionForm.data.occurred_at}
                                        onChange={(v) =>
                                            transactionForm.setData(
                                                'occurred_at',
                                                v,
                                            )
                                        }
                                        required
                                    />
                                    <div className="sm:col-span-2">
                                        <Button
                                            disabled={
                                                transactionForm.processing
                                            }
                                        >
                                            ثبت سند مالی پروژه
                                        </Button>
                                    </div>
                                    <InputError
                                        message={
                                            transactionForm.errors.amount ||
                                            transactionForm.errors
                                                .financial_account_id ||
                                            transactionForm.errors
                                                .category_id ||
                                            transactionForm.errors
                                                .idempotency_key
                                        }
                                    />
                                </form>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle>تخصیص سند دفترکل موجود</CardTitle>
                                <CardDescription>
                                    فقط اسناد تأییدشده و دارای مانده آزاد، از
                                    همان ارز و محدوده شعبه پروژه، نمایش داده
                                    می‌شوند.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitAllocation}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <SelectField
                                        label="سند دفترکل"
                                        required
                                        value={
                                            allocationForm.data.ledger_entry_id
                                        }
                                        onChange={(v) => {
                                            const selected =
                                                props.ledgerEntries.find(
                                                    (entry) =>
                                                        entry.id === Number(v),
                                                );
                                            allocationForm.setData(
                                                (current) => ({
                                                    ...current,
                                                    ledger_entry_id: v,
                                                    allocation_type:
                                                        selected?.type ===
                                                        'income'
                                                            ? 'income'
                                                            : 'expense',
                                                }),
                                            );
                                        }}
                                        options={props.ledgerEntries.map(
                                            (entry) => ({
                                                value: String(entry.id),
                                                label:
                                                    '#' +
                                                    entry.id +
                                                    ' · ' +
                                                    (entry.type === 'income'
                                                        ? 'درآمد'
                                                        : entry.type ===
                                                            'expense'
                                                          ? 'هزینه'
                                                          : 'سند مرکب') +
                                                    ' · ' +
                                                    entry.description +
                                                    ' · مانده ' +
                                                    (
                                                        Number(entry.amount) -
                                                        Number(
                                                            entry.allocated_amount,
                                                        )
                                                    ).toLocaleString('fa-IR', {
                                                        maximumFractionDigits: 4,
                                                    }) +
                                                    ' ' +
                                                    entry.currency,
                                            }),
                                        )}
                                    />
                                    <SelectField
                                        label="نوع تخصیص"
                                        value={
                                            allocationForm.data.allocation_type
                                        }
                                        onChange={(v) =>
                                            allocationForm.setData(
                                                'allocation_type',
                                                v as AllocationForm['allocation_type'],
                                            )
                                        }
                                        options={[
                                            {
                                                value: 'income',
                                                label: 'درآمد پروژه',
                                            },
                                            {
                                                value: 'expense',
                                                label: 'هزینه پروژه',
                                            },
                                        ]}
                                    />
                                    <Field
                                        label="مبلغ تخصیص"
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        required
                                        value={
                                            allocationForm.data.allocated_amount
                                        }
                                        onChange={(v) =>
                                            allocationForm.setData(
                                                'allocated_amount',
                                                v,
                                            )
                                        }
                                    />
                                    <div className="flex items-end">
                                        <Button
                                            disabled={
                                                allocationForm.processing ||
                                                props.ledgerEntries.length === 0
                                            }
                                        >
                                            تخصیص به پروژه
                                        </Button>
                                    </div>
                                    {props.ledgerEntries.length === 0 && (
                                        <p className="text-xs text-muted-foreground sm:col-span-2">
                                            سند دارای مانده تخصیص‌نیافته برای این
                                            پروژه در دسترس نیست.
                                        </p>
                                    )}
                                    <InputError
                                        message={
                                            allocationForm.errors
                                                .ledger_entry_id ||
                                            allocationForm.errors
                                                .allocated_amount ||
                                            allocationForm.errors
                                                .idempotency_key
                                        }
                                    />
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {props.canManageFinance && (
                    <div className="grid gap-5 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>صورت‌وضعیت موقت یا قطعی</CardTitle>
                                <CardDescription>
                                    محاسبه ناخالص، پیش‌پرداخت مستهلک‌شده، سپرده و
                                    کسورات؛ تأیید نهایی سند مشترک دفترکل می‌سازد.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitValuation}
                                    className="space-y-3"
                                >
                                    <SelectField
                                        label="نسخه تأییدشده قرارداد"
                                        required
                                        value={
                                            valuationForm.data
                                                .contract_revision_id
                                        }
                                        onChange={(v) =>
                                            valuationForm.setData(
                                                (current) => ({
                                                    ...current,
                                                    contract_revision_id: v,
                                                    items: current.items.map(
                                                        (item) => ({
                                                            ...item,
                                                            contract_milestone_id:
                                                                '',
                                                        }),
                                                    ),
                                                }),
                                            )
                                        }
                                        options={approvedRevisions.map(
                                            (revision) => ({
                                                value: String(revision.id),
                                                label:
                                                    'قرارداد #' +
                                                    revision.contract_id +
                                                    ' · نسخه ' +
                                                    revision.revision_number +
                                                    ' · ' +
                                                    revision.contract_amount,
                                            }),
                                        )}
                                    />
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <SelectField
                                            label="نوع صورت‌وضعیت"
                                            value={
                                                valuationForm.data
                                                    .valuation_type
                                            }
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'valuation_type',
                                                    v as ValuationForm['valuation_type'],
                                                )
                                            }
                                            options={[
                                                {
                                                    value: 'interim',
                                                    label: 'موقت',
                                                },
                                                {
                                                    value: 'final',
                                                    label: 'قطعی',
                                                },
                                            ]}
                                        />
                                        <Field
                                            label="تاریخ سررسید"
                                            type="date"
                                            value={valuationForm.data.due_on}
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'due_on',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="شروع دوره"
                                            type="date"
                                            required
                                            value={
                                                valuationForm.data.period_start
                                            }
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'period_start',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="پایان دوره"
                                            type="date"
                                            required
                                            value={
                                                valuationForm.data.period_end
                                            }
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'period_end',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="استرداد پیش‌پرداخت"
                                            type="number"
                                            min="0"
                                            step="0.0001"
                                            value={
                                                valuationForm.data
                                                    .advance_recovery
                                            }
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'advance_recovery',
                                                    v,
                                                )
                                            }
                                        />
                                        <div className="space-y-1">
                                            <Field
                                                label="سپرده این دوره"
                                                type="number"
                                                min="0"
                                                step="0.0001"
                                                value={
                                                    valuationForm.data
                                                        .retention_amount
                                                }
                                                onChange={(v) =>
                                                    valuationForm.setData(
                                                        'retention_amount',
                                                        v,
                                                    )
                                                }
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                مقدار پیشنهادی خودکار از درصد
                                                قرارداد محاسبه و تا مانده سقف
                                                سپرده آزادنشده محدود می‌شود؛ مبلغ
                                                دستیِ بیشتر از سقف رد خواهد شد.
                                            </p>
                                        </div>
                                        <Field
                                            label="کسورات دیگر"
                                            type="number"
                                            min="0"
                                            step="0.0001"
                                            value={
                                                valuationForm.data
                                                    .deductions_amount
                                            }
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'deductions_amount',
                                                    v,
                                                )
                                            }
                                        />
                                        <SelectField
                                            label="اصلاح صورت‌وضعیت قبلی"
                                            value={
                                                valuationForm.data
                                                    .correction_of_id
                                            }
                                            onChange={(v) =>
                                                valuationForm.setData(
                                                    'correction_of_id',
                                                    v,
                                                )
                                            }
                                            options={props.valuations
                                                .filter(
                                                    (valuation) =>
                                                        valuation.status ===
                                                            'approved' &&
                                                        Number(
                                                            valuation.received_amount,
                                                        ) === 0 &&
                                                        !props.valuations.some(
                                                            (candidate) =>
                                                                candidate.correction_of_id ===
                                                                valuation.id,
                                                        ),
                                                )
                                                .map((valuation) => ({
                                                    value: String(valuation.id),
                                                    label: valuation.valuation_number,
                                                }))}
                                        />
                                    </div>
                                    {valuationForm.data.items.map(
                                        (item, index) => (
                                            <div
                                                key={index}
                                                className="grid gap-3 rounded-lg border p-3 sm:grid-cols-2"
                                            >
                                                <SelectField
                                                    label="مرحله مرتبط (اختیاری)"
                                                    value={item.stage_id}
                                                    onChange={(v) =>
                                                        valuationForm.setData(
                                                            'items',
                                                            valuationForm.data.items.map(
                                                                (row, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...row,
                                                                              stage_id:
                                                                                  v,
                                                                          }
                                                                        : row,
                                                            ),
                                                        )
                                                    }
                                                    options={approvedStages.map(
                                                        (stage) => ({
                                                            value: String(
                                                                stage.id,
                                                            ),
                                                            label:
                                                                stage.code +
                                                                ' · ' +
                                                                stage.title,
                                                        }),
                                                    )}
                                                />
                                                <SelectField
                                                    label="مرحله پرداخت قراردادی (اختیاری)"
                                                    value={
                                                        item.contract_milestone_id
                                                    }
                                                    onChange={(v) =>
                                                        valuationForm.setData(
                                                            'items',
                                                            valuationForm.data.items.map(
                                                                (row, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...row,
                                                                              contract_milestone_id:
                                                                                  v,
                                                                          }
                                                                        : row,
                                                            ),
                                                        )
                                                    }
                                                    options={[
                                                        {
                                                            value: '',
                                                            label: 'بدون اتصال به مرحله پرداخت',
                                                        },
                                                        ...props.contractMilestones
                                                            .filter(
                                                                (milestone) =>
                                                                    milestone.contract_revision_id ===
                                                                        Number(
                                                                            valuationForm
                                                                                .data
                                                                                .contract_revision_id,
                                                                        ) &&
                                                                    Number(
                                                                        milestone.remaining_to_invoice,
                                                                    ) > 0,
                                                            )
                                                            .map(
                                                                (
                                                                    milestone,
                                                                ) => ({
                                                                    value: String(
                                                                        milestone.id,
                                                                    ),
                                                                    label:
                                                                        milestone.title +
                                                                        ' · مانده قابل صورتحساب ' +
                                                                        milestone.remaining_to_invoice +
                                                                        ' ' +
                                                                        project.currency,
                                                                }),
                                                            ),
                                                    ]}
                                                />
                                                <Field
                                                    label="شرح ردیف"
                                                    required
                                                    value={item.description}
                                                    onChange={(v) =>
                                                        valuationForm.setData(
                                                            'items',
                                                            valuationForm.data.items.map(
                                                                (row, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...row,
                                                                              description:
                                                                                  v,
                                                                          }
                                                                        : row,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <Field
                                                    label="مقدار"
                                                    required
                                                    type="number"
                                                    min="0.0001"
                                                    step="0.0001"
                                                    value={item.quantity}
                                                    onChange={(v) =>
                                                        valuationForm.setData(
                                                            'items',
                                                            valuationForm.data.items.map(
                                                                (row, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...row,
                                                                              quantity:
                                                                                  v,
                                                                          }
                                                                        : row,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <Field
                                                    label="نرخ واحد"
                                                    required
                                                    type="number"
                                                    min="0"
                                                    step="0.0001"
                                                    value={item.unit_rate}
                                                    onChange={(v) =>
                                                        valuationForm.setData(
                                                            'items',
                                                            valuationForm.data.items.map(
                                                                (row, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...row,
                                                                              unit_rate:
                                                                                  v,
                                                                          }
                                                                        : row,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </div>
                                        ),
                                    )}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            valuationForm.setData('items', [
                                                ...valuationForm.data.items,
                                                {
                                                    stage_id: '',
                                                    contract_milestone_id: '',
                                                    description: '',
                                                    quantity: '1',
                                                    unit_rate: '',
                                                },
                                            ])
                                        }
                                    >
                                        افزودن ردیف صورت‌وضعیت
                                    </Button>
                                    <div>
                                        <Button
                                            disabled={
                                                valuationForm.processing ||
                                                approvedRevisions.length === 0
                                            }
                                        >
                                            ثبت پیش‌نویس صورت‌وضعیت
                                        </Button>
                                    </div>
                                    <InputError
                                        message={
                                            valuationForm.errors.items ||
                                            valuationForm.errors
                                                .advance_recovery ||
                                            valuationForm.errors
                                                .retention_amount ||
                                            valuationForm.errors
                                                .deductions_amount ||
                                            valuationForm.errors
                                                .contract_revision_id ||
                                            valuationForm.errors.idempotency_key
                                        }
                                    />
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>تسویه صورت‌وضعیت</CardTitle>
                                <CardDescription>
                                    پرداخت‌های چندمرحله‌ای از دفترکل مشترک ثبت
                                    می‌شوند و مانده به‌روزرسانی می‌شود.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitSettlement}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <SelectField
                                        label="صورت‌وضعیت تأییدشده"
                                        required
                                        value={settlementForm.data.valuation_id}
                                        onChange={(v) =>
                                            settlementForm.setData(
                                                'valuation_id',
                                                v,
                                            )
                                        }
                                        options={props.valuations
                                            .filter(
                                                (valuation) =>
                                                    [
                                                        'approved',
                                                        'partially_paid',
                                                    ].includes(
                                                        valuation.status,
                                                    ) &&
                                                    valuation.remaining_payable_amount !==
                                                        '0.0000',
                                            )
                                            .map((valuation) => ({
                                                value: String(valuation.id),
                                                label:
                                                    valuation.valuation_number +
                                                    ' · مانده قابل پرداخت ' +
                                                    valuation.remaining_payable_amount +
                                                    ' ' +
                                                    valuation.currency,
                                            }))}
                                    />
                                    <Field
                                        label="مبلغ پرداخت"
                                        required
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        value={settlementForm.data.amount}
                                        onChange={(v) =>
                                            settlementForm.setData('amount', v)
                                        }
                                    />
                                    <SelectField
                                        label="حساب مالی"
                                        required
                                        value={
                                            settlementForm.data
                                                .financial_account_id
                                        }
                                        onChange={(v) =>
                                            settlementForm.setData(
                                                'financial_account_id',
                                                v,
                                            )
                                        }
                                        options={props.financialAccounts.map(
                                            (account) => ({
                                                value: String(account.id),
                                                label: account.name,
                                            }),
                                        )}
                                    />
                                    <Field
                                        label="تاریخ دریافت"
                                        type="datetime-local"
                                        value={settlementForm.data.received_at}
                                        onChange={(v) =>
                                            settlementForm.setData(
                                                'received_at',
                                                v,
                                            )
                                        }
                                    />
                                    <div className="sm:col-span-2">
                                        <Field
                                            label="یادداشت"
                                            value={settlementForm.data.note}
                                            onChange={(v) =>
                                                settlementForm.setData(
                                                    'note',
                                                    v,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Button
                                            disabled={settlementForm.processing}
                                        >
                                            ثبت تسویه
                                        </Button>
                                    </div>
                                    <InputError
                                        message={
                                            settlementForm.errors.amount ||
                                            settlementForm.errors
                                                .financial_account_id ||
                                            settlementForm.errors
                                                .idempotency_key
                                        }
                                    />
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>صورت‌وضعیت‌ها و تاریخچه تأیید</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        {props.valuations.length === 0 ? (
                            <Empty>صورت‌وضعیتی ثبت نشده است.</Empty>
                        ) : (
                            props.valuations.map((valuation) => (
                                <div
                                    key={valuation.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {valuation.valuation_number} ·{' '}
                                            {valuation.valuation_type ===
                                            'final'
                                                ? 'قطعی'
                                                : 'موقت'}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            ناخالص {valuation.gross_amount} ·
                                            خالص {valuation.net_amount} ·
                                            دریافت‌شده{' '}
                                            {valuation.received_amount} · مانده
                                            قابل پرداخت{' '}
                                            {valuation.remaining_payable_amount}{' '}
                                            {valuation.currency}
                                        </p>
                                        {valuation.has_active_correction && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                این صورت‌وضعیت اصلاح شده است؛
                                                مانده سند اصلی برای تسویه فعال
                                                نیست.
                                            </p>
                                        )}
                                        {valuation.cancelled_correction_of_id && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                پیش‌نویس اصلاحی لغوشده برای
                                                صورت‌وضعیت اصلی #
                                                {valuation.cancelled_correction_of_id.toLocaleString(
                                                    'fa-IR',
                                                )}
                                                ؛ سابقه حفظ شده است.
                                            </p>
                                        )}
                                        {valuation.correction_of_id &&
                                            valuation.correction_of_valuation_number && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    اصلاحیه برای{' '}
                                                    {
                                                        valuation.correction_of_valuation_number
                                                    }
                                                </p>
                                            )}
                                        {Number(valuation.retention_amount) >
                                            0 && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {valuation.retention_released_at
                                                    ? 'سپرده آزاد شده است'
                                                    : 'سپرده تا زمان آزادسازی مجاز، قابل دریافت نیست'}
                                                {valuation.retention_release_note
                                                    ? ' · ' +
                                                      valuation.retention_release_note
                                                    : ''}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge
                                            variant={
                                                valuation.status ===
                                                    'approved' ||
                                                valuation.status === 'settled'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {statusLabels[valuation.status] ??
                                                valuation.status}
                                        </Badge>
                                        {props.canManageFinance &&
                                            valuation.status === 'draft' && (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            sendConfirmed(
                                                                base +
                                                                    '/valuations/' +
                                                                    valuation.id +
                                                                    '/approve',
                                                                'valuation-approve',
                                                                'projects.valuation.approve',
                                                                translate(
                                                                    locale,
                                                                    'projects.confirm.approveValuation',
                                                                    {
                                                                        valuation:
                                                                            valuation.id,
                                                                    },
                                                                ),
                                                            )
                                                        }

                                                        className="min-h-11"
                                                    >
                                                        تأیید و ثبت در دفترکل
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (
                                                                window.confirm(
                                                                    'این پیش‌نویس صورت‌وضعیت لغو شود؟ سابقه آن حفظ می‌شود و در صورت اصلاحی بودن، امکان ثبت اصلاحیه جدید آزاد خواهد شد.',
                                                                )
                                                            ) {
                                                                router.post(
                                                                    base +
                                                                        '/valuations/' +
                                                                        valuation.id +
                                                                        '/cancel',
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                            }
                                                        }}

                                                        className="min-h-11"
                                                    >
                                                        لغو پیش‌نویس
                                                    </Button>
                                                </>
                                            )}
                                        {props.canManageFinance &&
                                            valuation.can_release_retention && (
                                                <form
                                                    onSubmit={(event) =>
                                                        submitRetentionRelease(
                                                            event,
                                                            valuation.id,
                                                        )
                                                    }
                                                    className="flex flex-wrap items-end gap-2"
                                                >
                                                    <div className="min-w-52 flex-1">
                                                        <Field
                                                            label="دلیل آزادسازی سپرده"
                                                            value={
                                                                retentionReleaseForm
                                                                    .data
                                                                    .release_note
                                                            }
                                                            onChange={(value) =>
                                                                retentionReleaseForm.setData(
                                                                    'release_note',
                                                                    value,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            retentionReleaseForm.processing ||
                                                            retentionReleaseForm.data.release_note.trim()
                                                                .length < 5
                                                        }

                                                        className="min-h-11"
                                                    >
                                                        آزادسازی سپرده
                                                    </Button>
                                                    <InputError
                                                        message={
                                                            retentionReleaseForm
                                                                .errors
                                                                .release_note ||
                                                            (
                                                                retentionReleaseForm.errors as unknown as Record<
                                                                    string,
                                                                    | string
                                                                    | undefined
                                                                >
                                                            ).valuation
                                                        }
                                                    />
                                                </form>
                                            )}
                                    </div>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>

                {props.canViewFinance && (
                    <Card>
                        <CardHeader>
                            <CardTitle>تاریخچه دریافت‌های صورت‌وضعیت</CardTitle>
                            <CardDescription>
                                هر دریافت به حساب مالی و سند دفترکل مربوط متصل
                                است.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {props.valuationPayments.length === 0 ? (
                                <Empty>
                                    دریافتی برای صورت‌وضعیت‌ها ثبت نشده است.
                                </Empty>
                            ) : (
                                props.valuationPayments.map((payment) => (
                                    <div
                                        key={payment.id}
                                        className="flex flex-wrap items-start justify-between gap-3 rounded-lg border p-3"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {payment.valuation_number} ·{' '}
                                                {payment.amount}{' '}
                                                {payment.currency}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {payment.financial_account_name}{' '}
                                                ·{' '}
                                                {formatPersianDateTime(
                                                    payment.received_at,
                                                )}
                                            </p>
                                            {payment.note && (
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {payment.note}
                                                </p>
                                            )}
                                        </div>
                                        <Badge variant="outline">
                                            سند دفترکل #
                                            {payment.ledger_entry_id.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </Badge>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}
