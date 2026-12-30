import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    ArrowRight,
    Search,
    UserPlus,
    Users,
    ArrowLeftRight,
    UserX,
    UserCheck,
    Star,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import BulkActionConfirmDialog from '@/components/workspaces/core/BulkActionConfirmDialog';
import BulkActionToolbar from '@/components/workspaces/core/BulkActionToolbar';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useBulkSelection } from '@/hooks/use-bulk-selection';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

type Role =
    | 'organization_manager'
    | 'branch_manager'
    | 'supervisor'
    | 'employee'
    | 'viewer';
type Member = {
    id: number;
    user_id: number;
    name: string;
    email: string;
    role: Role;
    status: 'active' | 'inactive';
    is_default: boolean;
};
type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Props = {
    branch: {
        id: number;
        name: string;
        code: string;
        is_main: boolean;
        workspace_id: number;
    };
    members: Page<Member>;
    availableMembers: { id: number; name: string; email: string }[];
    availableBranches: { id: number; name: string }[];
    canManage: boolean;
    canAssignElevatedRoles: boolean;
    currentUserId: number;
    bulkResult?: {
        requested: number;
        updated: number;
        unchanged: number;
        failed: number;
        status: 'active' | 'inactive';
        items: {
            userId: number;
            name: string;
            outcome: 'updated' | 'unchanged' | 'failed';
            message: string;
        }[];
    } | null;
    filters: { search: string; status: 'active' | 'inactive' | 'all' };
};

const roles: { value: Role; labelKey: string }[] = [
    {
        value: 'organization_manager',
        labelKey: 'branchMembers.roleOrganizationManager',
    },
    { value: 'branch_manager', labelKey: 'branchMembers.roleBranchManager' },
    { value: 'supervisor', labelKey: 'branchMembers.roleSupervisor' },
    { value: 'employee', labelKey: 'branchMembers.roleEmployee' },
    { value: 'viewer', labelKey: 'branchMembers.roleViewer' },
];

