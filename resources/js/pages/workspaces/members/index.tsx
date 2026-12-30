import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    ArrowRight,
    Crown,
    UserCheck,
    UserPlus,
    UserX,
    Trash2,
    Copy,
    Pencil,
} from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import BulkActionConfirmDialog from '@/components/workspaces/core/BulkActionConfirmDialog';
import BulkActionToolbar from '@/components/workspaces/core/BulkActionToolbar';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Checkbox } from '@/components/ui/checkbox';
import { useBulkSelection } from '@/hooks/use-bulk-selection';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
    manageableRoles: string[];
    status: string;
    canReceiveOwnership: boolean;
    canManage: boolean;
    canBulkManage: boolean;
    isCurrentUser: boolean;
};

type CustomRole = { key: string; name: string; permissions: string[] };
type PermissionDefinition = {
    id: number;
    code: string;
    permissionKey: string;
    name: string;
    description: string | null;
};
type PermissionGroup = { label: string; permissions: Record<string, string> };
type PendingRoleConfirmation =
    | { kind: 'delete-role'; role: CustomRole }
    | { kind: 'delete-permission'; definition: PermissionDefinition };

type OwnershipTransfer = {
    id: number;
    recipientName: string | null;
    recipientEmail: string | null;
    expiresAt: string;
};

type Invitation = {
    id: number;
    email: string;
    role: string;
    expiresAt: string;
};

type AuditActivity = {
    id: number;
    title: string;
    details: string | null;
    actorName: string | null;
    occurredAt: string;
};

type Props = {
    workspace: { id: number; name: string };
    memberQuota: {
        limit: number | null;
        used: number;
        remaining: number | null;
    };
    canManageMembers: boolean;
    canInviteMembers: boolean;
    isReadOnly: boolean;
    customRoles: CustomRole[];
    permissionGroups: Record<string, PermissionGroup>;
    permissionDefinitions: PermissionDefinition[];
    canManagePermissionDefinitions: boolean;
    canManageRoles: boolean;
    canCreateRoles: boolean;
    members: Member[];
    invitations: Invitation[];
    ownershipTransfers: OwnershipTransfer[];
    auditEvents: AuditActivity[];
    canGrantAdmin: boolean;
    canTransferOwnership: boolean;
    canCancelOwnershipTransfers: boolean;
    invitationBulkResult?: {
        requested: number;
        revoked: number;
        failed: number;
        items: {
            invitationId: number;
            email: string;
            outcome: 'revoked' | 'failed';
            message: string;
        }[];
    } | null;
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
};

type MutationOptions = NonNullable<Parameters<typeof router.patch>[2]>;

