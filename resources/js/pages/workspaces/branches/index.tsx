import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    ArrowRight,
    BarChart3,
    CheckCircle2,
    Plus,
    Search,
    X,
} from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import BranchCard, {
    type CoreBranch,
} from '@/components/workspaces/core/BranchCard';
import WorkspaceEmptyState from '@/components/workspaces/core/WorkspaceEmptyState';

type Branch = CoreBranch;
type BranchPage = {
    data: Branch[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Props = {
    workspace: { id: number; name: string; organization: string };
    branches: BranchPage;
    replacementBranches: Pick<Branch, 'id' | 'name' | 'code'>[];
    branchQuota: {
        limit: number | null;
        used: number;
        remaining: number | null;
    };
    activeBranchCount: number;
    isReadOnly: boolean;
    canManageBranches: boolean;
    locale?: string;
    filters: {
        search: string;
        status: 'all' | 'active' | 'inactive';
        per_page: number;
    };
};
type BranchForm = {
    name: string;
    phone: string;
    email: string;
    country_code: string;
    province: string;
    city: string;
    address: string;
    postal_code: string;
    is_main: boolean;
    status: string;
};

const defaults: BranchForm = {
    name: '',
    phone: '',
    email: '',
    country_code: '',
    province: '',
    city: '',
    address: '',
    postal_code: '',
    is_main: false,
    status: 'active',
};

const textFields: {
    key: keyof Omit<BranchForm, 'is_main' | 'status'>;
    labelKey: string;
    type?: string;
    required?: boolean;
    maxLength?: number;
}[] = [
    {
        key: 'name',
        labelKey: 'branch.field.name',
        required: true,
        maxLength: 150,
    },
    { key: 'phone', labelKey: 'branch.field.phone', maxLength: 30 },
    {
        key: 'email',
        labelKey: 'branch.field.email',
        type: 'email',
        maxLength: 150,
    },
    { key: 'country_code', labelKey: 'branch.field.countryCode', maxLength: 2 },
    { key: 'province', labelKey: 'branch.field.province', maxLength: 100 },
    { key: 'city', labelKey: 'branch.field.city', maxLength: 100 },
    { key: 'postal_code', labelKey: 'branch.field.postalCode', maxLength: 20 },
];

export default function WorkspaceBranches({
    workspace,
    branches,
    replacementBranches,
    branchQuota,
    activeBranchCount,
    isReadOnly,
    canManageBranches,
    filters,
    locale: localePreference,
}: Props) {
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberLocale = locale === 'fa' ? 'fa-IR' : locale;
    const [editing, setEditing] = useState<Branch | null>(null);
    const [isFormOpen, setIsFormOpen] = useState(false);
    const formPanelRef = useRef<HTMLDivElement>(null);
    const formTriggerRef = useRef<HTMLButtonElement>(null);
    const toastSequenceRef = useRef(0);
    const [toast, setToast] = useState<{
        id: number;
        phase: 'enter' | 'visible' | 'exit';
    } | null>(null);
    const [pendingDelete, setPendingDelete] = useState<Branch | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [replacementBranchId, setReplacementBranchId] = useState<number | ''>(
        '',
    );
    const [deleteError, setDeleteError] = useState('');
    const [feedback, setFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const [search, setSearch] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState<
        'all' | 'active' | 'inactive'
    >(filters.status);
    const form = useForm<BranchForm>(defaults);
    const validation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(locale, 'branch.field.name'),
                required: true,
                maxLength: 150,
            },
            phone: {
                label: translate(locale, 'branch.field.phone'),
                maxLength: 30,
            },
            email: {
                label: translate(locale, 'branch.field.email'),
                type: 'email',
                maxLength: 150,
            },
            country_code: {
                label: translate(locale, 'branch.field.countryCode'),
                minLength: 2,
                maxLength: 2,
            },
            province: {
                label: translate(locale, 'branch.field.province'),
                maxLength: 100,
            },
            city: {
                label: translate(locale, 'branch.field.city'),
                maxLength: 100,
            },
            address: {
                label: translate(locale, 'branch.field.address'),
                maxLength: 1000,
            },
            postal_code: {
                label: translate(locale, 'branch.field.postalCode'),
                maxLength: 20,
            },
        },
        locale,
    );
    const visibleBranches = branches.data;
    const activeTone =
        activeBranchCount >= 8
            ? 'critical'
            : activeBranchCount >= 6
              ? 'warning'
              : 'healthy';
    const activeToneClasses = {
        healthy:
            'border-emerald-500/25 bg-emerald-500/5 text-emerald-700 dark:text-emerald-300',
        warning:
            'border-amber-500/25 bg-amber-500/5 text-amber-800 dark:text-amber-300',
        critical:
            'border-rose-500/25 bg-rose-500/5 text-rose-700 dark:text-rose-300',
    }[activeTone];
    const activeDotClasses = {
        healthy: 'bg-emerald-500',
        warning: 'bg-amber-500',
        critical: 'bg-rose-500',
    }[activeTone];
    const quotaTone =
        branchQuota.remaining === 0 || branchQuota.used >= 8
            ? 'critical'
            : (branchQuota.remaining !== null && branchQuota.remaining <= 2) ||
                branchQuota.used >= 6
              ? 'warning'
              : 'healthy';
    const quotaToneClasses = {
        healthy: 'border-border/70 bg-muted/40 text-muted-foreground',
        warning:
            'border-amber-500/25 bg-amber-500/5 text-amber-800 dark:text-amber-300',
        critical:
            'border-rose-500/25 bg-rose-500/5 text-rose-700 dark:text-rose-300',
    }[quotaTone];
    const quotaDotClasses = {
        healthy: 'bg-muted-foreground/50',
        warning: 'bg-amber-500',
        critical: 'bg-rose-500',
    }[quotaTone];
    const capacityNotice =
        branchQuota.remaining === 0
            ? translate(locale, 'branch.management.capacityFull')
            : activeBranchCount >= 8 ||
                (branchQuota.remaining !== null && branchQuota.remaining <= 2)
              ? translate(locale, 'branch.management.capacityNear')
              : null;
    const toastId = toast?.id ?? null;

    useEffect(() => {
        if (!isFormOpen) return;

        const handlePointerDown = (event: PointerEvent) => {
            const target = event.target;
            if (!(target instanceof Node)) return;
            if (
                formPanelRef.current?.contains(target) ||
                formTriggerRef.current?.contains(target)
            ) {
                return;
            }

            setIsFormOpen(false);
        };

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            setIsFormOpen(false);
            formTriggerRef.current?.focus();
        };

        document.addEventListener('pointerdown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('pointerdown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [isFormOpen]);

    useEffect(() => {
        const refreshBranchCapacity = () => {
            router.reload({
                only: ['branchQuota', 'activeBranchCount'],
            });
        };
        const intervalId = window.setInterval(refreshBranchCapacity, 15_000);

        return () => window.clearInterval(intervalId);
    }, []);

    useEffect(() => {
        if (toastId === null) return;

        const enterFrame = window.requestAnimationFrame(() => {
            setToast((current) =>
                current?.id === toastId
                    ? { ...current, phase: 'visible' }
                    : current,
            );
        });
        const exitTimer = window.setTimeout(() => {
            setToast((current) =>
                current?.id === toastId
                    ? { ...current, phase: 'exit' }
                    : current,
            );
        }, 3000);
        const removeTimer = window.setTimeout(() => {
            setToast((current) => (current?.id === toastId ? null : current));
        }, 3300);

        return () => {
            window.cancelAnimationFrame(enterFrame);
            window.clearTimeout(exitTimer);
            window.clearTimeout(removeTimer);
        };
    }, [toastId]);

    function applyFilters() {
        router.get(
            '/workspaces/' + workspace.id + '/branches',
            {
                search: search.trim(),
                status: statusFilter === 'all' ? '' : statusFilter,
                per_page: filters.per_page,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        if (!validation.validate()) {
            setFeedback({
                type: 'alert',
                message: translate(locale, 'branch.validation.fixErrors'),
            });
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#branch-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }
        validation.clearErrors();
        const wasEditing = Boolean(editing);
        setFeedback({
            type: 'status',
            message: translate(
                locale,
                wasEditing
                    ? 'branch.management.formSavingEdit'
                    : 'branch.management.formSavingCreate',
            ),
        });
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                form.reset();
                form.clearErrors();
                validation.clearErrors();

                if (wasEditing) {
                    setFeedback({
                        type: 'status',
                        message: translate(
                            locale,
                            'branch.management.formSaved',
                        ),
                    });
                    return;
                }

                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.branch.create',
                );
                setIsFormOpen(false);
                setFeedback(null);
                toastSequenceRef.current += 1;
                setToast({
                    id: toastSequenceRef.current,
                    phase: 'enter',
                });
            },
            onError: () =>
                setFeedback({
                    type: 'alert',
                    message: translate(locale, 'branch.management.formFailed'),
                }),
        };
        if (editing) {
            form.put('/branches/' + editing.id, options);
        } else {
            form.post('/workspaces/' + workspace.id + '/branches', options);
        }
    }

    function edit(branch: Branch) {
        setEditing(branch);
        setIsFormOpen(true);
        setPendingDelete(null);
        setReplacementBranchId('');
        setDeleteError('');
        form.setData({
            name: branch.name,
            phone: branch.phone ?? '',
            email: branch.email ?? '',
            country_code: branch.country_code ?? '',
            province: branch.province ?? '',
            city: branch.city ?? '',
            address: branch.address ?? '',
            postal_code: branch.postal_code ?? '',
            is_main: branch.is_main,
            status: branch.status,
        });
        form.clearErrors();
        validation.clearErrors();
        document
            .getElementById('branch-form')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function cancelEdit() {
        setEditing(null);
        setIsFormOpen(false);
        setPendingDelete(null);
        setReplacementBranchId('');
        setDeleteError('');
        form.reset();
        form.clearErrors();
        validation.clearErrors();
    }

    function requestDelete(branch: Branch) {
        if (deleting) return;
        const replacement = branch.is_main
            ? replacementBranches.find(
                  (candidate) => candidate.id !== branch.id,
              )
            : undefined;
        setReplacementBranchId(replacement?.id ?? '');
        setDeleteError('');
        setPendingDelete(branch);
    }

    function confirmDelete() {
        if (!pendingDelete || deleting) return;
        if (pendingDelete.is_main && replacementBranchId === '') {
            setDeleteError(
                translate(
                    locale,
                    'branch.management.deleteMainNeedsReplacement',
                ),
            );
            return;
        }
        setDeleteError('');
        router.delete('/branches/' + pendingDelete.id, {
            data: pendingDelete.is_main
                ? { replacement_branch_id: replacementBranchId }
                : {},
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onSuccess: () => {
                setPendingDelete(null);
                setReplacementBranchId('');
                setFeedback({
                    type: 'status',
                    message: translate(
                        locale,
                        pendingDelete.is_main
                            ? 'branch.management.deleteMainSuccess'
                            : 'branch.management.deleteSuccess',
                    ),
                });
            },
            onError: (errors) =>
                setDeleteError(
                    errors.replacement_branch_id ??
                        translate(locale, 'branch.management.deleteFailed'),
                ),
            onFinish: () => setDeleting(false),
        });
    }

    return (
        <>
            {toast && (
                <div
                    key={toast.id}
                    dir={direction}
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                    className={`pointer-events-none fixed inset-x-4 top-4 z-[90] mx-auto flex max-w-sm items-center gap-3 rounded-2xl border border-emerald-500/20 bg-card/95 p-4 text-card-foreground shadow-xl shadow-emerald-950/10 backdrop-blur-xl transition-all duration-300 ease-out motion-reduce:transition-none sm:inset-x-auto sm:top-6 sm:left-6 ${
                        toast.phase === 'visible'
                            ? 'translate-y-0 scale-100 opacity-100'
                            : toast.phase === 'exit'
                              ? 'translate-y-2 scale-[0.98] opacity-0'
                              : 'translate-y-3 scale-[0.98] opacity-0'
                    }`}
                >
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <CheckCircle2 aria-hidden="true" className="size-5" />
                    </span>
                    <p className="text-sm leading-6 font-semibold">
                        {translate(locale, 'branch.management.createdToast')}
                    </p>
                </div>
            )}
            <Head
                title={
                    translate(locale, 'branch.management.pageTitle') +
                    ' · ' +
                    workspace.name
                }
            />
            <div
                dir={direction}
                className="workspace-command-page workspace-command-page--branches workspace-branches-page mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>{translate(locale, 'branch.management.pageTitle')}</>}
                                    description={<>{workspace.name} · {workspace.organization}</>}
                                    dataTourTarget="workspace-overview"
                                    actions={<>
                <div>
                                        <Link
                                            href="/dashboard"
                                            className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            <ArrowRight aria-hidden="true" className="size-4" />
                                            {translate(
                                                locale,
                                                'branch.management.backToDashboard',
                                            )}
                                        </Link>
                                        
                                        
                                    </div>
                                    <div
                                        data-lenya-tour-target="workspace-actions"
                                        className="flex flex-wrap gap-2"
                                    >
                                        <Button type="button" variant="outline" asChild>
                                            <Link
                                                href={
                                                    '/workspaces/' +
                                                    workspace.id +
                                                    '/branch-reports'
                                                }
                                            >
                                                <BarChart3
                                                    aria-hidden="true"
                                                    className="me-2 size-4"
                                                />
                                                {translate(locale, 'branch.management.reports')}
                                            </Link>
                                        </Button>
                                        {canManageBranches && (
                                            <Button
                                                ref={formTriggerRef}
                                                type="button"
                                                disabled={
                                                    branchQuota.remaining === 0 || isReadOnly
                                                }
                                                aria-expanded={isFormOpen}
                                                aria-controls="branch-form"
                                                onClick={() => {
                                                    if (isFormOpen) {
                                                        setIsFormOpen(false);
                                                        return;
                                                    }
                
                                                    cancelEdit();
                                                    setIsFormOpen(true);
                                                    window.requestAnimationFrame(() => {
                                                        document
                                                            .getElementById('branch-form')
                                                            ?.scrollIntoView({
                                                                behavior: 'smooth',
                                                                block: 'start',
                                                            });
                                                    });
                                                }}
                                            >
                                                {isFormOpen ? (
                                                    <X
                                                        aria-hidden="true"
                                                        className="me-2 size-4"
                                                    />
                                                ) : (
                                                    <Plus
                                                        aria-hidden="true"
                                                        className="me-2 size-4"
                                                    />
                                                )}
                                                {translate(
                                                    locale,
                                                    isFormOpen
                                                        ? 'branch.management.closeForm'
                                                        : 'branch.management.addBranch',
                                                )}
                                            </Button>
                                        )}
                                    </div>
                </>}
                                ></PageContextHeader>

                <div
                    className="workspace-branches-quota flex flex-wrap items-center gap-x-3 gap-y-2 text-xs"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-3 py-1.5 font-medium transition-colors duration-300 motion-reduce:transition-none ${activeToneClasses}`}
                    >
                        <span
                            aria-hidden="true"
                            className={`size-2 shrink-0 rounded-full transition-colors duration-300 motion-reduce:transition-none ${activeDotClasses}`}
                        />
                        <span>
                            {translate(
                                locale,
                                'branch.management.activeBranches',
                            )}
                            :
                        </span>
                        <strong className="tabular-nums">
                            {activeBranchCount.toLocaleString(numberLocale)}
                        </strong>
                    </span>
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-3 py-1.5 transition-colors duration-300 motion-reduce:transition-none ${quotaToneClasses}`}
                    >
                        <span
                            aria-hidden="true"
                            className={`size-1.5 shrink-0 rounded-full ${quotaDotClasses}`}
                        />
                        {branchQuota.limit === null ? (
                            <>
                                {translate(
                                    locale,
                                    'branch.management.quotaUsed',
                                )}
                                :{' '}
                                <strong className="font-semibold text-foreground tabular-nums">
                                    {branchQuota.used.toLocaleString(
                                        numberLocale,
                                    )}
                                </strong>
                                ·{' '}
                                {translate(
                                    locale,
                                    'branch.management.unlimited',
                                )}
                            </>
                        ) : (
                            <>
                                {translate(
                                    locale,
                                    'branch.management.quotaUsed',
                                )}
                                :{' '}
                                <strong className="font-semibold tabular-nums">
                                    {branchQuota.used.toLocaleString(
                                        numberLocale,
                                    )}
                                </strong>
                                {' / '}
                                {branchQuota.limit.toLocaleString(numberLocale)}
                            </>
                        )}
                    </span>
                    {capacityNotice && (
                        <span
                            className={`font-medium ${quotaToneClasses
                                .split(' ')
                                .filter(
                                    (name) =>
                                        name.startsWith('text-') ||
                                        name.startsWith('dark:text-'),
                                )
                                .join(' ')}`}
                        >
                            {capacityNotice}
                        </span>
                    )}
                    {isReadOnly && (
                        <span className="text-muted-foreground">
                            {translate(locale, 'branch.management.readOnly')}
                        </span>
                    )}
                </div>

                {feedback && (
                    <p
                        role={feedback.type}
                        aria-live={
                            feedback.type === 'alert' ? 'assertive' : 'polite'
                        }
                        aria-atomic="true"
                        className="workspace-branches-feedback rounded-lg border px-4 py-3 text-sm"
                    >
                        {feedback.message}
                    </p>
                )}

                {canManageBranches && (
                    <div
                        ref={formPanelRef}
                        aria-hidden={!isFormOpen}
                        inert={!isFormOpen}
                        className={`grid overflow-hidden transition-[grid-template-rows,opacity,transform] duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none ${
                            isFormOpen
                                ? 'translate-y-0 grid-rows-[1fr] opacity-100'
                                : 'pointer-events-none -translate-y-2 grid-rows-[0fr] opacity-0'
                        }`}
                    >
                        <div className="min-h-0 overflow-hidden">
                            <BusinessTaskSection
                                id="branch-form"
                                className="workspace-branches-form scroll-mt-6"
                                title={translate(
                                    locale,
                                    editing
                                        ? 'branch.management.formEditTitle'
                                        : 'branch.management.formCreateTitle',
                                )}
                                description={translate(
                                    locale,
                                    'branch.management.formDescription',
                                )}
                            >
                                <form
                                    noValidate
                                    onSubmit={submit}
                                    className="space-y-5"
                                >
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {textFields.map(
                                            ({
                                                key,
                                                labelKey,
                                                type,
                                                required,
                                                maxLength,
                                            }) => (
                                                <div
                                                    key={key}
                                                    className="space-y-2"
                                                >
                                                    <Label
                                                        htmlFor={
                                                            'branch-' + key
                                                        }
                                                    >
                                                        {translate(
                                                            locale,
                                                            labelKey,
                                                        )}
                                                        {required ? ' *' : ''}
                                                    </Label>
                                                    <Input
                                                        id={'branch-' + key}
                                                        type={type ?? 'text'}
                                                        dir={
                                                            key === 'email'
                                                                ? 'ltr'
                                                                : direction
                                                        }
                                                        required={required}
                                                        maxLength={maxLength}
                                                        value={form.data[key]}
                                                        onChange={(event) => {
                                                            form.setData(
                                                                key,
                                                                event.target
                                                                    .value,
                                                            );
                                                            form.clearErrors(
                                                                key,
                                                            );
                                                            validation.clearFieldError(
                                                                key,
                                                            );
                                                        }}
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                key,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            form.errors[key] ??
                                                            validation.errors[
                                                                key
                                                            ],
                                                        )}
                                                        className="h-11 rounded-xl bg-background/80 shadow-sm transition-[border-color,box-shadow] focus-visible:ring-2 focus-visible:ring-primary/20"
                                                    />
                                                    <InputError
                                                        message={
                                                            form.errors[key] ??
                                                            validation.errors[
                                                                key
                                                            ]
                                                        }
                                                    />
                                                </div>
                                            ),
                                        )}
                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="branch-address">
                                                {translate(
                                                    locale,
                                                    'branch.field.address',
                                                )}
                                            </Label>
                                            <textarea
                                                id="branch-address"
                                                rows={3}
                                                dir={direction}
                                                maxLength={1000}
                                                value={form.data.address}
                                                onChange={(event) => {
                                                    form.setData(
                                                        'address',
                                                        event.target.value,
                                                    );
                                                    form.clearErrors('address');
                                                    validation.clearFieldError(
                                                        'address',
                                                    );
                                                }}
                                                onBlur={() =>
                                                    validation.validateField(
                                                        'address',
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    form.errors.address ??
                                                    validation.errors.address,
                                                )}
                                                className="w-full rounded-xl border border-input bg-background/80 px-3 py-3 text-sm shadow-sm transition-[border-color,box-shadow] outline-none focus-visible:ring-2 focus-visible:ring-primary/20"
                                            />
                                            <InputError
                                                message={
                                                    form.errors.address ??
                                                    validation.errors.address
                                                }
                                            />
                                        </div>
                                    </div>

                                    <div className="flex flex-col gap-4 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex flex-wrap items-center gap-5">
                                            <label className="inline-flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 rounded border-input accent-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    checked={form.data.is_main}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'is_main',
                                                            event.target
                                                                .checked,
                                                        )
                                                    }
                                                />
                                                {translate(
                                                    locale,
                                                    'branch.management.mainBranch',
                                                )}
                                            </label>
                                            <div className="flex items-center gap-2">
                                                <Label htmlFor="branch-status">
                                                    {translate(
                                                        locale,
                                                        'branch.management.status',
                                                    )}
                                                </Label>
                                                <select
                                                    id="branch-status"
                                                    value={form.data.status}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'status',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-xl border border-input bg-background px-3 text-sm shadow-sm transition-[border-color,box-shadow] outline-none focus-visible:ring-2 focus-visible:ring-primary/20"
                                                >
                                                    <option value="active">
                                                        {translate(
                                                            locale,
                                                            'branch.management.active',
                                                        )}
                                                    </option>
                                                    <option value="inactive">
                                                        {translate(
                                                            locale,
                                                            'branch.management.inactive',
                                                        )}
                                                    </option>
                                                </select>
                                            </div>
                                            <InputError
                                                message={form.errors.is_main}
                                            />
                                            <InputError
                                                message={form.errors.status}
                                            />
                                        </div>
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={form.processing}
                                                onClick={cancelEdit}
                                            >
                                                <X
                                                    aria-hidden="true"
                                                    className="me-1 size-4"
                                                />
                                                {translate(
                                                    locale,
                                                    'branch.management.closeForm',
                                                )}
                                            </Button>
                                            <Button
                                                type="submit"
                                                disabled={
                                                    form.processing ||
                                                    (!editing &&
                                                        (branchQuota.remaining ===
                                                            0 ||
                                                            isReadOnly))
                                                }
                                            >
                                                {translate(
                                                    locale,
                                                    form.processing
                                                        ? 'branch.management.saving'
                                                        : editing
                                                          ? 'branch.management.saveChanges'
                                                          : 'branch.management.create',
                                                )}
                                            </Button>
                                        </div>
                                    </div>
                                    {(Object.keys(form.errors).length > 0 ||
                                        Object.keys(validation.errors).length >
                                            0) && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive dark:text-destructive-foreground"
                                        >
                                            {translate(
                                                locale,
                                                'branch.validation.fixErrors',
                                            )}
                                        </p>
                                    )}
                                </form>
                            </BusinessTaskSection>
                        </div>
                    </div>
                )}

                <section
                    data-lenya-tour-target="workspace-list"
                    className="workspace-branches-list space-y-4"
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold">
                                {translate(
                                    locale,
                                    'branch.management.listTitle',
                                    {
                                        total: branches.total.toLocaleString(
                                            numberLocale,
                                        ),
                                    },
                                )}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branch.management.mainFirst',
                                )}
                            </p>
                            <p
                                className="mt-1 text-xs text-muted-foreground"
                                aria-live="polite"
                                aria-atomic="true"
                            >
                                {translate(
                                    locale,
                                    'branch.management.resultsRange',
                                    {
                                        from: (
                                            branches.from ?? 0
                                        ).toLocaleString(numberLocale),
                                        to: (branches.to ?? 0).toLocaleString(
                                            numberLocale,
                                        ),
                                        total: branches.total.toLocaleString(
                                            numberLocale,
                                        ),
                                    },
                                )}
                            </p>
                        </div>
                        <div className="workspace-branches-toolbar grid gap-2 sm:grid-cols-[minmax(14rem,1fr)_10rem_auto]">
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    aria-label={translate(
                                        locale,
                                        'branch.management.searchLabel',
                                    )}
                                    placeholder={translate(
                                        locale,
                                        'branch.management.searchPlaceholder',
                                    )}
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="pe-9"
                                />
                            </div>
                            <select
                                aria-label={translate(
                                    locale,
                                    'branch.management.statusFilter',
                                )}
                                value={statusFilter}
                                onChange={(event) =>
                                    setStatusFilter(
                                        event.target
                                            .value as typeof statusFilter,
                                    )
                                }
                                className="h-11 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="all">
                                    {translate(
                                        locale,
                                        'branch.management.allStatuses',
                                    )}
                                </option>
                                <option value="active">
                                    {translate(
                                        locale,
                                        'branch.management.active',
                                    )}
                                </option>
                                <option value="inactive">
                                    {translate(
                                        locale,
                                        'branch.management.inactive',
                                    )}
                                </option>
                            </select>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyFilters}
                            >
                                {translate(
                                    locale,
                                    'branch.management.applyFilters',
                                )}
                            </Button>
                        </div>
                    </div>

                    {branches.total === 0 ? (
                        <WorkspaceEmptyState
                            title={translate(
                                locale,
                                'branch.management.emptyTitle',
                            )}
                            description={translate(
                                locale,
                                'branch.management.emptyDescription',
                            )}
                        />
                    ) : visibleBranches.length === 0 ? (
                        <div className="workspace-branches-no-results rounded-xl border border-dashed p-8 text-center">
                            <p className="font-medium">
                                {translate(
                                    locale,
                                    'branch.management.noResults',
                                )}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branch.management.noResultsDescription',
                                )}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-4"
                                onClick={() => {
                                    setSearch('');
                                    setStatusFilter('all');
                                }}
                            >
                                {translate(
                                    locale,
                                    'branch.management.clearFilters',
                                )}
                            </Button>
                        </div>
                    ) : (
                        <div className="grid gap-3">
                            {visibleBranches.map((branch) => (
                                <BranchCard
                                    key={branch.id}
                                    branch={branch}
                                    canManageBranches={canManageBranches}
                                    onEdit={edit}
                                    onDelete={requestDelete}
                                />
                            ))}
                        </div>
                    )}

                    {branches.last_page > 1 && (
                        <div className="workspace-branches-pagination flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branch.management.pagination',
                                    {
                                        current:
                                            branches.current_page.toLocaleString(
                                                numberLocale,
                                            ),
                                        last: branches.last_page.toLocaleString(
                                            numberLocale,
                                        ),
                                    },
                                )}
                            </p>
                            <div className="flex gap-2">
                                {branches.prev_page_url && (
                                    <Link
                                        href={branches.prev_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        {translate(
                                            locale,
                                            'branch.management.previous',
                                        )}
                                    </Link>
                                )}
                                {branches.next_page_url && (
                                    <Link
                                        href={branches.next_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        {translate(
                                            locale,
                                            'branch.management.next',
                                        )}
                                    </Link>
                                )}
                            </div>
                        </div>
                    )}
                </section>

                {pendingDelete && (
                    <section
                        role="group"
                        aria-labelledby="delete-branch-title"
                        aria-describedby="delete-branch-description"
                        className="workspace-branches-delete rounded-xl border border-destructive/30 bg-destructive/5 p-4 sm:p-5"
                    >
                        <h2 id="delete-branch-title" className="font-semibold">
                            {translate(locale, 'branch.management.deleteTitle')}
                        </h2>
                        <p
                            id="delete-branch-description"
                            className="mt-1 text-sm text-muted-foreground"
                        >
                            {translate(
                                locale,
                                'branch.management.deleteConfirm',
                                {
                                    name: pendingDelete.name,
                                },
                            )}{' '}
                            {translate(
                                locale,
                                pendingDelete.is_main
                                    ? 'branch.management.deleteMainDescription'
                                    : 'branch.management.deleteRecordsDescription',
                            )}
                        </p>
                        {pendingDelete.is_main && (
                            <div className="mt-4 max-w-md space-y-2">
                                <Label htmlFor="replacement-branch">
                                    {translate(
                                        locale,
                                        'branch.management.replacementLabel',
                                    )}
                                </Label>
                                <select
                                    id="replacement-branch"
                                    value={replacementBranchId}
                                    onChange={(event) =>
                                        setReplacementBranchId(
                                            event.target.value
                                                ? Number(event.target.value)
                                                : '',
                                        )
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">
                                        {translate(
                                            locale,
                                            'branch.management.replacementPlaceholder',
                                        )}
                                    </option>
                                    {replacementBranches
                                        .filter(
                                            (branch) =>
                                                branch.id !== pendingDelete.id,
                                        )
                                        .map((branch) => (
                                            <option
                                                key={branch.id}
                                                value={branch.id}
                                            >
                                                {branch.name} ({branch.code})
                                            </option>
                                        ))}
                                </select>
                                {!replacementBranches.some(
                                    (branch) => branch.id !== pendingDelete.id,
                                ) && (
                                    <p className="text-sm text-destructive dark:text-destructive-foreground">
                                        {translate(
                                            locale,
                                            'branch.management.replacementEmpty',
                                        )}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={
                                    deleting ||
                                    (pendingDelete.is_main &&
                                        replacementBranchId === '')
                                }
                                onClick={confirmDelete}
                            >
                                {translate(
                                    locale,
                                    deleting
                                        ? 'branch.management.deleting'
                                        : 'branch.management.delete',
                                )}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={deleting}
                                onClick={() => {
                                    setPendingDelete(null);
                                    setReplacementBranchId('');
                                    setDeleteError('');
                                }}
                            >
                                {translate(locale, 'branch.management.cancel')}
                            </Button>
                        </div>
                        {(deleting || deleteError) && (
                            <p
                                role={deleteError ? 'alert' : 'status'}
                                aria-live={deleteError ? 'assertive' : 'polite'}
                                aria-atomic="true"
                                className="mt-3 text-sm text-muted-foreground"
                            >
                                {deleting
                                    ? translate(
                                          locale,
                                          'branch.management.deletingBranch',
                                      )
                                    : deleteError}
                            </p>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}