export default function BranchMembersPage({
    branch,
    members,
    availableMembers,
    availableBranches,
    canManage,
    canAssignElevatedRoles,
    currentUserId,
    bulkResult,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [notice, setNotice] = useState('');
    const [destinationBranchId, setDestinationBranchId] = useState('');
    const [bulkProcessing, setBulkProcessing] = useState(false);
    const [bulkActionPreview, setBulkActionPreview] = useState<{
        status: 'active' | 'inactive';
        userIds: number[];
    } | null>(null);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const formatNumber = (value: number) => numberFormatter.format(value);
    const roleLabel = (role: Role) => {
        const roleKeys: Record<Role, string> = {
            organization_manager: 'branchMembers.roleOrganizationManager',
            branch_manager: 'branchMembers.roleBranchManager',
            supervisor: 'branchMembers.roleSupervisor',
            employee: 'branchMembers.roleEmployee',
            viewer: 'branchMembers.roleViewer',
        };

        return translate(locale, roleKeys[role]);
    };
    const addForm = useForm({ user_id: 0, role: 'employee' as Role });
    const addValidation = useSmartFormValidation(
        addForm.data,
        {
            user_id: {
                label: translate(locale, 'forms.field.workspaceUser'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            role: {
                label: translate(locale, 'forms.field.branchRole'),
                required: true,
            },
        },
        locale,
    );
    const assignableRoles = canAssignElevatedRoles
        ? roles
        : roles.filter(
              (item) =>
                  !['organization_manager', 'branch_manager'].includes(
                      item.value,
                  ),
          );
    const canManageMember = (member: Member) =>
        canManage &&
        (canAssignElevatedRoles ||
            !['organization_manager', 'branch_manager'].includes(member.role));
    const selectableMembers = members.data.filter(
        (member) => canManageMember(member) && member.user_id !== currentUserId,
    );
    const selectableMemberIds = selectableMembers.map(
        (member) => member.user_id,
    );
    const {
        selectedIds: selectedMemberIds,
        validSelectedIds,
        selectedCount,
        maxSelection: branchMaxSelection,
        selectionLimitReached: branchSelectionLimitReached,
        allSelected: allSelectableSelected,
        toggle: toggleMemberSelection,
        toggleAll: toggleAllMembers,
        clear: clearSelectedMembers,
    } = useBulkSelection(selectableMemberIds, branch.id);

    function bulkUpdateStatus(nextStatus: 'active' | 'inactive') {
        const userIds = validSelectedIds;

        if (userIds.length === 0 || bulkProcessing) return;

        setBulkActionPreview({ status: nextStatus, userIds });
    }

    function confirmBulkUpdateStatus() {
        if (!bulkActionPreview || bulkProcessing) return;

        const { status, userIds } = bulkActionPreview;
        setBulkActionPreview(null);
        setBulkProcessing(true);
        setNotice('');

        router.post(
            '/branches/' + branch.id + '/members/bulk-status',
            { user_ids: userIds, status },
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.branch.member.bulk_status.update',
                    );
                    clearSelectedMembers();
                    setNotice(
                        translate(locale, 'branchMembers.noticeBulkDone'),
                    );
                },
                onError: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeBulkFailed'),
                    ),
                onFinish: () => setBulkProcessing(false),
            },
        );
    }

    function applyFilters() {
        router.get(
            '/branches/' + branch.id + '/members',
            {
                search: search.trim(),
                status: status === 'all' ? '' : status,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function addMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (addForm.processing) return;

        if (!addValidation.validate()) {
            document
                .querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
            return;
        }

        setNotice('');
        addForm.post('/branches/' + branch.id + '/members', {
            preserveScroll: true,
            onSuccess: () => {
                addForm.reset();
                addValidation.clearErrors();
                setNotice(translate(locale, 'branchMembers.noticeAddSuccess'));
            },
        });
    }

    function updateMember(member: Member, nextRole: Role) {
        router.patch(
            '/branches/' + branch.id + '/members/' + member.user_id,
            {
                role: nextRole,
                status: member.status,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeRoleUpdated'),
                    ),
                onError: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeRoleFailed'),
                    ),
            },
        );
    }

    function setMemberStatus(
        member: Member,
        nextStatus: 'active' | 'inactive',
    ) {
        router.patch(
            '/branches/' + branch.id + '/members/' + member.user_id,
            {
                role: member.role,
                status: nextStatus,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        nextStatus === 'active'
                            ? translate(locale, 'branchMembers.noticeActivated')
                            : translate(
                                  locale,
                                  'branchMembers.noticeDeactivated',
                              ),
                    ),
                onError: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeStatusFailed'),
                    ),
            },
        );
    }

    function makeDefault(member: Member) {
        router.post(
            '/branches/' +
                branch.id +
                '/members/' +
                member.user_id +
                '/default',
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeDefaultChanged'),
                    ),
                onError: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeDefaultFailed'),
                    ),
            },
        );
    }

    function deactivateMember(member: Member) {
        if (
            !window.confirm(
                translate(locale, 'branchMembers.confirmDeactivate', {
                    name: member.name,
                }),
            )
        )
            return;
        router.delete('/branches/' + branch.id + '/members/' + member.user_id, {
            preserveScroll: true,
            onSuccess: () =>
                setNotice(
                    translate(locale, 'branchMembers.noticeDeactivateSuccess'),
                ),
            onError: () =>
                setNotice(
                    translate(locale, 'branchMembers.noticeDeactivateFailed'),
                ),
        });
    }

    function transferMember(member: Member) {
        if (destinationBranchId === '') return;
        const destination = availableBranches.find(
            (item) => item.id === Number(destinationBranchId),
        );
        if (
            !destination ||
            !window.confirm(
                translate(locale, 'branchMembers.confirmTransfer', {
                    name: member.name,
                    source: branch.name,
                    destination: destination.name,
                }),
            )
        )
            return;

        router.post(
            '/branches/' +
                branch.id +
                '/members/' +
                member.user_id +
                '/transfer',
            {
                destination_branch_id: Number(destinationBranchId),
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        translate(
                            locale,
                            'branchMembers.noticeTransferSuccess',
                        ),
                    ),
                onError: () =>
                    setNotice(
                        translate(locale, 'branchMembers.noticeTransferFailed'),
                    ),
            },
        );
    }

    return (
        <>
            <Head
                title={translate(locale, 'branchMembers.pageTitle', {
                    branch: branch.name,
                })}
            />
            <div
                dir={direction}
                className="workspace-branch-members-page mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={
                        <>
                            {translate(locale, 'branchMembers.heading', {
                                branch: branch.name,
                            })}
                        </>
                    }
                    description={
                        <>{translate(locale, 'branchMembers.description')}</>
                    }
                    eyebrow={
                        <>
                            {translate(locale, 'branchMembers.branchCode', {
                                code: branch.code,
                            })}
                        </>
                    }
                    dataTourTarget="workspace-overview"
                    actions={
                        <>
                            <div>
                                <Link
                                    href="/dashboard"
                                    className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                >
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {translate(
                                        locale,
                                        'branchMembers.backDashboard',
                                    )}
                                </Link>
                            </div>
                            <Button type="button" variant="outline" asChild>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        branch.workspace_id +
                                        '/branches'
                                    }
                                >
                                    <Users
                                        aria-hidden="true"
                                        className="ml-2 size-4"
                                    />
                                    {translate(
                                        locale,
                                        'branchMembers.backBranches',
                                    )}
                                </Link>
                            </Button>
                        </>
                    }
                ></PageContextHeader>

                {canManage && (
                    <BusinessTaskSection
                        className="workspace-branch-members-panel"
                        title={translate(locale, 'branchMembers.addTitle')}
                        description={translate(
                            locale,
                            'branchMembers.addDescription',
                        )}
                    >
                        <form
                            data-lenya-tour-target="workspace-actions"
                            onSubmit={addMember}
                            className="mt-4 grid gap-4 md:grid-cols-[minmax(0,1fr)_14rem_auto] md:items-end"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="branch-member-user">
                                    {translate(
                                        locale,
                                        'branchMembers.workspaceUser',
                                    )}
                                </Label>
                                <select
                                    id="branch-member-user"
                                    value={addForm.data.user_id || ''}
                                    aria-invalid={Boolean(
                                        addValidation.errors.user_id ||
                                        addForm.errors.user_id,
                                    )}
                                    aria-describedby={
                                        addValidation.errors.user_id
                                            ? 'branch-member-user-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        addValidation.validateField('user_id')
                                    }
                                    onChange={(event) => {
                                        addForm.setData(
                                            'user_id',
                                            Number(event.target.value),
                                        );
                                        addForm.clearErrors('user_id');
                                        addValidation.clearFieldError(
                                            'user_id',
                                        );
                                    }}
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    required
                                >
                                    <option value="">
                                        {translate(
                                            locale,
                                            'branchMembers.selectUser',
                                        )}
                                    </option>
                                    {availableMembers.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.name} — {user.email}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="branch-member-user-error"
                                    message={
                                        addValidation.errors.user_id ??
                                        addForm.errors.user_id
                                    }
                                />
                                {availableMembers.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'branchMembers.noEligibleUsers',
                                        )}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="branch-member-role">
                                    {translate(
                                        locale,
                                        'branchMembers.branchRole',
                                    )}
                                </Label>
                                <select
                                    id="branch-member-role"
                                    value={addForm.data.role}
                                    aria-invalid={Boolean(
                                        addValidation.errors.role ||
                                        addForm.errors.role,
                                    )}
                                    aria-describedby={
                                        addValidation.errors.role
                                            ? 'branch-member-role-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        addValidation.validateField('role')
                                    }
                                    onChange={(event) => {
                                        addForm.setData(
                                            'role',
                                            event.target.value as Role,
                                        );
                                        addForm.clearErrors('role');
                                        addValidation.clearFieldError('role');
                                    }}
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    {assignableRoles.map((item) => (
                                        <option
                                            key={item.value}
                                            value={item.value}
                                        >
                                            {translate(locale, item.labelKey)}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="branch-member-role-error"
                                    message={
                                        addValidation.errors.role ??
                                        addForm.errors.role
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={
                                    addForm.processing ||
                                    addForm.data.user_id === 0
                                }
                            >
                                <UserPlus
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                {addForm.processing
                                    ? translate(locale, 'branchMembers.adding')
                                    : translate(
                                          locale,
                                          'branchMembers.addMember',
                                      )}
                            </Button>
                        </form>
                        {notice && (
                            <p
                                role="status"
                                className="mt-3 text-sm text-green-700"
                            >
                                {notice}
                            </p>
                        )}
                        {Object.keys(addForm.errors).length > 0 && (
                            <p
                                role="alert"
                                className="mt-3 text-sm text-destructive"
                            >
                                {addForm.errors.user_id ??
                                    addForm.errors.role ??
                                    translate(locale, 'branchMembers.addError')}
                            </p>
                        )}
                    </BusinessTaskSection>
                )}

                <section
                    data-lenya-tour-target="workspace-members"
                    className="workspace-branch-members-list space-y-4"
                >
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold">
                                {translate(locale, 'branchMembers.listTitle', {
                                    total: formatNumber(members.total),
                                })}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branchMembers.listDescription',
                                )}
                            </p>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-[minmax(14rem,1fr)_10rem_auto]">
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    aria-label={translate(
                                        locale,
                                        'branchMembers.searchLabel',
                                    )}
                                    placeholder={translate(
                                        locale,
                                        'branchMembers.searchPlaceholder',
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
                                    'branchMembers.statusLabel',
                                )}
                                value={status}
                                onChange={(event) =>
                                    setStatus(
                                        event.target.value as typeof status,
                                    )
                                }
                                className="h-11 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="active">
                                    {translate(locale, 'branchMembers.active')}
                                </option>
                                <option value="inactive">
                                    {translate(
                                        locale,
                                        'branchMembers.inactive',
                                    )}
                                </option>
                                <option value="all">
                                    {translate(locale, 'branchMembers.all')}
                                </option>
                            </select>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyFilters}
                            >
                                {translate(locale, 'branchMembers.applyFilter')}
                            </Button>
                        </div>
                    </div>

                    {canManage && availableBranches.length > 0 && (
                        <div className="rounded-xl border bg-card p-4 sm:p-5">
                            <Label htmlFor="staff-transfer-destination">
                                {translate(
                                    locale,
                                    'branchMembers.transferDestinationLabel',
                                )}
                            </Label>
                            <select
                                id="staff-transfer-destination"
                                value={destinationBranchId}
                                onChange={(event) =>
                                    setDestinationBranchId(event.target.value)
                                }
                                className="mt-2 h-11 w-full max-w-md rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="">
                                    {translate(
                                        locale,
                                        'branchMembers.selectDestination',
                                    )}
                                </option>
                                {availableBranches.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}

                    {canManage && selectableMemberIds.length > 0 ? (
                        <BulkActionToolbar
                            selectedCount={selectedCount}
                            totalCount={selectableMemberIds.length}
                            allSelected={allSelectableSelected}
                            onToggleAll={toggleAllMembers}
                            onClear={clearSelectedMembers}
                            limitReached={
                                branchSelectionLimitReached &&
                                selectableMemberIds.length > selectedCount
                            }
                            limitReachedLabel={translate(
                                locale,
                                'bulkAction.selection.limitReached',
                                {
                                    count: numberFormatter.format(
                                        branchMaxSelection,
                                    ),
                                },
                            )}
                            selectionLabel={translate(
                                locale,
                                'branchMembers.selectionLabel',
                                {
                                    count: formatNumber(selectedCount),
                                },
                            )}
                            totalLabel={translate(
                                locale,
                                'branchMembers.selectionTotal',
                                {
                                    count: formatNumber(
                                        selectableMemberIds.length,
                                    ),
                                    limit: formatNumber(branchMaxSelection),
                                },
                            )}
                            clearLabel={translate(
                                locale,
                                'branchMembers.clearSelection',
                            )}
                        >
                            <Button
                                type="button"
                                size="sm"
                                className="min-h-11"
                                variant="outline"
                                disabled={
                                    selectedMemberIds.length === 0 ||
                                    bulkProcessing
                                }
                                onClick={() => bulkUpdateStatus('active')}
                            >
                                <UserCheck
                                    aria-hidden="true"
                                    className="me-1 size-4"
                                />
                                {translate(
                                    locale,
                                    'branchMembers.bulkActivate',
                                )}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                className="min-h-11"
                                variant="outline"
                                disabled={
                                    selectedMemberIds.length === 0 ||
                                    bulkProcessing
                                }
                                onClick={() => bulkUpdateStatus('inactive')}
                            >
                                <UserX
                                    aria-hidden="true"
                                    className="me-1 size-4"
                                />
                                {translate(
                                    locale,
                                    'branchMembers.bulkDeactivate',
                                )}
                            </Button>
                        </BulkActionToolbar>
                    ) : null}

                    {bulkResult ? (
                        <div
                            role={bulkResult.failed > 0 ? 'alert' : 'status'}
                            className={
                                'workspace-members-bulk-result rounded-xl border p-4 ' +
                                (bulkResult.failed > 0
                                    ? 'border-amber-500/40 bg-amber-500/5'
                                    : 'border-emerald-500/30 bg-emerald-500/5')
                            }
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-semibold">
                                    {translate(
                                        locale,
                                        'branchMembers.bulkResultTitle',
                                    )}
                                </p>
                                <span className="text-xs text-muted-foreground">
                                    {translate(
                                        locale,
                                        'branchMembers.reviewedCount',
                                        {
                                            count: formatNumber(
                                                bulkResult.requested,
                                            ),
                                        },
                                    )}
                                </span>
                            </div>
                            <div className="mt-2 flex flex-wrap gap-3 text-sm">
                                <span>
                                    {translate(locale, 'branchMembers.success')}
                                    : {formatNumber(bulkResult.updated)}
                                </span>
                                <span>
                                    {translate(
                                        locale,
                                        'branchMembers.unchanged',
                                    )}
                                    : {formatNumber(bulkResult.unchanged)}
                                </span>
                                <span>
                                    {translate(locale, 'branchMembers.failed')}:{' '}
                                    {formatNumber(bulkResult.failed)}
                                </span>
                            </div>
                            <ul className="mt-3 grid gap-2 text-sm">
                                {bulkResult.items.map((item) => (
                                    <li
                                        key={item.userId}
                                        className="flex flex-wrap justify-between gap-2 border-t border-border/70 pt-2"
                                    >
                                        <span className="font-medium">
                                            {item.name}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {item.message}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null}

                    {members.data.length === 0 ? (
                        <div className="workspace-branch-members-empty rounded-xl border border-dashed p-8 text-center">
                            <Users
                                aria-hidden="true"
                                className="mx-auto size-8 text-muted-foreground"
                            />
                            <p className="mt-3 font-medium">
                                {translate(locale, 'branchMembers.emptyTitle')}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branchMembers.emptyDescription',
                                )}
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3">
                            {members.data.map((member) => (
                                <article
                                    key={member.id}
                                    className="workspace-branch-member-card rounded-xl border bg-card p-4"
                                >
                                    <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                                        <div className="flex min-w-0 items-start gap-3">
                                            <Checkbox
                                                checked={selectedMemberIds.includes(
                                                    member.user_id,
                                                )}
                                                disabled={
                                                    !canManageMember(member) ||
                                                    member.user_id ===
                                                        currentUserId ||
                                                    (branchSelectionLimitReached &&
                                                        !selectedMemberIds.includes(
                                                            member.user_id,
                                                        )) ||
                                                    bulkProcessing
                                                }
                                                onCheckedChange={(checked) =>
                                                    toggleMemberSelection(
                                                        member.user_id,
                                                        checked === true,
                                                    )
                                                }
                                                aria-label={translate(
                                                    locale,
                                                    'branchMembers.selectMember',
                                                    { name: member.name },
                                                )}
                                                className="mt-1"
                                            />
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="font-semibold">
                                                        {member.name}
                                                    </h3>
                                                    {member.is_default && (
                                                        <span className="rounded-full bg-primary/10 px-2 py-1 text-xs text-primary">
                                                            {translate(
                                                                locale,
                                                                'branchMembers.defaultBranch',
                                                            )}
                                                        </span>
                                                    )}
                                                    <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
                                                        {member.status ===
                                                        'active'
                                                            ? translate(
                                                                  locale,
                                                                  'branchMembers.active',
                                                              )
                                                            : translate(
                                                                  locale,
                                                                  'branchMembers.inactive',
                                                              )}
                                                    </span>
                                                </div>
                                                <p
                                                    dir="ltr"
                                                    className="mt-1 text-start text-sm text-muted-foreground"
                                                >
                                                    {member.email}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-end gap-2">
                                            {canManageMember(member) ? (
                                                <>
                                                    <div className="space-y-1">
                                                        <Label
                                                            htmlFor={
                                                                'role-' +
                                                                member.user_id
                                                            }
                                                        >
                                                            {translate(
                                                                locale,
                                                                'branchMembers.memberRole',
                                                            )}
                                                        </Label>
                                                        <select
                                                            id={
                                                                'role-' +
                                                                member.user_id
                                                            }
                                                            value={member.role}
                                                            onChange={(event) =>
                                                                updateMember(
                                                                    member,
                                                                    event.target
                                                                        .value as Role,
                                                                )
                                                            }
                                                            className="h-11 rounded-md border bg-background px-3 text-sm"
                                                        >
                                                            {assignableRoles.map(
                                                                (item) => (
                                                                    <option
                                                                        key={
                                                                            item.value
                                                                        }
                                                                        value={
                                                                            item.value
                                                                        }
                                                                    >
                                                                        {translate(
                                                                            locale,
                                                                            item.labelKey,
                                                                        )}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                    </div>
                                                    {member.status ===
                                                    'active' ? (
                                                        <>
                                                            {!member.is_default && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    className="min-h-11"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        makeDefault(
                                                                            member,
                                                                        )
                                                                    }
                                                                >
                                                                    <Star
                                                                        aria-hidden="true"
                                                                        className="me-2 size-4"
                                                                    />
                                                                    {translate(
                                                                        locale,
                                                                        'branchMembers.defaultBranch',
                                                                    )}
                                                                </Button>
                                                            )}
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                disabled={
                                                                    destinationBranchId ===
                                                                    ''
                                                                }
                                                                onClick={() =>
                                                                    transferMember(
                                                                        member,
                                                                    )
                                                                }
                                                            >
                                                                <ArrowLeftRight
                                                                    aria-hidden="true"
                                                                    className="me-2 size-4"
                                                                />
                                                                {translate(
                                                                    locale,
                                                                    'branchMembers.actionTransfer',
                                                                )}
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="destructive"
                                                                onClick={() =>
                                                                    deactivateMember(
                                                                        member,
                                                                    )
                                                                }
                                                            >
                                                                <UserX
                                                                    aria-hidden="true"
                                                                    className="me-2 size-4"
                                                                />
                                                                {translate(
                                                                    locale,
                                                                    'branchMembers.actionDeactivate',
                                                                )}
                                                            </Button>
                                                        </>
                                                    ) : (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setMemberStatus(
                                                                    member,
                                                                    'active',
                                                                )
                                                            }
                                                        >
                                                            {translate(
                                                                locale,
                                                                'branchMembers.actionActivate',
                                                            )}
                                                        </Button>
                                                    )}
                                                </>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        'branchMembers.permissionRequired',
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}

                    {members.last_page > 1 && (
                        <div className="flex items-center justify-between border-t pt-4">
                            <p className="text-sm text-muted-foreground">
                                {translate(locale, 'branchMembers.pagination', {
                                    current: formatNumber(members.current_page),
                                    last: formatNumber(members.last_page),
                                })}
                            </p>
                            <div className="flex gap-2">
                                {members.prev_page_url && (
                                    <Link
                                        href={members.prev_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        {translate(
                                            locale,
                                            'branchMembers.previous',
                                        )}
                                    </Link>
                                )}
                                {members.next_page_url && (
                                    <Link
                                        href={members.next_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        {translate(
                                            locale,
                                            'branchMembers.next',
                                        )}
                                    </Link>
                                )}
                            </div>
                        </div>
                    )}
                </section>
            </div>
            <BulkActionConfirmDialog
                open={bulkActionPreview !== null}
                onOpenChange={(open) => {
                    if (!open) setBulkActionPreview(null);
                }}
                title={
                    bulkActionPreview?.status === 'active'
                        ? translate(
                              locale,
                              'branchMembers.bulkConfirmActivateTitle',
                          )
                        : translate(
                              locale,
                              'branchMembers.bulkConfirmDeactivateTitle',
                          )
                }
                description={translate(
                    locale,
                    'branchMembers.bulkConfirmDescription',
                )}
                confirmLabel={
                    bulkActionPreview?.status === 'active'
                        ? translate(
                              locale,
                              'branchMembers.bulkConfirmActivateLabel',
                          )
                        : translate(
                              locale,
                              'branchMembers.bulkConfirmDeactivateLabel',
                          )
                }
                cancelLabel={translate(
                    locale,
                    'branchMembers.bulkConfirmCancel',
                )}
                items={
                    bulkActionPreview
                        ? members.data
                              .filter((member) =>
                                  bulkActionPreview.userIds.includes(
                                      member.user_id,
                                  ),
                              )
                              .map((member) => ({
                                  id: member.user_id,
                                  label: member.name,
                                  description:
                                      roleLabel(member.role) +
                                      ' · ' +
                                      (member.is_default
                                          ? translate(
                                                locale,
                                                'branchMembers.bulkRoleDefault',
                                            )
                                          : translate(
                                                locale,
                                                'branchMembers.bulkRoleRegular',
                                            )),
                              }))
                        : []
                }
                warning={
                    bulkActionPreview?.status === 'inactive'
                        ? translate(
                              locale,
                              'branchMembers.bulkWarningDeactivate',
                          )
                        : translate(locale, 'branchMembers.bulkWarningActivate')
                }
                pending={bulkProcessing}
                onConfirm={confirmBulkUpdateStatus}
            />
        </>
    );
}
