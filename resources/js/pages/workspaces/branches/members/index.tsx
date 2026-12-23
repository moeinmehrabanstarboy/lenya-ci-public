import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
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
import { normalizeLocale, translate } from '@/lib/locale';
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

const roles: { value: Role; label: string }[] = [
    { value: 'organization_manager', label: 'مدیر سازمان' },
    { value: 'branch_manager', label: 'مدیر شعبه' },
    { value: 'supervisor', label: 'سرپرست شعبه' },
    { value: 'employee', label: 'کارمند' },
    { value: 'viewer', label: 'مشاهده‌گر' },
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
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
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
                        'عملیات گروهی انجام شد؛ نتیجه هر عضو در گزارش زیر آمده است.',
                    );
                },
                onError: () =>
                    setNotice(
                        'ثبت عملیات گروهی انجام نشد؛ انتخاب‌ها و مجوزها را بررسی کنید.',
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
                setNotice('کارمند با موفقیت به شعبه افزوده شد.');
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
                onSuccess: () => setNotice('نقش کارمند به‌روزرسانی شد.'),
                onError: () =>
                    setNotice(
                        'تغییر نقش انجام نشد؛ سطح دسترسی یا عضویت را بررسی کنید.',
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
                            ? 'عضویت کارمند فعال شد.'
                            : 'عضویت کارمند غیرفعال شد.',
                    ),
                onError: () => setNotice('تغییر وضعیت عضویت انجام نشد.'),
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
                onSuccess: () => setNotice('شعبه پیش‌فرض کارمند تغییر کرد.'),
                onError: () => setNotice('تغییر شعبه پیش‌فرض انجام نشد.'),
            },
        );
    }

    function deactivateMember(member: Member) {
        if (
            !window.confirm(
                'عضویت «' + member.name + '» در این شعبه غیرفعال شود؟',
            )
        )
            return;
        router.delete('/branches/' + branch.id + '/members/' + member.user_id, {
            preserveScroll: true,
            onSuccess: () => setNotice('عضویت کارمند در این شعبه غیرفعال شد.'),
            onError: () => setNotice('غیرفعال‌سازی عضویت انجام نشد.'),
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
                'عضویت «' +
                    member.name +
                    '» از «' +
                    branch.name +
                    '» به «' +
                    destination.name +
                    '» منتقل شود؟',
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
                onSuccess: () => setNotice('انتقال عضویت کارمند ثبت شد.'),
                onError: () =>
                    setNotice(
                        'انتقال کارمند انجام نشد؛ دسترسی هر دو شعبه را بررسی کنید.',
                    ),
            },
        );
    }

    return (
        <>
            <Head title={'کارکنان ' + branch.name} />
            <div
                dir="rtl"
                className="workspace-branch-members-page mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="workspace-branch-members-header flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Link
                            href="/dashboard"
                            className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowRight aria-hidden="true" className="size-4" />
                            بازگشت به داشبورد
                        </Link>
                        <p className="text-sm text-muted-foreground">
                            شعبه {branch.code}
                        </p>
                        <h1 className="text-2xl font-bold">
                            مدیریت کارکنان شعبه {branch.name}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            عضویت شعبه‌ای روی هویت و عضویت اصلی Workspace قرار
                            می‌گیرد و مالکیت یا نقش سراسری ایجاد نمی‌کند.
                        </p>
                    </div>
                    <Button type="button" variant="outline" asChild>
                        <Link
                            href={
                                '/workspaces/' +
                                branch.workspace_id +
                                '/branches'
                            }
                        >
                            <Users aria-hidden="true" className="ml-2 size-4" />
                            بازگشت به فهرست شعب
                        </Link>
                    </Button>
                </header>

                {canManage && (
                    <BusinessTaskSection
                        className="workspace-branch-members-panel"
                        title="افزودن کارمند به شعبه"
                        description="فقط کاربرانی قابل افزودن هستند که عضویت فعال در همین Tenant و Workspace دارند."
                    >
                        <form
                            onSubmit={addMember}
                            className="mt-4 grid gap-4 md:grid-cols-[minmax(0,1fr)_14rem_auto] md:items-end"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="branch-member-user">
                                    کاربر Workspace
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
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    required
                                >
                                    <option value="">انتخاب کاربر</option>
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
                                        کاربر واجد شرایط دیگری برای افزودن وجود
                                        ندارد.
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="branch-member-role">
                                    نقش شعبه‌ای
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
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    {assignableRoles.map((item) => (
                                        <option
                                            key={item.value}
                                            value={item.value}
                                        >
                                            {item.label}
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
                                    ? 'در حال افزودن…'
                                    : 'افزودن کارمند'}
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
                                    'افزودن کارمند انجام نشد.'}
                            </p>
                        )}
                    </BusinessTaskSection>
                )}

                <section className="workspace-branch-members-list space-y-4">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold">
                                فهرست کارکنان (
                                {members.total.toLocaleString('fa-IR')})
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                مدیریت نقش، وضعیت، شعبه پیش‌فرض و انتقال کارکنان.
                            </p>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-[minmax(14rem,1fr)_10rem_auto]">
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    aria-label="جست‌وجوی کارکنان"
                                    placeholder="نام یا ایمیل"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="pr-9"
                                />
                            </div>
                            <select
                                aria-label="وضعیت عضویت"
                                value={status}
                                onChange={(event) =>
                                    setStatus(
                                        event.target.value as typeof status,
                                    )
                                }
                                className="h-10 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                                <option value="all">همه</option>
                            </select>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyFilters}
                            >
                                اعمال فیلتر
                            </Button>
                        </div>
                    </div>

                    {canManage && availableBranches.length > 0 && (
                        <div className="rounded-xl border bg-card p-4 sm:p-5">
                            <Label htmlFor="staff-transfer-destination">
                                شعبه مقصد برای انتقال کارکنان
                            </Label>
                            <select
                                id="staff-transfer-destination"
                                value={destinationBranchId}
                                onChange={(event) =>
                                    setDestinationBranchId(event.target.value)
                                }
                                className="mt-2 h-10 w-full max-w-md rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="">انتخاب شعبه مقصد</option>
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
                            selectionLabel={
                                selectedCount.toLocaleString('fa-IR') +
                                ' عضو انتخاب شده'
                            }
                            totalLabel={
                                selectableMemberIds.length.toLocaleString(
                                    'fa-IR',
                                ) + ' عضو قابل مدیریت در این صفحه · سقف ۵۰ مورد'
                            }
                            clearLabel="پاک‌کردن انتخاب"
                        >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={
                                    selectedMemberIds.length === 0 ||
                                    bulkProcessing
                                }
                                onClick={() => bulkUpdateStatus('active')}
                            >
                                <UserCheck
                                    aria-hidden="true"
                                    className="ml-1 size-4"
                                />
                                فعال‌سازی
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={
                                    selectedMemberIds.length === 0 ||
                                    bulkProcessing
                                }
                                onClick={() => bulkUpdateStatus('inactive')}
                            >
                                <UserX
                                    aria-hidden="true"
                                    className="ml-1 size-4"
                                />
                                غیرفعال‌سازی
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
                                    نتیجه عملیات گروهی
                                </p>
                                <span className="text-xs text-muted-foreground">
                                    {bulkResult.requested.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    مورد بررسی شد
                                </span>
                            </div>
                            <div className="mt-2 flex flex-wrap gap-3 text-sm">
                                <span>
                                    موفق:{' '}
                                    {bulkResult.updated.toLocaleString('fa-IR')}
                                </span>
                                <span>
                                    بدون تغییر:{' '}
                                    {bulkResult.unchanged.toLocaleString(
                                        'fa-IR',
                                    )}
                                </span>
                                <span>
                                    ناموفق:{' '}
                                    {bulkResult.failed.toLocaleString('fa-IR')}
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
                                کارمندی برای این فیلتر پیدا نشد
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                فیلترها را تغییر دهید یا یک عضو فعال Workspace
                                را اضافه کنید.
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
                                                aria-label={
                                                    'انتخاب ' + member.name
                                                }
                                                className="mt-1"
                                            />
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="font-semibold">
                                                        {member.name}
                                                    </h3>
                                                    {member.is_default && (
                                                        <span className="rounded-full bg-primary/10 px-2 py-1 text-xs text-primary">
                                                            شعبه پیش‌فرض
                                                        </span>
                                                    )}
                                                    <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
                                                        {member.status ===
                                                        'active'
                                                            ? 'فعال'
                                                            : 'غیرفعال'}
                                                    </span>
                                                </div>
                                                <p
                                                    dir="ltr"
                                                    className="mt-1 text-right text-sm text-muted-foreground"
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
                                                            نقش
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
                                                            className="h-10 rounded-md border bg-background px-3 text-sm"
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
                                                                        {
                                                                            item.label
                                                                        }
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
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        makeDefault(
                                                                            member,
                                                                        )
                                                                    }
                                                                >
                                                                    <Star
                                                                        aria-hidden="true"
                                                                        className="ml-2 size-4"
                                                                    />
                                                                    شعبه پیش‌فرض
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
                                                                    className="ml-2 size-4"
                                                                />
                                                                انتقال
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
                                                                    className="ml-2 size-4"
                                                                />
                                                                غیرفعال‌سازی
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
                                                            فعال‌سازی
                                                        </Button>
                                                    )}
                                                </>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    برای تغییر این عضویت، دسترسی
                                                    مدیر سازمان یا مدیر
                                                    Workspace لازم است.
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
                                صفحه{' '}
                                {members.current_page.toLocaleString('fa-IR')}{' '}
                                از {members.last_page.toLocaleString('fa-IR')}
                            </p>
                            <div className="flex gap-2">
                                {members.prev_page_url && (
                                    <Link
                                        href={members.prev_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        صفحه قبل
                                    </Link>
                                )}
                                {members.next_page_url && (
                                    <Link
                                        href={members.next_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        صفحه بعد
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
                        ? 'تأیید فعال‌سازی گروهی کارکنان'
                        : 'تأیید غیرفعال‌سازی گروهی کارکنان'
                }
                description="وضعیت هر عضو به‌صورت جداگانه در شعبه انتخاب‌شده بررسی می‌شود؛ فقط مجوزهای معتبر و عضویت فعال Workspace پذیرفته خواهد شد."
                confirmLabel={
                    bulkActionPreview?.status === 'active'
                        ? 'فعال‌سازی کارکنان'
                        : 'غیرفعال‌سازی کارکنان'
                }
                cancelLabel="بازگشت"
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
                                      member.role +
                                      ' · ' +
                                      (member.is_default
                                          ? 'شعبه پیش‌فرض'
                                          : 'عضویت عادی'),
                              }))
                        : []
                }
                warning={
                    bulkActionPreview?.status === 'inactive'
                        ? 'اگر عضویت پیش‌فرض کارمند غیرفعال شود، سامانه در صورت وجود عضویت فعال دیگر، شعبه پیش‌فرض را منتقل می‌کند.'
                        : 'فعال‌سازی به فعال بودن عضویت Workspace، سازمان و شعبه وابسته است.'
                }
                pending={bulkProcessing}
                onConfirm={confirmBulkUpdateStatus}
            />
        </>
    );
}