export default function WorkspaceMembers({
    workspace,
    memberQuota,
    members,
    invitations,
    ownershipTransfers,
    auditEvents,
    canGrantAdmin,
    canTransferOwnership,
    canCancelOwnershipTransfers,
    bulkResult,
    invitationBulkResult,
    customRoles,
    permissionGroups,
    permissionDefinitions,
    canManagePermissionDefinitions,
    canManageRoles,
    canCreateRoles,
    canManageMembers,
    canInviteMembers,
    isReadOnly,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const form = useForm({ email: '', role: 'member' });
    const invitationErrors = form.errors as typeof form.errors & {
        plan?: string;
    };
    const roleForm = useForm({ name: '', permissions: [] as string[] });
    const permissionDefinitionForm = useForm({
        code: '',
        name: '',
        description: '',
    });
    const [editingRoleKey, setEditingRoleKey] = useState<string | null>(null);
    const [copyingRole, setCopyingRole] = useState<CustomRole | null>(null);
    const [copyRoleName, setCopyRoleName] = useState('');
    const [copyRoleError, setCopyRoleError] = useState<string | null>(null);
    const [pendingRoleConfirmation, setPendingRoleConfirmation] =
        useState<PendingRoleConfirmation | null>(null);
    const invitationValidation = useSmartFormValidation(
        form.data,
        {
            email: {
                label: translate(locale, 'forms.field.inviteEmail'),
                type: 'email',
                required: true,
                maxLength: 255,
            },
            role: {
                label: translate(locale, 'forms.field.role'),
                required: true,
                maxLength: 64,
            },
        },
        locale,
    );
    const roleValidation = useSmartFormValidation(
        roleForm.data,
        {
            name: {
                label: translate(locale, 'forms.field.customRoleName'),
                required: true,
                maxLength: 100,
            },
            permissions: {
                label: translate(locale, 'forms.field.rolePermissions'),
                required: true,
                minItems: 1,
            },
        },
        locale,
    );
    const permissionDefinitionValidation = useSmartFormValidation(
        permissionDefinitionForm.data,
        {
            code: {
                label: translate(locale, 'workspace.rbac.definitionCodeLabel'),
                required: true,
                maxLength: 40,
            },
            name: {
                label: translate(locale, 'workspace.rbac.definitionNameLabel'),
                required: true,
                maxLength: 100,
            },
            description: {
                label: translate(
                    locale,
                    'workspace.rbac.definitionDescriptionLabel',
                ),
                required: false,
                maxLength: 500,
            },
        },
        locale,
    );
    const mutationRef = useRef(false);
    const [pendingMutation, setPendingMutation] = useState<string | null>(null);
    const [feedback, setFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const [ownershipTarget, setOwnershipTarget] = useState<Member | null>(null);
    const [ownershipPassword, setOwnershipPassword] = useState('');
    const [ownershipPasswordError, setOwnershipPasswordError] = useState<
        string | null
    >(null);
    const [bulkActionPreview, setBulkActionPreview] = useState<{
        status: 'active' | 'inactive';
        userIds: number[];
    } | null>(null);
    const [invitationBulkPreview, setInvitationBulkPreview] = useState<{
        invitationIds: number[];
    } | null>(null);
    const selectableMembers = members.filter(
        (member) =>
            member.canBulkManage &&
            member.role !== 'owner' &&
            !member.isCurrentUser,
    );
    const selectableMemberIds = selectableMembers.map((member) => member.id);
    const selectableInvitationIds = canInviteMembers
        ? invitations.map((invitation) => invitation.id)
        : [];
    const {
        selectedIds: selectedInvitationIds,
        validSelectedIds: validSelectedInvitationIds,
        selectedCount: selectedInvitationCount,
        maxSelection: invitationMaxSelection,
        selectionLimitReached: invitationSelectionLimitReached,
        allSelected: allInvitationsSelected,
        toggle: toggleInvitationSelection,
        toggleAll: toggleAllInvitations,
        clear: clearSelectedInvitations,
    } = useBulkSelection(selectableInvitationIds, workspace.id);
    const {
        selectedIds: selectedMemberIds,
        validSelectedIds,
        selectedCount,
        maxSelection: memberMaxSelection,
        selectionLimitReached: memberSelectionLimitReached,
        allSelected: allSelectableSelected,
        toggle: toggleMemberSelection,
        toggleAll: toggleAllSelectableMembers,
        clear: clearSelectedMembers,
    } = useBulkSelection(selectableMemberIds, workspace.id);

    function bulkUpdateStatus(status: 'active' | 'inactive') {
        const userIds = validSelectedIds;

        if (userIds.length === 0 || pendingMutation !== null) return;

        setBulkActionPreview({ status, userIds });
    }

    function confirmBulkUpdateStatus() {
        if (!bulkActionPreview || pendingMutation !== null) return;

        const { status, userIds } = bulkActionPreview;
        setBulkActionPreview(null);
        runMutation(
            'bulk-member-status:' + status,
            'عملیات گروهی وضعیت اعضا ثبت شد. نتیجه هر عضو در گزارش زیر نمایش داده می‌شود.',
            'ثبت عملیات گروهی کامل نشد. وضعیت هر عضو را در گزارش بررسی کنید.',
            (options) =>
                router.post(
                    '/workspaces/' + workspace.id + '/members/bulk-status',
                    { user_ids: userIds, status },
                    options,
                ),
            () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.member.bulk_status.update',
                );
                clearSelectedMembers();
            },
        );
    }

    function prepareBulkRevokeInvitations() {
        if (
            validSelectedInvitationIds.length === 0 ||
            pendingMutation !== null
        ) {
            return;
        }

        setInvitationBulkPreview({
            invitationIds: validSelectedInvitationIds,
        });
    }

    function confirmBulkRevokeInvitations() {
        if (!invitationBulkPreview || pendingMutation !== null) return;

        const invitationIds = invitationBulkPreview.invitationIds;
        setInvitationBulkPreview(null);
        runMutation(
            'bulk-invitations-revoke',
            'لغو گروهی دعوت‌نامه‌ها انجام شد. نتیجه هر دعوت جداگانه گزارش شده است.',
            'لغو گروهی دعوت‌نامه‌ها کامل نشد. وضعیت هر دعوت را بررسی کنید.',
            (options) =>
                router.post(
                    '/workspaces/' + workspace.id + '/invitations/bulk-revoke',
                    { invitation_ids: invitationIds },
                    options,
                ),
            () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.invitation.bulk_revoke',
                );
                clearSelectedInvitations();
            },
        );
    }

    function runMutation(
        key: string,
        successMessage: string,
        errorMessage: string,
        action: (options: MutationOptions) => void,
        afterSuccess?: () => void,
    ) {
        if (mutationRef.current) return;

        mutationRef.current = true;
        setPendingMutation(key);
        setFeedback({
            type: 'status',
            message: translate(locale, 'workspace.rbac.roleCreating'),
        });

        action({
            preserveScroll: true,
            onSuccess: () => {
                setFeedback({ type: 'status', message: successMessage });
                afterSuccess?.();
            },
            onError: () =>
                setFeedback({ type: 'alert', message: errorMessage }),
            onFinish: () => {
                mutationRef.current = false;
                setPendingMutation(null);
            },
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!invitationValidation.validate()) {
            document
                .querySelector<HTMLElement>(
                    '#member-email[aria-invalid="true"]',
                )
                ?.focus();
            return;
        }

        form.post('/workspaces/' + workspace.id + '/members', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse('workspace', 'workspace.member.add');
                form.reset('email');
                invitationValidation.clearErrors();
            },
        });
    }

    function roleLabel(role: string) {
        if (['owner', 'admin', 'manager', 'member'].includes(role)) {
            return translate(locale, 'workspace.rbac.role.' + role);
        }

        return (
            customRoles.find((item) => item.key === role)?.name ??
            translate(locale, 'workspace.rbac.role.custom')
        );
    }

    function permissionGroupLabel(groupKey: string, fallback: string) {
        const key = 'workspace.rbac.group.' + groupKey;
        const translated = translate(locale, key);
        return translated === key ? fallback : translated;
    }

    function permissionDisplayLabel(permission: string, fallback: string) {
        const key = 'workspace.rbac.permission.' + permission;
        const translated = translate(locale, key);
        return translated === key ? fallback : translated;
    }

    function submitRole(event: FormEvent) {
        event.preventDefault();
        if (roleForm.processing) return;

        if (!roleValidation.validate()) {
            document
                .querySelector<HTMLElement>(
                    '#custom-role-name[aria-invalid="true"]',
                )
                ?.focus();
            return;
        }

        const finishRoleMutation = (featureKey: string) => {
            recordPlatformFeatureUse('workspace', featureKey);
            roleForm.reset();
            roleValidation.clearErrors();
            setEditingRoleKey(null);
        };

        if (editingRoleKey) {
            roleForm.patch(
                '/workspaces/' + workspace.id + '/roles/' + editingRoleKey,
                {
                    preserveScroll: true,
                    onSuccess: () =>
                        finishRoleMutation('workspace.role.update'),
                },
            );
            return;
        }

        roleForm.post('/workspaces/' + workspace.id + '/roles', {
            preserveScroll: true,
            onSuccess: () => finishRoleMutation('workspace.role.create'),
        });
    }

    function submitPermissionDefinition(event: FormEvent) {
        event.preventDefault();

        if (permissionDefinitionForm.processing || pendingMutation !== null)
            return;
        if (!permissionDefinitionValidation.validate()) return;

        permissionDefinitionForm.post(
            '/workspaces/' + workspace.id + '/permissions',
            {
                preserveScroll: true,
                onSuccess: () => {
                    recordPlatformFeatureUse(
                        'workspace',
                        'workspace.permission.create',
                    );
                    permissionDefinitionForm.reset();
                    permissionDefinitionValidation.clearErrors();
                    setFeedback({
                        type: 'status',
                        message: translate(
                            locale,
                            'workspace.rbac.definitionCreated',
                        ),
                    });
                },
            },
        );
    }

    function deletePermissionDefinition(definition: PermissionDefinition) {
        if (pendingMutation !== null) return;
        setPendingRoleConfirmation({ kind: 'delete-permission', definition });
    }

    function editRole(role: CustomRole) {
        setEditingRoleKey(role.key);
        roleForm.setData({
            name: role.name,
            permissions: [...role.permissions],
        });
        roleForm.clearErrors();
        roleValidation.clearErrors();
    }

    function cancelRoleEdit() {
        setEditingRoleKey(null);
        roleForm.reset();
        roleForm.clearErrors();
        roleValidation.clearErrors();
    }

    function copyRole(role: CustomRole) {
        if (pendingMutation !== null) return;
        setCopyingRole(role);
        setCopyRoleName(
            role.name +
                ' - ' +
                translate(locale, 'workspace.rbac.roleCopySuffix'),
        );
        setCopyRoleError(null);
    }

    function closeRoleCopyDialog(open: boolean) {
        if (open || pendingMutation !== null) return;
        setCopyingRole(null);
        setCopyRoleName('');
        setCopyRoleError(null);
    }

    function submitRoleCopy(event: FormEvent) {
        event.preventDefault();
        if (!copyingRole || pendingMutation !== null) return;

        const name = copyRoleName.trim();
        if (name.length === 0 || name.length > 100) {
            setCopyRoleError(
                translate(locale, 'workspace.rbac.roleCopyFailed'),
            );
            return;
        }

        const role = copyingRole;
        runMutation(
            'role-copy:' + role.key,
            translate(locale, 'workspace.rbac.roleCopied', { name: role.name }),
            translate(locale, 'workspace.rbac.roleCopyFailed'),
            (options) =>
                router.post(
                    '/workspaces/' +
                        workspace.id +
                        '/roles/' +
                        role.key +
                        '/copy',
                    { name },
                    options,
                ),
            () => {
                setCopyingRole(null);
                setCopyRoleName('');
                setCopyRoleError(null);
            },
        );
    }

    function togglePermission(permission: string, checked: boolean) {
        const selected = roleForm.data.permissions;
        roleForm.setData(
            'permissions',
            checked
                ? [...new Set([...selected, permission])]
                : selected.filter((item) => item !== permission),
        );
        roleForm.clearErrors('permissions');
        roleValidation.clearFieldError('permissions');
    }

    function deleteRole(role: CustomRole) {
        if (pendingMutation !== null) return;
        setPendingRoleConfirmation({ kind: 'delete-role', role });
    }

    function confirmPendingRoleAction() {
        const action = pendingRoleConfirmation;
        if (!action || pendingMutation !== null) return;

        if (action.kind === 'delete-role') {
            const { role } = action;
            runMutation(
                'role:' + role.key,
                translate(locale, 'workspace.rbac.roleDeleted', {
                    name: role.name,
                }),
                translate(locale, 'workspace.rbac.roleDeleteFailed'),
                (options) =>
                    router.delete(
                        '/workspaces/' + workspace.id + '/roles/' + role.key,
                        options,
                    ),
                () => setPendingRoleConfirmation(null),
            );
            return;
        }

        const { definition } = action;
        runMutation(
            'permission-definition:' + definition.id,
            translate(locale, 'workspace.rbac.definitionDeleted', {
                name: definition.name,
            }),
            translate(locale, 'workspace.rbac.definitionDeleteFailed'),
            (options) =>
                router.delete(
                    '/workspaces/' +
                        workspace.id +
                        '/permissions/' +
                        definition.id,
                    options,
                ),
            () => setPendingRoleConfirmation(null),
        );
    }

    function update(member: Member, field: 'role' | 'status', value: string) {
        if (member.role === 'owner' || value === member[field]) return;

        const confirmation =
            field === 'role'
                ? value === 'admin'
                    ? 'نقش «' +
                      member.name +
                      '» به مدیر ارشد ارتقا یابد؟ مدیر ارشد می‌تواند تنظیمات، اعضا و عملیات Workspace را مدیریت کند اما مالکیت و اشتراک در اختیار مالک باقی می‌ماند.'
                    : value === 'manager'
                      ? 'نقش «' +
                        member.name +
                        '» به مدیر ارتقا یابد؟ مدیر به عملیات مدیریتی مجاز این فضای کاری دسترسی خواهد داشت.'
                      : 'نقش «' +
                        member.name +
                        '» به عضو تغییر کند؟ دسترسی‌های مدیریتی او حذف می‌شود.'
                : value === 'inactive'
                  ? 'عضویت «' +
                    member.name +
                    '» غیرفعال شود؟ دسترسی او به این فضای کاری قطع می‌شود.'
                  : 'عضویت «' + member.name + '» دوباره فعال شود؟';

        if (!window.confirm(confirmation)) return;

        runMutation(
            'member:' + member.id,
            'تغییر دسترسی «' + member.name + '» با موفقیت ثبت شد.',
            'تغییر دسترسی ثبت نشد. مجوز و وضعیت فعلی عضو را بررسی کنید.',
            (options) =>
                router.patch(
                    '/workspaces/' + workspace.id + '/members/' + member.id,
                    {
                        role: field === 'role' ? value : member.role,
                        status: field === 'status' ? value : member.status,
                    },
                    options,
                ),
            () =>
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.member.update',
                ),
        );
    }

    function remove(member: Member) {
        if (
            !window.confirm(
                'عضویت «' + member.name + '» از این فضای کاری حذف شود؟',
            )
        )
            return;

        runMutation(
            'member:' + member.id,
            'عضویت «' + member.name + '» حذف شد.',
            'حذف عضویت انجام نشد. وضعیت و مجوز دسترسی را بررسی کنید.',
            (options) =>
                router.delete(
                    '/workspaces/' + workspace.id + '/members/' + member.id,
                    options,
                ),
            () =>
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.member.remove',
                ),
        );
    }

    function resendInvitation(invitation: Invitation) {
        if (pendingMutation !== null) return;

        if (
            !window.confirm(
                'برای «' +
                    invitation.email +
                    '» دعوت تازه‌ای با یک پیوند جدید ارسال شود؟ پیوند قبلی باطل خواهد شد.',
            )
        )
            return;

        runMutation(
            'resend:' + invitation.id,
            'دعوت‌نامه تازه برای ' + invitation.email + ' ایجاد و ارسال شد.',
            'ارسال مجدد دعوت‌نامه انجام نشد. وضعیت دعوت و تنظیمات ایمیل را بررسی کنید.',
            (options) =>
                router.post(
                    '/workspaces/' +
                        workspace.id +
                        '/invitations/' +
                        invitation.id +
                        '/resend',
                    {},
                    options,
                ),
        );
    }

    function leaveWorkspace(member: Member) {
        if (
            !member.isCurrentUser ||
            member.role === 'owner' ||
            pendingMutation !== null
        )
            return;

        if (
            !window.confirm(
                'از فضای کاری «' +
                    workspace.name +
                    '» خارج شوید؟ دسترسی شما به این فضا قطع می‌شود و عضویت شما در فضای حساب حفظ خواهد شد.',
            )
        )
            return;

        runMutation(
            'leave:' + member.id,
            'در حال خروج از فضای کاری...',
            'خروج از فضای کاری انجام نشد. اگر مالک هستید، ابتدا مالکیت را منتقل کنید.',
            (options) =>
                router.post(
                    '/workspaces/' + workspace.id + '/leave',
                    {},
                    options,
                ),
        );
    }

    function transferOwnership(member: Member) {
        if (!member.canReceiveOwnership || pendingMutation !== null) return;

        setOwnershipPassword('');
        setOwnershipPasswordError(null);
        setOwnershipTarget(member);
    }

    function submitOwnershipTransfer(event: FormEvent) {
        event.preventDefault();

        if (!ownershipTarget || !ownershipPassword || mutationRef.current) {
            setOwnershipPasswordError('رمز عبور فعلی را وارد کنید.');
            return;
        }

        mutationRef.current = true;
        setPendingMutation('ownership:' + ownershipTarget.id);
        setOwnershipPasswordError(null);
        setFeedback({
            type: 'status',
            message: 'در حال ثبت درخواست انتقال مالکیت...',
        });

        router.post(
            '/workspaces/' +
                workspace.id +
                '/members/' +
                ownershipTarget.id +
                '/transfer-ownership',
            { current_password: ownershipPassword },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFeedback({
                        type: 'status',
                        message:
                            'درخواست انتقال مالکیت برای «' +
                            ownershipTarget.name +
                            '» ارسال شد؛ انتقال پس از پذیرش او انجام می‌شود.',
                    });
                    setOwnershipTarget(null);
                    setOwnershipPassword('');
                },
                onError: (errors) => {
                    setOwnershipPasswordError(errors.current_password ?? null);
                    setFeedback({
                        type: 'alert',
                        message:
                            'درخواست انتقال مالکیت ثبت نشد. اطلاعات عضویت و رمز عبور را بررسی کنید.',
                    });
                },
                onFinish: () => {
                    mutationRef.current = false;
                    setPendingMutation(null);
                },
            },
        );
    }

    function closeOwnershipDialog(open: boolean) {
        if (open || pendingMutation !== null) return;

        setOwnershipTarget(null);
        setOwnershipPassword('');
        setOwnershipPasswordError(null);
    }

    function cancelOwnershipTransfer(transfer: OwnershipTransfer) {
        if (pendingMutation !== null) return;

        if (
            !window.confirm(
                'درخواست انتقال مالکیت به «' +
                    (transfer.recipientName ??
                        transfer.recipientEmail ??
                        'عضو') +
                    '» لغو شود؟',
            )
        )
            return;

        runMutation(
            'ownership-cancel:' + transfer.id,
            'درخواست انتقال مالکیت لغو شد.',
            'لغو درخواست انتقال مالکیت انجام نشد.',
            (options) =>
                router.post(
                    '/workspaces/' +
                        workspace.id +
                        '/ownership-transfers/' +
                        transfer.id +
                        '/cancel',
                    {},
                    options,
                ),
        );
    }

    function revoke(invitation: Invitation) {
        if (!window.confirm('دعوت ' + invitation.email + ' لغو شود؟')) return;

        runMutation(
            'invitation:' + invitation.id,
            'دعوت‌نامه ' + invitation.email + ' لغو شد.',
            'لغو دعوت‌نامه انجام نشد. دوباره وضعیت آن را بررسی کنید.',
            (options) =>
                router.delete(
                    '/workspaces/' +
                        workspace.id +
                        '/invitations/' +
                        invitation.id,
                    options,
                ),
        );
    }

    return (
        <>
            <Head title={'اعضای ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--members workspace-members-page mx-auto max-w-5xl space-y-6 p-4 sm:p-6"
            >
                <PageContextHeader
                                    title={<>مدیریت اعضا</>}
                                    description={<>{workspace.name}</>}
                                    backAction={<>
                <Link
                                        href="/dashboard"
                                        className="mb-3 flex items-center gap-2 text-sm text-muted-foreground"
                                    >
                                        <ArrowRight className="size-4" />
                                        بازگشت به داشبورد
                                    </Link>
                </>}
                                    dataTourTarget="workspace-overview"
                                >
                                    <div className="workspace-members-header">
                <p
                                        className="mt-2 text-sm text-muted-foreground"
                                        aria-live="polite"
                                    >
                                        اعضای فعال: {numberFormatter.format(memberQuota.used)}{' '}
                                        از{' '}
                                        {memberQuota.limit === null
                                            ? 'سقف در پلن تعیین نشده'
                                            : numberFormatter.format(memberQuota.limit)}
                                        {memberQuota.remaining === 0 &&
                                            ' · ظرفیت تکمیل شده است'}
                                    </p>
                                    {isReadOnly && (
                                        <p
                                            className="workspace-members-readonly mt-2 rounded-lg border px-3 py-2 text-sm text-muted-foreground"
                                            role="status"
                                        >
                                            این فضای کاری به‌دلیل سهمیه پلن فقط‌خواندنی است؛
                                            می‌توانید دسترسی اعضای فعلی را کاهش دهید یا دعوت‌ها را
                                            لغو کنید، اما افزودن عضو و افزایش دسترسی ممکن نیست.
                                        </p>
                                    )}
                                    </div>
                                </PageContextHeader>
                {feedback && (
                    <p
                        role={feedback.type}
                        aria-live={
                            feedback.type === 'alert' ? 'assertive' : 'polite'
                        }
                        aria-atomic="true"
                        className="workspace-members-feedback rounded-lg border px-4 py-3 text-sm"
                    >
                        {feedback.message}
                    </p>
                )}

                {canInviteMembers && (
                    <BusinessTaskSection
                        className="workspace-member-invite-card"
                        title="دعوت عضو جدید"
                        description="دعوت‌نامه با ایمیل کاربر و محدودیت سهمیه Workspace ایجاد می‌شود."
                    >
                        <p className="text-sm text-muted-foreground">
                            با ثبت این فرم، دعوت‌نامه در سامانه ایجاد می‌شود.
                            ارسال و تحویل ایمیل به تنظیمات کانال ایمیل وابسته
                            است؛ تا پیش از تکمیل آن، دریافت ایمیل را قطعی فرض
                            نکنید. دعوت‌نامه تا ۷۲ ساعت برای پذیرش معتبر است و
                            پذیرش فقط با حساب دارای همان ایمیل امکان‌پذیر است.
                            {memberQuota.limit === null ||
                            memberQuota.remaining === null
                                ? ' برای این پلن سقف جداگانه‌ای برای تعداد اعضا تعریف نشده است.'
                                : memberQuota.remaining === 0
                                  ? ' ظرفیت اعضای این فضا تکمیل شده است؛ برای دعوت عضو جدید، ابتدا یک عضویت را غیرفعال کنید یا پلن را تغییر دهید.'
                                  : ' ظرفیت باقی‌مانده: ' +
                                    numberFormatter.format(
                                        memberQuota.remaining,
                                    ) +
                                    ' عضو.'}
                        </p>
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-[1fr_180px_auto] md:items-end"
                        >
                            <div className="md:col-span-3">
                                <InputError message={invitationErrors.plan} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="member-email">
                                    ایمیل دعوت‌شونده
                                </Label>
                                <Input
                                    id="member-email"
                                    type="email"
                                    value={form.data.email}
                                    aria-invalid={Boolean(
                                        invitationValidation.errors.email ||
                                        form.errors.email,
                                    )}
                                    aria-describedby={
                                        invitationValidation.errors.email
                                            ? 'member-email-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        invitationValidation.validateField(
                                            'email',
                                        )
                                    }
                                    onChange={(event) => {
                                        form.setData(
                                            'email',
                                            event.target.value,
                                        );
                                        form.clearErrors('email');
                                        invitationValidation.clearFieldError(
                                            'email',
                                        );
                                    }}
                                    required
                                />
                                <InputError
                                    id="member-email-error"
                                    message={
                                        invitationValidation.errors.email ??
                                        form.errors.email
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="member-role">نقش</Label>
                                <select
                                    id="member-role"
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.role}
                                    aria-invalid={Boolean(
                                        invitationValidation.errors.role ||
                                        form.errors.role,
                                    )}
                                    onBlur={() =>
                                        invitationValidation.validateField(
                                            'role',
                                        )
                                    }
                                    onChange={(event) => {
                                        form.setData(
                                            'role',
                                            event.target.value,
                                        );
                                        form.clearErrors('role');
                                        invitationValidation.clearFieldError(
                                            'role',
                                        );
                                    }}
                                >
                                    <option value="member">عضو</option>
                                    <option value="manager">مدیر</option>
                                    {canGrantAdmin && (
                                        <option value="admin">مدیر ارشد</option>
                                    )}
                                    {customRoles.map((role) => (
                                        <option key={role.key} value={role.key}>
                                            {role.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={
                                        invitationValidation.errors.role ??
                                        form.errors.role
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    memberQuota.remaining === 0
                                }
                            >
                                <UserPlus className="ml-2 size-4" />
                                {form.processing
                                    ? 'در حال ارسال...'
                                    : 'ارسال دعوت‌نامه'}
                            </Button>
                        </form>
                    </BusinessTaskSection>
                )}

                {canManageRoles && (
                    <section
                        data-lenya-tour-target="workspace-access-roles"
                        className="workspace-members-panel space-y-4 rounded-xl border p-5"
                    >
                        <div>
                            <h2 className="font-semibold">
                                {translate(locale, 'workspace.rbac.title')}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.rbac.description',
                                )}
                            </p>
                        </div>
                        {canManagePermissionDefinitions && (
                            <div className="space-y-3 rounded-lg border bg-muted/20 p-4">
                                <div>
                                    <h3 className="font-medium">
                                        {translate(
                                            locale,
                                            'workspace.rbac.permissionsTitle',
                                        )}
                                    </h3>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {translate(
                                            locale,
                                            'workspace.rbac.permissionsDescription',
                                        )}
                                    </p>
                                </div>
                                <form
                                    onSubmit={submitPermissionDefinition}
                                    className="grid gap-3 md:grid-cols-3"
                                >
                                    <div className="space-y-1">
                                        <Label htmlFor="custom-permission-code">
                                            {translate(
                                                locale,
                                                'workspace.rbac.definitionCodeLabel',
                                            )}
                                        </Label>
                                        <Input
                                            id="custom-permission-code"
                                            value={
                                                permissionDefinitionForm.data
                                                    .code
                                            }
                                            onChange={(event) => {
                                                permissionDefinitionForm.setData(
                                                    'code',
                                                    event.target.value
                                                        .toLowerCase()
                                                        .replace(
                                                            /[^a-z0-9_]/g,
                                                            '',
                                                        ),
                                                );
                                                permissionDefinitionForm.clearErrors(
                                                    'code',
                                                );
                                                permissionDefinitionValidation.clearFieldError(
                                                    'code',
                                                );
                                            }}
                                            maxLength={40}
                                            placeholder="inventory_reconcile"
                                            required
                                        />
                                        <InputError
                                            message={
                                                permissionDefinitionValidation
                                                    .errors.code ??
                                                permissionDefinitionForm.errors
                                                    .code
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="custom-permission-name">
                                            {translate(
                                                locale,
                                                'workspace.rbac.definitionNameLabel',
                                            )}
                                        </Label>
                                        <Input
                                            id="custom-permission-name"
                                            value={
                                                permissionDefinitionForm.data
                                                    .name
                                            }
                                            onChange={(event) => {
                                                permissionDefinitionForm.setData(
                                                    'name',
                                                    event.target.value,
                                                );
                                                permissionDefinitionForm.clearErrors(
                                                    'name',
                                                );
                                                permissionDefinitionValidation.clearFieldError(
                                                    'name',
                                                );
                                            }}
                                            maxLength={100}
                                            required
                                        />
                                        <InputError
                                            message={
                                                permissionDefinitionValidation
                                                    .errors.name ??
                                                permissionDefinitionForm.errors
                                                    .name
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="custom-permission-description">
                                            {translate(
                                                locale,
                                                'workspace.rbac.definitionDescriptionLabel',
                                            )}
                                        </Label>
                                        <Input
                                            id="custom-permission-description"
                                            value={
                                                permissionDefinitionForm.data
                                                    .description
                                            }
                                            onChange={(event) => {
                                                permissionDefinitionForm.setData(
                                                    'description',
                                                    event.target.value,
                                                );
                                                permissionDefinitionForm.clearErrors(
                                                    'description',
                                                );
                                                permissionDefinitionValidation.clearFieldError(
                                                    'description',
                                                );
                                            }}
                                            maxLength={500}
                                        />
                                        <InputError
                                            message={
                                                permissionDefinitionForm.errors
                                                    .description
                                            }
                                        />
                                    </div>
                                    <div className="md:col-span-3">
                                        <Button
                                            type="submit"
                                            disabled={
                                                permissionDefinitionForm.processing ||
                                                pendingMutation !== null ||
                                                !permissionDefinitionForm.data.code.trim() ||
                                                !permissionDefinitionForm.data.name.trim()
                                            }
                                        >
                                            {permissionDefinitionForm.processing
                                                ? translate(
                                                      locale,
                                                      'workspace.rbac.definitionCreating',
                                                  )
                                                : translate(
                                                      locale,
                                                      'workspace.rbac.definitionCreate',
                                                  )}
                                        </Button>
                                    </div>
                                </form>
                                {permissionDefinitions.length > 0 && (
                                    <div className="space-y-2 border-t pt-3">
                                        {permissionDefinitions.map(
                                            (definition) => (
                                                <div
                                                    key={definition.id}
                                                    className="flex flex-col gap-2 rounded-md border bg-background p-3 sm:flex-row sm:items-center sm:justify-between"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="font-medium">
                                                            {definition.name}
                                                        </p>
                                                        <code
                                                            className="text-xs text-muted-foreground"
                                                            dir="ltr"
                                                        >
                                                            {
                                                                definition.permissionKey
                                                            }
                                                        </code>
                                                        {definition.description && (
                                                            <p className="mt-1 text-sm text-muted-foreground">
                                                                {
                                                                    definition.description
                                                                }
                                                            </p>
                                                        )}
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="destructive"
                                                        disabled={
                                                            pendingMutation !==
                                                                null ||
                                                            permissionDefinitionForm.processing ||
                                                            roleForm.processing
                                                        }
                                                        onClick={() =>
                                                            deletePermissionDefinition(
                                                                definition,
                                                            )
                                                        }

                                                        className="min-h-11"
                                                    >
                                                        <Trash2 className="ml-1 size-4" />
                                                        {translate(
                                                            locale,
                                                            'workspace.rbac.definitionDelete',
                                                        )}
                                                    </Button>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                        {canCreateRoles && (
                            <form onSubmit={submitRole} className="space-y-4">
                                <div className="max-w-md space-y-2">
                                    <Label htmlFor="custom-role-name">
                                        {translate(
                                            locale,
                                            'workspace.rbac.roleNameLabel',
                                        )}
                                    </Label>
                                    <Input
                                        id="custom-role-name"
                                        value={roleForm.data.name}
                                        aria-invalid={Boolean(
                                            roleValidation.errors.name ||
                                            roleForm.errors.name,
                                        )}
                                        aria-describedby={
                                            roleValidation.errors.name
                                                ? 'custom-role-name-error'
                                                : undefined
                                        }
                                        onBlur={() =>
                                            roleValidation.validateField('name')
                                        }
                                        onChange={(event) => {
                                            roleForm.setData(
                                                'name',
                                                event.target.value,
                                            );
                                            roleForm.clearErrors('name');
                                            roleValidation.clearFieldError(
                                                'name',
                                            );
                                        }}
                                        maxLength={100}
                                        required
                                    />
                                    <InputError
                                        id="custom-role-name-error"
                                        message={
                                            roleValidation.errors.name ??
                                            roleForm.errors.name
                                        }
                                    />
                                </div>
                                <div className="grid gap-3 md:grid-cols-2">
                                    {Object.entries(permissionGroups).map(
                                        ([groupKey, group]) => (
                                            <fieldset
                                                key={groupKey}
                                                className="space-y-2 rounded-lg border p-3"
                                            >
                                                <legend className="px-1 text-sm font-medium">
                                                    {permissionGroupLabel(
                                                        groupKey,
                                                        group.label,
                                                    )}
                                                </legend>
                                                {Object.entries(
                                                    group.permissions,
                                                ).map(([permission, label]) => (
                                                    <label
                                                        key={permission}
                                                        className="flex items-center gap-2 text-sm"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            className="size-4 rounded border-input accent-primary"
                                                            checked={roleForm.data.permissions.includes(
                                                                permission,
                                                            )}
                                                            onChange={(event) =>
                                                                togglePermission(
                                                                    permission,
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                        />
                                                        {permissionDisplayLabel(
                                                            permission,
                                                            label,
                                                        )}
                                                    </label>
                                                ))}
                                            </fieldset>
                                        ),
                                    )}
                                </div>
                                <InputError
                                    message={
                                        roleValidation.errors.permissions ??
                                        roleForm.errors.permissions
                                    }
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        disabled={
                                            roleForm.processing ||
                                            roleForm.data.permissions.length ===
                                                0
                                        }
                                    >
                                        {roleForm.processing
                                            ? translate(
                                                  locale,
                                                  'workspace.rbac.roleCreating',
                                              )
                                            : editingRoleKey
                                              ? translate(
                                                    locale,
                                                    'workspace.rbac.roleUpdate',
                                                )
                                              : translate(
                                                    locale,
                                                    'workspace.rbac.roleCreate',
                                                )}
                                    </Button>
                                    {editingRoleKey && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={cancelRoleEdit}
                                            disabled={roleForm.processing}
                                        >
                                            {translate(
                                                locale,
                                                'workspace.rbac.roleCancel',
                                            )}
                                        </Button>
                                    )}
                                </div>
                            </form>
                        )}
                        {customRoles.length > 0 ? (
                            <div className="space-y-2 border-t pt-4">
                                {customRoles.map((role) => (
                                    <div
                                        key={role.key}
                                        className="flex flex-col gap-3 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {role.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {translate(
                                                    locale,
                                                    'workspace.rbac.rolePermissionsCount',
                                                    {
                                                        count: numberFormatter.format(
                                                            role.permissions
                                                                .length,
                                                        ),
                                                    },
                                                )}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {canCreateRoles && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            pendingMutation !==
                                                                null ||
                                                            roleForm.processing
                                                        }
                                                        onClick={() =>
                                                            editRole(role)
                                                        }

                                                        className="min-h-11"
                                                    >
                                                        <Pencil className="ml-1 size-4" />
                                                        {translate(
                                                            locale,
                                                            'workspace.rbac.roleEdit',
                                                        )}
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            pendingMutation !==
                                                                null ||
                                                            roleForm.processing
                                                        }
                                                        onClick={() =>
                                                            copyRole(role)
                                                        }

                                                        className="min-h-11"
                                                    >
                                                        <Copy className="ml-1 size-4" />
                                                        {translate(
                                                            locale,
                                                            'workspace.rbac.roleCopy',
                                                        )}
                                                    </Button>
                                                </>
                                            )}
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="destructive"
                                                disabled={
                                                    pendingMutation !== null ||
                                                    roleForm.processing ||
                                                    !canCreateRoles
                                                }
                                                onClick={() => deleteRole(role)}

                                                className="min-h-11"
                                            >
                                                <Trash2 className="ml-1 size-4" />
                                                {translate(
                                                    locale,
                                                    'workspace.rbac.roleDelete',
                                                )}
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="workspace-members-empty rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                {translate(locale, 'workspace.rbac.roleEmpty')}
                            </p>
                        )}
                    </section>
                )}

                <section
                    data-lenya-tour-target="workspace-invitations"
                    className="space-y-3"
                >
                    <h2 className="font-semibold">
                        دعوت‌های در انتظار ({invitations.length})
                    </h2>
                    {canInviteMembers && invitations.length > 0 ? (
                        <BulkActionToolbar
                            selectedCount={selectedInvitationCount}
                            totalCount={selectableInvitationIds.length}
                            allSelected={allInvitationsSelected}
                            onToggleAll={toggleAllInvitations}
                            onClear={clearSelectedInvitations}
                            limitReached={
                                invitationSelectionLimitReached &&
                                selectableInvitationIds.length >
                                    selectedInvitationCount
                            }
                            limitReachedLabel={translate(
                                locale,
                                'bulkAction.selection.limitReached',
                                {
                                    count: numberFormatter.format(
                                        invitationMaxSelection,
                                    ),
                                },
                            )}
                            selectionLabel={
                                numberFormatter.format(
                                    selectedInvitationCount,
                                ) + ' دعوت انتخاب شده'
                            }
                            totalLabel={
                                numberFormatter.format(
                                    selectableInvitationIds.length,
                                ) + ' دعوت قابل لغو · سقف ۵۰ مورد در هر عملیات'
                            }
                            clearLabel="پاک‌کردن انتخاب"
                        >
                            <Button
                                type="button"
                                size="sm"
                                variant="destructive"
                                disabled={
                                    selectedInvitationCount === 0 ||
                                    pendingMutation !== null
                                }
                                onClick={prepareBulkRevokeInvitations}

                                className="min-h-11"
                            >
                                <Trash2
                                    aria-hidden="true"
                                    className="ml-1 size-4"
                                />
                                لغو دعوت‌های انتخاب‌شده
                            </Button>
                        </BulkActionToolbar>
                    ) : null}

                    {invitationBulkResult ? (
                        <div
                            role={
                                invitationBulkResult.failed > 0
                                    ? 'alert'
                                    : 'status'
                            }
                            className="workspace-members-bulk-result rounded-xl border p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-semibold">
                                    نتیجه لغو گروهی دعوت‌ها
                                </p>
                                <span className="text-xs text-muted-foreground">
                                    {numberFormatter.format(
                                        invitationBulkResult.requested,
                                    )}{' '}
                                    مورد بررسی شد
                                </span>
                            </div>
                            <div className="mt-2 flex flex-wrap gap-3 text-sm">
                                <span>
                                    لغوشده:{' '}
                                    {numberFormatter.format(
                                        invitationBulkResult.revoked,
                                    )}
                                </span>
                                <span>
                                    ناموفق:{' '}
                                    {numberFormatter.format(
                                        invitationBulkResult.failed,
                                    )}
                                </span>
                            </div>
                            <ul className="mt-3 grid gap-2 text-sm">
                                {invitationBulkResult.items.map((item) => (
                                    <li
                                        key={item.invitationId}
                                        className="flex flex-wrap justify-between gap-2 border-t border-border/70 pt-2"
                                    >
                                        <span
                                            dir="ltr"
                                            className="text-left font-medium"
                                        >
                                            {item.email}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {item.message}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null}

                    {invitations.length === 0 && (
                        <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                            دعوت‌نامه فعالی وجود ندارد.
                        </p>
                    )}
                    {invitations.map((invitation) => (
                        <div
                            key={invitation.id}
                            className="workspace-members-row flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="flex min-w-0 items-start gap-3">
                                <Checkbox
                                    checked={selectedInvitationIds.includes(
                                        invitation.id,
                                    )}
                                    disabled={
                                        !canInviteMembers ||
                                        (invitationSelectionLimitReached &&
                                            !selectedInvitationIds.includes(
                                                invitation.id,
                                            )) ||
                                        pendingMutation !== null
                                    }
                                    onCheckedChange={(checked) =>
                                        toggleInvitationSelection(
                                            invitation.id,
                                            checked === true,
                                        )
                                    }
                                    aria-label={
                                        'انتخاب دعوت ' + invitation.email
                                    }
                                    className="mt-1"
                                />
                                <div className="min-w-0">
                                    <p
                                        dir="ltr"
                                        className="text-left font-medium"
                                    >
                                        {invitation.email}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {roleLabel(invitation.role)} · انقضا:{' '}
                                        {formatLocaleDateTime(
                                            invitation.expiresAt,
                                            locale,
                                        )}
                                    </p>
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {canManageMembers && (
                                    <>
                                        {canInviteMembers && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    pendingMutation !== null
                                                }
                                                onClick={() =>
                                                    resendInvitation(invitation)
                                                }

                                                className="min-h-11"
                                            >
                                                {pendingMutation ===
                                                'resend:' + invitation.id
                                                    ? 'در حال ارسال...'
                                                    : 'ارسال مجدد'}
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={pendingMutation !== null}
                                            onClick={() => revoke(invitation)}

                                            className="min-h-11"
                                        >
                                            {pendingMutation ===
                                            'invitation:' + invitation.id
                                                ? 'در حال لغو...'
                                                : 'لغو دعوت'}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </div>
                    ))}
                </section>

                {canCancelOwnershipTransfers &&
                    ownershipTransfers.length > 0 && (
                        <section className="workspace-members-panel space-y-3 rounded-xl border p-5">
                            <h2 className="font-semibold">
                                درخواست‌های انتقال مالکیت در انتظار پاسخ
                            </h2>
                            {ownershipTransfers.map((transfer) => (
                                <div
                                    key={transfer.id}
                                    className="workspace-members-row flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {transfer.recipientName ??
                                                'عضو فضای کاری'}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {transfer.recipientEmail ?? ''}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            مهلت پذیرش:{' '}
                                            {formatLocaleDateTime(
                                                transfer.expiresAt,
                                                locale,
                                            )}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={pendingMutation !== null}
                                        onClick={() =>
                                            cancelOwnershipTransfer(transfer)
                                        }

                                        className="min-h-11"
                                    >
                                        {pendingMutation ===
                                        'ownership-cancel:' + transfer.id
                                            ? 'در حال لغو...'
                                            : 'لغو درخواست'}
                                    </Button>
                                </div>
                            ))}
                        </section>
                    )}

                <section
                    data-lenya-tour-target="workspace-members"
                    className="space-y-3"
                >
                    <h2 className="font-semibold">
                        اعضای فضای کاری ({members.length})
                    </h2>

                    {canManageMembers ? (
                        <BulkActionToolbar
                            selectedCount={selectedCount}
                            totalCount={selectableMemberIds.length}
                            allSelected={allSelectableSelected}
                            onToggleAll={toggleAllSelectableMembers}
                            onClear={clearSelectedMembers}
                            limitReached={
                                memberSelectionLimitReached &&
                                selectableMemberIds.length > selectedCount
                            }
                            limitReachedLabel={translate(
                                locale,
                                'bulkAction.selection.limitReached',
                                {
                                    count: numberFormatter.format(
                                        memberMaxSelection,
                                    ),
                                },
                            )}
                            selectionLabel={
                                numberFormatter.format(selectedCount) +
                                ' عضو انتخاب شده'
                            }
                            totalLabel={
                                numberFormatter.format(
                                    selectableMemberIds.length,
                                ) +
                                ' عضو قابل مدیریت · سقف ۵۰ مورد در هر عملیات'
                            }
                            clearLabel="پاک‌کردن انتخاب"
                        >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={
                                    selectedMemberIds.length === 0 ||
                                    pendingMutation !== null ||
                                    isReadOnly
                                }
                                onClick={() => bulkUpdateStatus('active')}

                                className="min-h-11"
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
                                    pendingMutation !== null
                                }
                                onClick={() => bulkUpdateStatus('inactive')}

                                className="min-h-11"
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
                                    {numberFormatter.format(
                                        bulkResult.requested,
                                    )}{' '}
                                    مورد بررسی شد
                                </span>
                            </div>
                            <div className="mt-2 flex flex-wrap gap-3 text-sm">
                                <span>
                                    موفق:{' '}
                                    {numberFormatter.format(bulkResult.updated)}
                                </span>
                                <span>
                                    بدون تغییر:{' '}
                                    {numberFormatter.format(
                                        bulkResult.unchanged,
                                    )}
                                </span>
                                <span>
                                    ناموفق:{' '}
                                    {numberFormatter.format(bulkResult.failed)}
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

                    {members.length === 0 && (
                        <p className="workspace-members-empty rounded-xl border p-6 text-center text-sm text-muted-foreground">
                            هنوز عضوی ثبت نشده است.
                        </p>
                    )}
                    {members.map((member) => (
                        <div
                            key={member.id}
                            className="workspace-members-row flex flex-col gap-4 rounded-xl border p-4 md:flex-row md:items-center md:justify-between"
                        >
                            <div className="flex min-w-0 items-start gap-3">
                                <Checkbox
                                    checked={selectedMemberIds.includes(
                                        member.id,
                                    )}
                                    disabled={
                                        !member.canBulkManage ||
                                        member.role === 'owner' ||
                                        member.isCurrentUser ||
                                        (memberSelectionLimitReached &&
                                            !selectedMemberIds.includes(
                                                member.id,
                                            )) ||
                                        pendingMutation !== null
                                    }
                                    onCheckedChange={(checked) =>
                                        toggleMemberSelection(
                                            member.id,
                                            checked === true,
                                        )
                                    }
                                    aria-label={'انتخاب ' + member.name}
                                    className="mt-1"
                                />
                                <div className="min-w-0">
                                    <p className="font-medium">{member.name}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {member.email}
                                    </p>
                                    {member.role === 'owner' && (
                                        <>
                                            <span className="mt-1 inline-block text-xs text-primary">
                                                مالک فضای کاری
                                            </span>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                نقش مالک اصلی قابل تغییر یا حذف
                                                نیست؛ برای خروج ابتدا مالکیت را
                                                منتقل کنید.
                                            </p>
                                        </>
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    aria-label={'نقش ' + member.name}
                                    className="h-11 rounded-md border bg-background px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    value={member.role}
                                    disabled={
                                        (isReadOnly &&
                                            member.manageableRoles.length <=
                                                1) ||
                                        member.role === 'owner' ||
                                        !member.canManage ||
                                        pendingMutation !== null
                                    }
                                    onChange={(event) =>
                                        update(
                                            member,
                                            'role',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {isReadOnly ? (
                                        member.manageableRoles.map((role) => (
                                            <option key={role} value={role}>
                                                {roleLabel(role)}
                                            </option>
                                        ))
                                    ) : (
                                        <>
                                            <option value="member">عضو</option>
                                            <option value="manager">
                                                مدیر
                                            </option>
                                            {(canGrantAdmin ||
                                                member.role === 'admin') && (
                                                <option value="admin">
                                                    مدیر ارشد
                                                </option>
                                            )}
                                            {customRoles.map((role) => (
                                                <option
                                                    key={role.key}
                                                    value={role.key}
                                                >
                                                    {role.name}
                                                </option>
                                            ))}
                                            {member.role === 'owner' && (
                                                <option value="owner">
                                                    مالک
                                                </option>
                                            )}
                                        </>
                                    )}
                                </select>
                                <select
                                    aria-label={'وضعیت ' + member.name}
                                    className="h-11 rounded-md border bg-background px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    value={member.status}
                                    disabled={
                                        (isReadOnly &&
                                            member.status === 'inactive') ||
                                        member.role === 'owner' ||
                                        !member.canManage ||
                                        pendingMutation !== null
                                    }
                                    onChange={(event) =>
                                        update(
                                            member,
                                            'status',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option
                                        value="active"
                                        disabled={isReadOnly}
                                    >
                                        فعال
                                    </option>
                                    <option value="inactive">غیرفعال</option>
                                </select>
                                {canTransferOwnership &&
                                    member.canReceiveOwnership && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={pendingMutation !== null}
                                            onClick={() =>
                                                transferOwnership(member)
                                            }

                                            className="min-h-11"
                                        >
                                            <Crown
                                                aria-hidden="true"
                                                className="ml-1 size-4"
                                            />
                                            {pendingMutation ===
                                            'ownership:' + member.id
                                                ? 'در حال انتقال...'
                                                : 'انتقال مالکیت'}
                                        </Button>
                                    )}
                                {member.isCurrentUser &&
                                    member.role !== 'owner' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={pendingMutation !== null}
                                            onClick={() =>
                                                leaveWorkspace(member)
                                            }

                                            className="min-h-11"
                                        >
                                            {pendingMutation ===
                                            'leave:' + member.id
                                                ? 'در حال خروج...'
                                                : 'خروج از فضا'}
                                        </Button>
                                    )}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    disabled={
                                        member.role === 'owner' ||
                                        !member.canManage ||
                                        pendingMutation !== null
                                    }
                                    onClick={() => remove(member)}

                                    className="min-h-11"
                                >
                                    <Trash2 className="ml-1 size-4" />
                                    حذف
                                </Button>
                            </div>
                        </div>
                    ))}
                </section>

                <section className="workspace-members-panel space-y-3 rounded-xl border p-5">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="font-semibold">تاریخچه فعالیت‌ها</h2>
                            <p className="text-sm text-muted-foreground">
                                آخرین تغییرات دسترسی اعضا و دعوت‌نامه‌ها؛ فقط برای
                                مالک فضای کاری
                            </p>
                        </div>
                        <span className="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground">
                            {auditEvents.length} رویداد
                        </span>
                    </div>

                    {auditEvents.length === 0 ? (
                        <p className="workspace-members-empty rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                            هنوز فعالیتی برای نمایش ثبت نشده است.
                        </p>
                    ) : (
                        <ol className="space-y-4">
                            {auditEvents.map((event) => (
                                <li
                                    key={event.id}
                                    className="border-r-2 border-muted pr-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="font-medium">
                                            {event.title}
                                        </p>
                                        <time
                                            className="text-xs text-muted-foreground"
                                            dateTime={event.occurredAt}
                                        >
                                            {formatLocaleDateTime(
                                                event.occurredAt,
                                                locale,
                                            )}
                                        </time>
                                    </div>
                                    {event.details && (
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {event.details}
                                        </p>
                                    )}
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        ثبت‌کننده:{' '}
                                        {event.actorName ?? 'کاربر حذف‌شده'}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </div>

            <BulkActionConfirmDialog
                open={invitationBulkPreview !== null}
                onOpenChange={(open) => {
                    if (!open) setInvitationBulkPreview(null);
                }}
                title="تأیید لغو گروهی دعوت‌نامه‌ها"
                description="پیوند دعوت هر مورد انتخاب‌شده باطل می‌شود. دعوت‌های پذیرفته‌شده، منقضی یا تغییرکرده ممکن است هنگام پردازش رد شوند."
                confirmLabel="لغو دعوت‌نامه‌ها"
                cancelLabel="بازگشت"
                items={
                    invitationBulkPreview
                        ? invitations
                              .filter((invitation) =>
                                  invitationBulkPreview.invitationIds.includes(
                                      invitation.id,
                                  ),
                              )
                              .map((invitation) => ({
                                  id: invitation.id,
                                  label: invitation.email,
                                  description: roleLabel(invitation.role),
                              }))
                        : []
                }
                warning="لغو دعوت قابل بازگردانی نیست؛ برای دعوت دوباره باید پیوند تازه‌ای ارسال شود. هر مورد جداگانه بررسی خواهد شد."
                pending={pendingMutation === 'bulk-invitations-revoke'}
                onConfirm={confirmBulkRevokeInvitations}
            />
            <BulkActionConfirmDialog
                open={bulkActionPreview !== null}
                onOpenChange={(open) => {
                    if (!open) setBulkActionPreview(null);
                }}
                title={
                    bulkActionPreview?.status === 'active'
                        ? 'تأیید فعال‌سازی گروهی اعضا'
                        : 'تأیید غیرفعال‌سازی گروهی اعضا'
                }
                description="فقط اعضای انتخاب‌شده در این فضای کاری بررسی می‌شوند. هر تغییر جداگانه از مجوز مدیریت، نقش، وضعیت اشتراک و محدودیت ظرفیت عبور می‌کند."
                confirmLabel={
                    bulkActionPreview?.status === 'active'
                        ? 'فعال‌سازی اعضا'
                        : 'غیرفعال‌سازی اعضا'
                }
                cancelLabel="بازگشت"
                items={
                    bulkActionPreview
                        ? members
                              .filter((member) =>
                                  bulkActionPreview.userIds.includes(member.id),
                              )
                              .map((member) => ({
                                  id: member.id,
                                  label: member.name,
                                  description: roleLabel(member.role),
                              }))
                        : []
                }
                warning="مالک فضای کاری و حساب کاربری خودتان قابل تغییر از طریق این عملیات نیستند. نتیجه هر عضو به‌صورت مستقل گزارش می‌شود."
                pending={
                    pendingMutation === 'bulk-member-status:active' ||
                    pendingMutation === 'bulk-member-status:inactive'
                }
                onConfirm={confirmBulkUpdateStatus}
            />
            <Dialog
                open={copyingRole !== null}
                onOpenChange={closeRoleCopyDialog}
            >
                <DialogContent dir={localeDirection(locale)}>
                    <form onSubmit={submitRoleCopy} className="space-y-5">
                        <DialogHeader>
                            <DialogTitle>
                                {translate(
                                    locale,
                                    'workspace.rbac.roleCopyTitle',
                                )}
                            </DialogTitle>
                            <DialogDescription>
                                {translate(
                                    locale,
                                    'workspace.rbac.roleCopyDescription',
                                    {
                                        name: copyingRole?.name ?? '',
                                    },
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="copy-custom-role-name">
                                {translate(
                                    locale,
                                    'workspace.rbac.roleCopyName',
                                )}
                            </Label>
                            <Input
                                id="copy-custom-role-name"
                                value={copyRoleName}
                                onChange={(event) => {
                                    setCopyRoleName(event.target.value);
                                    setCopyRoleError(null);
                                }}
                                maxLength={100}
                                required
                                autoFocus
                                aria-invalid={Boolean(copyRoleError)}
                            />
                            <InputError message={copyRoleError ?? undefined} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={pendingMutation !== null}
                                onClick={() => closeRoleCopyDialog(false)}
                            >
                                {translate(
                                    locale,
                                    'workspace.rbac.confirmCancel',
                                )}
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    pendingMutation !== null ||
                                    !copyRoleName.trim()
                                }
                            >
                                {translate(
                                    locale,
                                    'workspace.rbac.roleCopySubmit',
                                )}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog
                open={pendingRoleConfirmation !== null}
                onOpenChange={(open) => {
                    if (!open && pendingMutation === null) {
                        setPendingRoleConfirmation(null);
                    }
                }}
            >
                <DialogContent dir={localeDirection(locale)}>
                    <DialogHeader>
                        <DialogTitle>
                            {pendingRoleConfirmation?.kind === 'delete-role'
                                ? translate(
                                      locale,
                                      'workspace.rbac.roleDeleteTitle',
                                  )
                                : translate(
                                      locale,
                                      'workspace.rbac.definitionDeleteTitle',
                                  )}
                        </DialogTitle>
                        <DialogDescription>
                            {pendingRoleConfirmation?.kind === 'delete-role'
                                ? translate(
                                      locale,
                                      'workspace.rbac.roleDeleteDescription',
                                      {
                                          name: pendingRoleConfirmation.role
                                              .name,
                                      },
                                  )
                                : pendingRoleConfirmation?.kind ===
                                    'delete-permission'
                                  ? translate(
                                        locale,
                                        'workspace.rbac.definitionDeleteDescription',
                                        {
                                            name: pendingRoleConfirmation
                                                .definition.name,
                                        },
                                    )
                                  : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={pendingMutation !== null}
                            onClick={() => setPendingRoleConfirmation(null)}
                        >
                            {translate(locale, 'workspace.rbac.confirmCancel')}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={pendingMutation !== null}
                            onClick={confirmPendingRoleAction}
                        >
                            {pendingRoleConfirmation?.kind === 'delete-role'
                                ? translate(locale, 'workspace.rbac.roleDelete')
                                : translate(
                                      locale,
                                      'workspace.rbac.definitionDelete',
                                  )}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog
                open={ownershipTarget !== null}
                onOpenChange={closeOwnershipDialog}
            >
                <DialogContent>
                    <form
                        onSubmit={submitOwnershipTransfer}
                        className="space-y-5"
                    >
                        <DialogHeader>
                            <DialogTitle>
                                تأیید هویت برای درخواست انتقال مالکیت
                            </DialogTitle>
                            <DialogDescription>
                                درخواست انتقال مالکیت «{workspace.name}» به «
                                {ownershipTarget?.name ?? ''}» ثبت می‌شود. مالکیت
                                فقط پس از پذیرش مستقل عضو مقصد تغییر می‌کند و نقش
                                شما به مدیر تبدیل خواهد شد.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="ownership-current-password">
                                رمز عبور فعلی شما
                            </Label>
                            <PasswordInput
                                id="ownership-current-password"
                                name="current_password"
                                value={ownershipPassword}
                                onChange={(event) => {
                                    setOwnershipPassword(event.target.value);
                                    setOwnershipPasswordError(null);
                                }}
                                autoComplete="current-password"
                                autoFocus
                                aria-invalid={Boolean(ownershipPasswordError)}
                                disabled={pendingMutation !== null}
                            />
                            <InputError
                                message={ownershipPasswordError ?? undefined}
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={pendingMutation !== null}
                                onClick={() => closeOwnershipDialog(false)}
                            >
                                انصراف
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    pendingMutation !== null ||
                                    ownershipPassword.length === 0
                                }
                            >
                                {pendingMutation ===
                                'ownership:' + ownershipTarget?.id
                                    ? 'در حال ثبت...'
                                    : 'تأیید و ارسال درخواست'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
