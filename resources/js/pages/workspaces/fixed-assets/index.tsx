import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    ClipboardList,
    Plus,
    ScanLine,
    Search,
    ShieldCheck,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MoneyInput } from '@/components/ui/money-input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import UniversalScannerDialog, {
    type ScanQueueItem,
} from '@/components/workspaces/operations/universal-scanner-dialog';
import { formatCurrencyAmount } from '@/lib/finance';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';

type Option = { id: number; name: string };
type Status = 'active' | 'idle' | 'maintenance' | 'disposed';

type FixedAsset = {
    id: number;
    assetCode: string;
    name: string;
    category: string;
    manufacturer: string | null;
    model: string | null;
    serialNumber: string | null;
    acquiredOn: string;
    acquisitionCost: string;
    currency: string;
    sourceReference: string | null;
    canManage: boolean;
    branchId: number | null;
    branchName: string | null;
    location: string | null;
    notes: string | null;
    custodianUserId: number | null;
    custodianName: string | null;
    status: Status;
    disposedAt: string | null;
    disposedReason: string | null;
    lastVerifiedAt: string | null;
    lastVerificationStatus: 'found' | 'missing' | null;
    lastVerificationCondition: string | null;
    lastVerificationLocation: string | null;
    lastVerificationCustodianName: string | null;
    lastVerifiedBy: string | null;
    lastVerificationNote: string | null;
    revision: number;
};

type AssetEvent = {
    id: number;
    assetCode: string | null;
    assetName: string | null;
    type: string;
    fromStatus: Status | null;
    toStatus: Status | null;
    reason: string | null;
    actor: string | null;
    createdAt: string | null;
};

type Props = {
    workspace: { id: number; name: string; defaultCurrency: string };
    assets: FixedAsset[];
    statusCounts: Record<Status, number>;
    branches: Option[];
    manageableBranches: Option[];
    categories: string[];
    filters: { category: string; branchId: string; status: Status | '' };
    custodians: Option[];
    recentEvents: AssetEvent[];
    search: string;
    canManage: boolean;
    canManageWorkspaceWide: boolean;
};

const statusLabels: Record<Status, string> = {
    active: 'فعال',
    idle: 'راکد',
    maintenance: 'در تعمیر',
    disposed: 'اسقاط‌شده',
};

const allowedTransitions: Record<Status, Status[]> = {
    active: ['idle', 'maintenance', 'disposed'],
    idle: ['active', 'maintenance', 'disposed'],
    maintenance: ['active', 'idle', 'disposed'],
    disposed: [],
};

function StatusBadge({ status }: { status: Status }) {
    const variant =
        status === 'active'
            ? 'default'
            : status === 'disposed'
              ? 'destructive'
              : 'secondary';

    return <Badge variant={variant}>{statusLabels[status]}</Badge>;
}

function FieldError({ message, id }: { message?: string; id?: string }) {
    return <InputError id={id} role="alert" message={message} />;
}

function AssetManagement({
    asset,
    workspaceId,
    branches,
    custodians,
    canManageWorkspaceWide,
    locale,
}: {
    asset: FixedAsset;
    workspaceId: number;
    branches: Option[];
    custodians: Option[];
    canManageWorkspaceWide: boolean;
    locale: string;
}) {
    const update = useForm({
        name: asset.name,
        category: asset.category,
        manufacturer: asset.manufacturer ?? '',
        model: asset.model ?? '',
        serial_number: asset.serialNumber ?? '',
        source_reference: asset.sourceReference ?? '',
        location: asset.location ?? '',
        notes: asset.notes ?? '',
    });
    const transfer = useForm({
        branch_id: asset.branchId ? String(asset.branchId) : '',
        location: asset.location ?? '',
        custodian_user_id: asset.custodianUserId
            ? String(asset.custodianUserId)
            : '',
        reason: '',
    });
    const transition = useForm({
        to_status: allowedTransitions[asset.status][0] ?? 'active',
        reason: '',
        disposed_at: '',
    });
    const verification = useForm({
        revision: asset.revision,
        verification_status: 'found' as 'found' | 'missing',
        observed_condition: (asset.status === 'maintenance'
            ? 'maintenance'
            : 'good') as 'good' | 'fair' | 'damaged' | 'maintenance',
        observed_location: asset.location ?? '',
        observed_custodian_user_id: asset.custodianUserId
            ? String(asset.custodianUserId)
            : '',
        note: '',
    });
    const updateValidation = useSmartFormValidation(
        update.data,
        {
            name: { label: 'نام دارایی', required: true, maxLength: 160 },
            category: { label: 'دسته‌بندی', required: true, maxLength: 100 },
            manufacturer: { label: 'سازنده', maxLength: 120 },
            model: { label: 'مدل', maxLength: 120 },
            serial_number: { label: 'شماره سریال', maxLength: 120 },
            source_reference: { label: 'مرجع منبع', maxLength: 150 },
            location: { label: 'محل استقرار', maxLength: 160 },
            notes: { label: 'یادداشت', maxLength: 2000 },
        },
        locale,
    );
    const transferValidation = useSmartFormValidation(
        transfer.data,
        {
            branch_id: {
                label: 'شعبه مقصد',
                type: 'number',
                integer: true,
                min: 1,
            },
            location: { label: 'محل مقصد', maxLength: 160 },
            custodian_user_id: {
                label: 'مسئول تحویل‌گیرنده',
                type: 'number',
                integer: true,
                min: 1,
            },
            reason: { label: 'علت انتقال', required: true, maxLength: 500 },
        },
        locale,
    );
    const transitionValues = {
        ...transition.data,
        acquired_on: asset.acquiredOn,
    };
    const transitionValidation = useSmartFormValidation(
        transitionValues,
        {
            to_status: { label: 'وضعیت بعدی', required: true, maxLength: 16 },
            reason: {
                label: 'علت تغییر وضعیت',
                required: true,
                maxLength: 500,
            },
            disposed_at: {
                label: 'تاریخ اسقاط',
                type: 'date',
                required: transition.data.to_status === 'disposed',
                afterOrEqual: 'acquired_on',
            },
        },
        locale,
    );
    const [feedback, setFeedback] = useState('');

    function setUpdateField(field: keyof typeof update.data, value: string) {
        update.setData(field, value);
        update.clearErrors(field);
        updateValidation.clearFieldError(field);
    }

    function setTransferField(
        field: keyof typeof transfer.data,
        value: string,
    ) {
        transfer.setData(field, value);
        transfer.clearErrors(field);
        transferValidation.clearFieldError(field);
    }

    function setTransitionField(
        field: keyof typeof transition.data,
        value: string,
    ) {
        transition.setData(field, value);
        transition.clearErrors(field);
        transitionValidation.clearFieldError(field);
    }

    function focusAssetForm(formId: string): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(`#${formId} [aria-invalid="true"]`)
                ?.focus();
        });
    }

    function submitUpdate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (update.processing) return;
        if (!updateValidation.validate()) {
            focusAssetForm(`asset-update-form-${asset.id}`);
            return;
        }
        update.patch(
            '/workspaces/' + workspaceId + '/fixed-assets/' + asset.id,
            {
                preserveScroll: true,
                onSuccess: () => {
                    updateValidation.clearErrors();
                    setFeedback('اطلاعات دارایی به‌روز شد.');
                },
                onError: () => focusAssetForm(`asset-update-form-${asset.id}`),
            },
        );
    }

    function submitTransfer(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (transfer.processing || asset.status === 'disposed') return;
        if (!transferValidation.validate()) {
            focusAssetForm(`asset-transfer-form-${asset.id}`);
            return;
        }
        transfer.transform((data) => ({
            ...data,
            branch_id: data.branch_id || null,
            custodian_user_id: data.custodian_user_id || null,
        }));
        transfer.post(
            '/workspaces/' +
                workspaceId +
                '/fixed-assets/' +
                asset.id +
                '/transfer',
            {
                preserveScroll: true,
                onSuccess: () => {
                    transfer.setData('reason', '');
                    transferValidation.clearErrors();
                    setFeedback('انتقال دارایی ثبت شد.');
                },
                onError: () =>
                    focusAssetForm(`asset-transfer-form-${asset.id}`),
            },
        );
    }

    function submitTransition(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (transition.processing) return;
        if (!transitionValidation.validate()) {
            focusAssetForm(`asset-transition-form-${asset.id}`);
            return;
        }
        if (
            transition.data.to_status === 'disposed' &&
            transition.data.disposed_at < asset.acquiredOn
        ) {
            transition.setError(
                'disposed_at',
                'تاریخ اسقاط نمی‌تواند پیش از تاریخ تحصیل دارایی باشد.',
            );
            focusAssetForm(`asset-transition-form-${asset.id}`);
            return;
        }
        transition.post(
            '/workspaces/' +
                workspaceId +
                '/fixed-assets/' +
                asset.id +
                '/transition',
            {
                preserveScroll: true,
                onSuccess: () => {
                    transition.setData('reason', '');
                    transition.setData('disposed_at', '');
                    transitionValidation.clearErrors();
                    setFeedback('وضعیت دارایی تغییر کرد.');
                },
                onError: () =>
                    focusAssetForm(`asset-transition-form-${asset.id}`),
            },
        );
    }

    function submitVerification(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (verification.processing || asset.status === 'disposed') return;
        verification.transform((data) => ({
            ...data,
            observed_custodian_user_id:
                data.verification_status === 'found'
                    ? data.observed_custodian_user_id || null
                    : null,
            observed_location:
                data.verification_status === 'found'
                    ? data.observed_location
                    : '',
        }));
        verification.post(
            '/workspaces/' +
                workspaceId +
                '/fixed-assets/' +
                asset.id +
                '/verify',
            {
                preserveScroll: true,
                onSuccess: () => {
                    verification.setData(
                        'revision',
                        verification.data.revision + 1,
                    );
                    verification.setData('note', '');
                    setFeedback(
                        'نتیجه شمارش ثبت شد؛ وضعیت ثبتی و دفترکل تغییر نکرد.',
                    );
                },
            },
        );
    }

    return (
        <details className="mt-4 rounded-xl border bg-muted/20">
            <summary className="cursor-pointer list-none px-4 py-3 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                مدیریت، انتقال و سوابق تغییر
            </summary>
            <div className="grid gap-5 border-t p-4 xl:grid-cols-3">
                <form
                    id={`asset-update-form-${asset.id}`}
                    noValidate
                    onSubmit={submitUpdate}
                    className="space-y-3"
                >
                    <h3 className="font-semibold">ویرایش مشخصات</h3>
                    <div className="space-y-1.5">
                        <Label htmlFor={'asset-name-' + asset.id}>
                            نام دارایی
                        </Label>
                        <Input
                            id={'asset-name-' + asset.id}
                            value={update.data.name}
                            onChange={(event) =>
                                setUpdateField('name', event.target.value)
                            }
                            onBlur={() =>
                                updateValidation.validateField('name')
                            }
                            aria-invalid={Boolean(
                                update.errors.name ??
                                updateValidation.errors.name,
                            )}
                            aria-describedby={
                                update.errors.name ||
                                updateValidation.errors.name
                                    ? `asset-update-name-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={160}
                            required
                        />
                        <FieldError
                            id={`asset-update-name-error-${asset.id}`}
                            message={
                                update.errors.name ??
                                updateValidation.errors.name
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'asset-category-' + asset.id}>
                            دسته‌بندی
                        </Label>
                        <Input
                            id={'asset-category-' + asset.id}
                            value={update.data.category}
                            onChange={(event) =>
                                setUpdateField('category', event.target.value)
                            }
                            onBlur={() =>
                                updateValidation.validateField('category')
                            }
                            aria-invalid={Boolean(
                                update.errors.category ??
                                updateValidation.errors.category,
                            )}
                            aria-describedby={
                                update.errors.category ||
                                updateValidation.errors.category
                                    ? `asset-update-category-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={100}
                            required
                        />
                        <FieldError
                            id={`asset-update-category-error-${asset.id}`}
                            message={
                                update.errors.category ??
                                updateValidation.errors.category
                            }
                        />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="space-y-1.5">
                            <Label htmlFor={'asset-maker-' + asset.id}>
                                سازنده
                            </Label>
                            <Input
                                id={'asset-maker-' + asset.id}
                                value={update.data.manufacturer}
                                onChange={(event) =>
                                    setUpdateField(
                                        'manufacturer',
                                        event.target.value,
                                    )
                                }
                                onBlur={() =>
                                    updateValidation.validateField(
                                        'manufacturer',
                                    )
                                }
                                aria-invalid={Boolean(
                                    update.errors.manufacturer ??
                                    updateValidation.errors.manufacturer,
                                )}
                                aria-describedby={
                                    update.errors.manufacturer ||
                                    updateValidation.errors.manufacturer
                                        ? `asset-update-manufacturer-error-${asset.id}`
                                        : undefined
                                }
                                maxLength={120}
                            />
                            <FieldError
                                id={`asset-update-manufacturer-error-${asset.id}`}
                                message={
                                    update.errors.manufacturer ??
                                    updateValidation.errors.manufacturer
                                }
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor={'asset-model-' + asset.id}>
                                مدل
                            </Label>
                            <Input
                                id={'asset-model-' + asset.id}
                                value={update.data.model}
                                onChange={(event) =>
                                    setUpdateField('model', event.target.value)
                                }
                                onBlur={() =>
                                    updateValidation.validateField('model')
                                }
                                aria-invalid={Boolean(
                                    update.errors.model ??
                                    updateValidation.errors.model,
                                )}
                                aria-describedby={
                                    update.errors.model ||
                                    updateValidation.errors.model
                                        ? `asset-update-model-error-${asset.id}`
                                        : undefined
                                }
                                maxLength={120}
                            />
                            <FieldError
                                id={`asset-update-model-error-${asset.id}`}
                                message={
                                    update.errors.model ??
                                    updateValidation.errors.model
                                }
                            />
                        </div>
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'asset-serial-' + asset.id}>
                            شماره سریال
                        </Label>
                        <Input
                            id={'asset-serial-' + asset.id}
                            value={update.data.serial_number}
                            onChange={(event) =>
                                setUpdateField(
                                    'serial_number',
                                    event.target.value,
                                )
                            }
                            onBlur={() =>
                                updateValidation.validateField('serial_number')
                            }
                            aria-invalid={Boolean(
                                update.errors.serial_number ??
                                updateValidation.errors.serial_number,
                            )}
                            aria-describedby={
                                update.errors.serial_number ||
                                updateValidation.errors.serial_number
                                    ? `asset-update-serial-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={120}
                        />
                        <FieldError
                            id={`asset-update-serial-error-${asset.id}`}
                            message={
                                update.errors.serial_number ??
                                updateValidation.errors.serial_number
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'asset-source-' + asset.id}>
                            مرجع خرید / سند منبع
                        </Label>
                        <Input
                            id={'asset-source-' + asset.id}
                            value={update.data.source_reference}
                            onChange={(event) =>
                                setUpdateField(
                                    'source_reference',
                                    event.target.value,
                                )
                            }
                            onBlur={() =>
                                updateValidation.validateField(
                                    'source_reference',
                                )
                            }
                            aria-invalid={Boolean(
                                update.errors.source_reference ??
                                updateValidation.errors.source_reference,
                            )}
                            aria-describedby={
                                update.errors.source_reference ||
                                updateValidation.errors.source_reference
                                    ? `asset-update-source-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={150}
                        />
                        <FieldError
                            id={`asset-update-source-error-${asset.id}`}
                            message={
                                update.errors.source_reference ??
                                updateValidation.errors.source_reference
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'asset-location-' + asset.id}>
                            محل استقرار
                        </Label>
                        <Input
                            id={'asset-location-' + asset.id}
                            value={update.data.location}
                            onChange={(event) =>
                                setUpdateField('location', event.target.value)
                            }
                            onBlur={() =>
                                updateValidation.validateField('location')
                            }
                            aria-invalid={Boolean(
                                update.errors.location ??
                                updateValidation.errors.location,
                            )}
                            aria-describedby={
                                update.errors.location ||
                                updateValidation.errors.location
                                    ? `asset-update-location-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={160}
                        />
                        <FieldError
                            id={`asset-update-location-error-${asset.id}`}
                            message={
                                update.errors.location ??
                                updateValidation.errors.location
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'asset-notes-' + asset.id}>
                            یادداشت
                        </Label>
                        <Input
                            id={'asset-notes-' + asset.id}
                            value={update.data.notes}
                            onChange={(event) =>
                                setUpdateField('notes', event.target.value)
                            }
                            onBlur={() =>
                                updateValidation.validateField('notes')
                            }
                            aria-invalid={Boolean(
                                update.errors.notes ??
                                updateValidation.errors.notes,
                            )}
                            aria-describedby={
                                update.errors.notes ||
                                updateValidation.errors.notes
                                    ? `asset-update-notes-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={2000}
                        />
                        <FieldError
                            id={`asset-update-notes-error-${asset.id}`}
                            message={
                                update.errors.notes ??
                                updateValidation.errors.notes
                            }
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        disabled={update.processing}
                    >
                        ذخیره مشخصات
                    </Button>
                </form>

                <form
                    id={`asset-transfer-form-${asset.id}`}
                    noValidate
                    onSubmit={submitTransfer}
                    className="space-y-3"
                >
                    <h3 className="font-semibold">انتقال و تحویل</h3>
                    <div className="space-y-1.5">
                        <Label htmlFor={'transfer-branch-' + asset.id}>
                            شعبه مقصد
                        </Label>
                        <select
                            id={'transfer-branch-' + asset.id}
                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                            value={transfer.data.branch_id}
                            onChange={(event) =>
                                setTransferField(
                                    'branch_id',
                                    event.target.value,
                                )
                            }
                            onBlur={() =>
                                transferValidation.validateField('branch_id')
                            }
                            aria-invalid={Boolean(
                                transfer.errors.branch_id ??
                                transferValidation.errors.branch_id,
                            )}
                            aria-describedby={
                                transfer.errors.branch_id ||
                                transferValidation.errors.branch_id
                                    ? `asset-transfer-branch-error-${asset.id}`
                                    : undefined
                            }
                            disabled={asset.status === 'disposed'}
                        >
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                            {canManageWorkspaceWide && (
                                <option value="">بدون شعبه</option>
                            )}
                        </select>
                        <FieldError
                            id={`asset-transfer-branch-error-${asset.id}`}
                            message={
                                transfer.errors.branch_id ??
                                transferValidation.errors.branch_id
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'transfer-location-' + asset.id}>
                            محل مقصد
                        </Label>
                        <Input
                            id={'transfer-location-' + asset.id}
                            value={transfer.data.location}
                            onChange={(event) =>
                                setTransferField('location', event.target.value)
                            }
                            onBlur={() =>
                                transferValidation.validateField('location')
                            }
                            aria-invalid={Boolean(
                                transfer.errors.location ??
                                transferValidation.errors.location,
                            )}
                            aria-describedby={
                                transfer.errors.location ||
                                transferValidation.errors.location
                                    ? `asset-transfer-location-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={160}
                            disabled={asset.status === 'disposed'}
                        />
                        <FieldError
                            id={`asset-transfer-location-error-${asset.id}`}
                            message={
                                transfer.errors.location ??
                                transferValidation.errors.location
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'transfer-custodian-' + asset.id}>
                            مسئول تحویل‌گیرنده
                        </Label>
                        <select
                            id={'transfer-custodian-' + asset.id}
                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                            value={transfer.data.custodian_user_id}
                            onChange={(event) =>
                                setTransferField(
                                    'custodian_user_id',
                                    event.target.value,
                                )
                            }
                            onBlur={() =>
                                transferValidation.validateField(
                                    'custodian_user_id',
                                )
                            }
                            aria-invalid={Boolean(
                                transfer.errors.custodian_user_id ??
                                transferValidation.errors.custodian_user_id,
                            )}
                            aria-describedby={
                                transfer.errors.custodian_user_id ||
                                transferValidation.errors.custodian_user_id
                                    ? `asset-transfer-custodian-error-${asset.id}`
                                    : undefined
                            }
                            disabled={asset.status === 'disposed'}
                        >
                            <option value="">بدون مسئول</option>
                            {custodians.map((custodian) => (
                                <option key={custodian.id} value={custodian.id}>
                                    {custodian.name}
                                </option>
                            ))}
                        </select>
                        <FieldError
                            id={`asset-transfer-custodian-error-${asset.id}`}
                            message={
                                transfer.errors.custodian_user_id ??
                                transferValidation.errors.custodian_user_id
                            }
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'transfer-reason-' + asset.id}>
                            علت انتقال
                        </Label>
                        <Input
                            id={'transfer-reason-' + asset.id}
                            value={transfer.data.reason}
                            onChange={(event) =>
                                setTransferField('reason', event.target.value)
                            }
                            onBlur={() =>
                                transferValidation.validateField('reason')
                            }
                            aria-invalid={Boolean(
                                transfer.errors.reason ??
                                transferValidation.errors.reason,
                            )}
                            aria-describedby={
                                transfer.errors.reason ||
                                transferValidation.errors.reason
                                    ? `asset-transfer-reason-error-${asset.id}`
                                    : undefined
                            }
                            maxLength={500}
                            required
                            disabled={asset.status === 'disposed'}
                        />
                        <FieldError
                            id={`asset-transfer-reason-error-${asset.id}`}
                            message={
                                transfer.errors.reason ??
                                transferValidation.errors.reason
                            }
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        disabled={
                            transfer.processing || asset.status === 'disposed'
                        }
                    >
                        ثبت انتقال
                    </Button>
                    {asset.status === 'disposed' && (
                        <p className="text-xs text-muted-foreground">
                            دارایی اسقاط‌شده قابل انتقال نیست.
                        </p>
                    )}
                </form>

                <form
                    id={`asset-transition-form-${asset.id}`}
                    noValidate
                    onSubmit={submitTransition}
                    className="space-y-3"
                >
                    <h3 className="font-semibold">چرخه وضعیت</h3>
                    {allowedTransitions[asset.status].length > 0 ? (
                        <>
                            <div className="space-y-1.5">
                                <Label htmlFor={'asset-status-' + asset.id}>
                                    وضعیت بعدی
                                </Label>
                                <select
                                    id={'asset-status-' + asset.id}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={transition.data.to_status}
                                    onChange={(event) =>
                                        setTransitionField(
                                            'to_status',
                                            event.target.value as Status,
                                        )
                                    }
                                    onBlur={() =>
                                        transitionValidation.validateField(
                                            'to_status',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        transition.errors.to_status ??
                                        transitionValidation.errors.to_status,
                                    )}
                                    aria-describedby={
                                        transition.errors.to_status ||
                                        transitionValidation.errors.to_status
                                            ? `asset-transition-status-error-${asset.id}`
                                            : undefined
                                    }
                                >
                                    {allowedTransitions[asset.status].map(
                                        (status) => (
                                            <option key={status} value={status}>
                                                {statusLabels[status]}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <FieldError
                                    id={`asset-transition-status-error-${asset.id}`}
                                    message={
                                        transition.errors.to_status ??
                                        transitionValidation.errors.to_status
                                    }
                                />
                            </div>
                            {transition.data.to_status === 'disposed' && (
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor={'asset-disposed-' + asset.id}
                                    >
                                        تاریخ اسقاط
                                    </Label>
                                    <PersianDateInput
                                        id={'asset-disposed-' + asset.id}
                                        type="date"
                                        value={transition.data.disposed_at}
                                        onChange={(event) =>
                                            setTransitionField(
                                                'disposed_at',
                                                event.target.value,
                                            )
                                        }
                                        onBlur={() =>
                                            transitionValidation.validateField(
                                                'disposed_at',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            transition.errors.disposed_at ??
                                            transitionValidation.errors
                                                .disposed_at,
                                        )}
                                        aria-describedby={
                                            transition.errors.disposed_at ||
                                            transitionValidation.errors
                                                .disposed_at
                                                ? `asset-transition-disposed-error-${asset.id}`
                                                : undefined
                                        }
                                        required
                                    />
                                    <FieldError
                                        id={`asset-transition-disposed-error-${asset.id}`}
                                        message={
                                            transition.errors.disposed_at ??
                                            transitionValidation.errors
                                                .disposed_at
                                        }
                                    />
                                </div>
                            )}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor={
                                        'asset-transition-reason-' + asset.id
                                    }
                                >
                                    علت تغییر وضعیت
                                </Label>
                                <Input
                                    id={'asset-transition-reason-' + asset.id}
                                    value={transition.data.reason}
                                    onChange={(event) =>
                                        setTransitionField(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        transitionValidation.validateField(
                                            'reason',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        transition.errors.reason ??
                                        transitionValidation.errors.reason,
                                    )}
                                    aria-describedby={
                                        transition.errors.reason ||
                                        transitionValidation.errors.reason
                                            ? `asset-transition-reason-error-${asset.id}`
                                            : undefined
                                    }
                                    maxLength={500}
                                    required
                                />
                                <FieldError
                                    id={`asset-transition-reason-error-${asset.id}`}
                                    message={
                                        transition.errors.reason ??
                                        transitionValidation.errors.reason
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                variant="outline"
                                disabled={transition.processing}
                            >
                                ثبت وضعیت
                            </Button>
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            دارایی اسقاط‌شده وضعیت نهایی دارد.
                        </p>
                    )}
                    {feedback && (
                        <p
                            role="status"
                            aria-live="polite"
                            className="text-xs text-muted-foreground"
                        >
                            {feedback}
                        </p>
                    )}
                </form>
                <form
                    id={`asset-verification-form-${asset.id}`}
                    onSubmit={submitVerification}
                    className="space-y-3 border-t pt-4 xl:border-s xl:border-t-0 xl:ps-4 xl:pt-0"
                >
                    <h3 className="font-semibold">راستی‌آزمایی فیزیکی دارایی</h3>
                    {asset.lastVerifiedAt && (
                        <div className="rounded-xl bg-muted/40 p-3 text-xs text-muted-foreground">
                            آخرین بررسی:{' '}
                            {new Date(asset.lastVerifiedAt).toLocaleString(
                                'fa-IR',
                            )}
                            {' · '}
                            {asset.lastVerificationStatus === 'found'
                                ? 'پیدا شده'
                                : 'پیدا نشده'}
                            {asset.lastVerifiedBy
                                ? ' · ثبت‌کننده: ' + asset.lastVerifiedBy
                                : ''}
                            {asset.lastVerificationNote ? (
                                <p className="mt-1">
                                    {asset.lastVerificationNote}
                                </p>
                            ) : null}
                        </div>
                    )}
                    {asset.status === 'disposed' ? (
                        <p className="text-sm text-muted-foreground">
                            دارایی اسقاط‌شده در شمارش دارایی‌های فعال قابل تأیید
                            نیست.
                        </p>
                    ) : (
                        <>
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor={
                                        'asset-verification-result-' + asset.id
                                    }
                                >
                                    نتیجه شمارش
                                </Label>
                                <select
                                    id={'asset-verification-result-' + asset.id}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={
                                        verification.data.verification_status
                                    }
                                    onChange={(event) =>
                                        verification.setData(
                                            'verification_status',
                                            event.target.value as
                                                | 'found'
                                                | 'missing',
                                        )
                                    }
                                >
                                    <option value="found">
                                        دارایی پیدا شد
                                    </option>
                                    <option value="missing">
                                        دارایی پیدا نشد
                                    </option>
                                </select>
                                <InputError
                                    message={
                                        verification.errors.verification_status
                                    }
                                />
                            </div>
                            {verification.data.verification_status ===
                                'found' && (
                                <>
                                    <div className="space-y-1.5">
                                        <Label
                                            htmlFor={
                                                'asset-verification-condition-' +
                                                asset.id
                                            }
                                        >
                                            وضعیت مشاهده‌شده
                                        </Label>
                                        <select
                                            id={
                                                'asset-verification-condition-' +
                                                asset.id
                                            }
                                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                            value={
                                                verification.data
                                                    .observed_condition
                                            }
                                            onChange={(event) =>
                                                verification.setData(
                                                    'observed_condition',
                                                    event.target.value as
                                                        | 'good'
                                                        | 'fair'
                                                        | 'damaged'
                                                        | 'maintenance',
                                                )
                                            }
                                        >
                                            <option value="good">سالم</option>
                                            <option value="fair">
                                                کارکرده
                                            </option>
                                            <option value="damaged">
                                                آسیب‌دیده
                                            </option>
                                            <option value="maintenance">
                                                نیازمند تعمیر
                                            </option>
                                        </select>
                                        <InputError
                                            message={
                                                verification.errors
                                                    .observed_condition
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label
                                            htmlFor={
                                                'asset-verification-location-' +
                                                asset.id
                                            }
                                        >
                                            محل مشاهده‌شده
                                        </Label>
                                        <Input
                                            id={
                                                'asset-verification-location-' +
                                                asset.id
                                            }
                                            value={
                                                verification.data
                                                    .observed_location
                                            }
                                            onChange={(event) =>
                                                verification.setData(
                                                    'observed_location',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={160}
                                        />
                                        <InputError
                                            message={
                                                verification.errors
                                                    .observed_location
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label
                                            htmlFor={
                                                'asset-verification-custodian-' +
                                                asset.id
                                            }
                                        >
                                            مسئول حاضر
                                        </Label>
                                        <select
                                            id={
                                                'asset-verification-custodian-' +
                                                asset.id
                                            }
                                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                            value={
                                                verification.data
                                                    .observed_custodian_user_id
                                            }
                                            onChange={(event) =>
                                                verification.setData(
                                                    'observed_custodian_user_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">تعیین نشده</option>
                                            {custodians.map((custodian) => (
                                                <option
                                                    key={custodian.id}
                                                    value={custodian.id}
                                                >
                                                    {custodian.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={
                                                verification.errors
                                                    .observed_custodian_user_id
                                            }
                                        />
                                    </div>
                                </>
                            )}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor={
                                        'asset-verification-note-' + asset.id
                                    }
                                >
                                    یادداشت بررسی
                                </Label>
                                <Input
                                    id={'asset-verification-note-' + asset.id}
                                    value={verification.data.note}
                                    onChange={(event) =>
                                        verification.setData(
                                            'note',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={500}
                                />
                                <InputError
                                    message={verification.errors.note}
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                variant="outline"
                                disabled={verification.processing}
                            >
                                {verification.processing
                                    ? 'در حال ثبت...'
                                    : 'ثبت نتیجه راستی‌آزمایی'}
                            </Button>
                        </>
                    )}
                </form>
            </div>
        </details>
    );
}

export default function WorkspaceFixedAssets({
    workspace,
    assets,
    statusCounts,
    branches,
    manageableBranches,
    categories,
    filters,
    custodians,
    recentEvents,
    search: initialSearch,
    canManage,
    canManageWorkspaceWide,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const [search, setSearch] = useState(initialSearch);
    const [categoryFilter, setCategoryFilter] = useState(filters.category);
    const [branchFilter, setBranchFilter] = useState(filters.branchId);
    const [statusFilter, setStatusFilter] = useState<Status | ''>(
        filters.status,
    );
    const [assetScannerOpen, setAssetScannerOpen] = useState(false);
    const [assetScannerMode, setAssetScannerMode] = useState<
        'lookup' | 'register'
    >('lookup');
    const [assetScanFeedback, setAssetScanFeedback] = useState('');
    const form = useForm({
        asset_code: '',
        name: '',
        category: '',
        manufacturer: '',
        model: '',
        serial_number: '',
        acquired_on: new Date().toISOString().slice(0, 10),
        acquisition_cost: '',
        currency: workspace.defaultCurrency || 'USD',
        source_reference: '',
        branch_id:
            manageableBranches.length > 0
                ? String(manageableBranches[0].id)
                : '',
        location: '',
        custodian_user_id: '',
        notes: '',
    });
    const createValidation = useSmartFormValidation(
        form.data,
        {
            asset_code: {
                label: 'شناسه دارایی',
                required: true,
                maxLength: 64,
            },
            name: { label: 'نام دارایی', required: true, maxLength: 160 },
            category: { label: 'دسته‌بندی', required: true, maxLength: 100 },
            manufacturer: { label: 'سازنده', maxLength: 120 },
            model: { label: 'مدل', maxLength: 120 },
            serial_number: { label: 'شماره سریال', maxLength: 120 },
            acquired_on: { label: 'تاریخ خرید', type: 'date', required: true },
            acquisition_cost: {
                label: 'بهای خرید',
                type: 'number',
                required: true,
                min: 0,
                maxIntegerDigits: 16,
                decimalPlaces: 4,
            },
            currency: {
                label: 'واحد پول',
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            source_reference: { label: 'مرجع خرید / سند منبع', maxLength: 150 },
            branch_id: { label: 'شعبه', type: 'number', integer: true, min: 1 },
            location: { label: 'محل استقرار', maxLength: 160 },
            custodian_user_id: {
                label: 'مسئول دارایی',
                type: 'number',
                integer: true,
                min: 1,
            },
            notes: { label: 'یادداشت', maxLength: 2000 },
        },
        locale,
    );

    function setCreateField(field: keyof typeof form.data, value: string) {
        form.setData(field, value);
        form.clearErrors(field);
        createValidation.clearFieldError(field);
    }

    function focusCreateInvalid(): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(
                    '#fixed-asset-create-form [aria-invalid="true"]',
                )
                ?.focus();
        });
    }

    function submitCreate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        if (!createValidation.validate()) {
            focusCreateInvalid();
            return;
        }

        const assetCode = form.data.asset_code.trim().toUpperCase();
        if (!/^[A-Z0-9][A-Z0-9._/-]{0,63}$/.test(assetCode)) {
            form.setError(
                'asset_code',
                'شناسه باید با حرف لاتین یا عدد شروع شود و فقط شامل حروف لاتین، عدد، نقطه، خط تیره و ممیز باشد.',
            );
            focusCreateInvalid();
            return;
        }

        form.transform((data) => ({
            ...data,
            asset_code: assetCode,
            branch_id: data.branch_id || null,
            custodian_user_id: data.custodian_user_id || null,
        }));
        form.post('/workspaces/' + workspace.id + '/fixed-assets', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset(
                    'asset_code',
                    'name',
                    'category',
                    'manufacturer',
                    'model',
                    'serial_number',
                    'acquisition_cost',
                    'source_reference',
                    'location',
                    'custodian_user_id',
                    'notes',
                );
                createValidation.clearErrors();
            },
            onError: focusCreateInvalid,
        });
    }

    function submitSearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            '/workspaces/' + workspace.id + '/fixed-assets',
            {
                search,
                category: categoryFilter,
                branch_id: branchFilter,
                status: statusFilter,
            },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    function openAssetScanner(mode: 'lookup' | 'register'): void {
        setAssetScannerMode(mode);
        setAssetScanFeedback('');
        setAssetScannerOpen(true);
    }

    function applyAssetScan(items: ScanQueueItem[]): void {
        if (items.length !== 1) {
            setAssetScanFeedback(
                items.length > 1
                    ? 'برای هر بار جست‌وجو یا ثبت دارایی فقط یک شناسه اسکن کنید؛ هیچ موردی اعمال نشد.'
                    : 'شناسه قابل استفاده‌ای دریافت نشد.',
            );
            setAssetScannerOpen(false);
            return;
        }

        const candidate = items[0];
        const gs1AssetIdentifiers = ['8004', '8003', '8002'].flatMap((ai) => {
            const identifier = candidate.gs1?.[ai]?.trim();

            return identifier ? [identifier] : [];
        });

        if (
            assetScannerMode === 'register' &&
            candidate.status !== 'matched' &&
            gs1AssetIdentifiers.length > 1
        ) {
            setAssetScanFeedback(
                'این کد GS1 بیش از یک شناسه هویتی دارایی دارد؛ برای جلوگیری از ثبت شناسه اشتباه هیچ مقداری اعمال نشد.',
            );
            setAssetScannerOpen(false);
            return;
        }

        const scannedCode =
            candidate.status === 'matched'
                ? (candidate.sku ?? candidate.lastBarcode)
                : gs1AssetIdentifiers.length === 1
                  ? gs1AssetIdentifiers[0]
                  : (candidate.scannedCodes?.[0]?.value ??
                    candidate.lastBarcode ??
                    candidate.barcode);
        const code = scannedCode
            .replace(/^LENYA-ASSET:/i, '')
            .trim()
            .toUpperCase();

        if (assetScannerMode === 'lookup') {
            if (candidate.status !== 'matched' || !candidate.sku) {
                setAssetScanFeedback(
                    'این شناسه در دارایی‌های قابل مشاهدهٔ این فضای کاری پیدا نشد.',
                );
                setAssetScannerOpen(false);
                return;
            }

            setSearch(candidate.sku);
            router.get(
                '/workspaces/' + workspace.id + '/fixed-assets',
                {
                    search: candidate.sku,
                    category: categoryFilter,
                    branch_id: branchFilter,
                    status: statusFilter,
                },
                {
                    preserveScroll: true,
                    preserveState: true,
                    replace: true,
                },
            );
            setAssetScanFeedback('دارایی ' + candidate.sku + ' پیدا شد.');
            setAssetScannerOpen(false);
            return;
        }

        if (candidate.status === 'matched') {
            setAssetScanFeedback(
                'دارایی ' +
                    (candidate.sku ?? code) +
                    ' از قبل ثبت شده است؛ از جست‌وجوی اسکن برای یافتن آن استفاده کنید.',
            );
            setAssetScannerOpen(false);
            return;
        }

        if (!/^[A-Z0-9][A-Z0-9._/-]{0,63}$/.test(code)) {
            setAssetScanFeedback(
                'شناسه اسکن‌شده با قالب مجاز شناسه دارایی سازگار نیست.',
            );
            setAssetScannerOpen(false);
            return;
        }

        setCreateField('asset_code', code);
        setAssetScanFeedback(
            'شناسه ' +
                code +
                ' در فرم ثبت دارایی قرار گرفت؛ سایر اطلاعات را تکمیل و فرم را ذخیره کنید.',
        );
        setAssetScannerOpen(false);
        window.requestAnimationFrame(() =>
            document.getElementById('asset_code')?.focus(),
        );
    }

    const countCards: {
        key: Status;
        label: string;
        icon: typeof ShieldCheck;
    }[] = [
        { key: 'active', label: 'دارایی فعال', icon: ShieldCheck },
        { key: 'idle', label: 'راکد', icon: ClipboardList },
        { key: 'maintenance', label: 'در تعمیر', icon: Wrench },
        { key: 'disposed', label: 'اسقاط‌شده', icon: Building2 },
    ];

    return (
        <>
            <Head title={'دارایی‌های ثابت ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50/90 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                    <Link
                        href={
                            '/workspaces/' + workspace.id + '/financial-reports'
                        }
                        className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowRight className="size-4" />
                        بازگشت به گزارش مالی
                    </Link>
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl dark:text-white">
                                مدیریت دارایی‌های ثابت
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">
                                دفتر ثبت تجهیزات و اموال، نگهداری تاریخچه
                                جابه‌جایی، مسئول تحویل و تغییر وضعیت در فضای کاری{' '}
                                {workspace.name}.
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => openAssetScanner('lookup')}
                            >
                                <ScanLine aria-hidden="true" />
                                یافتن دارایی با اسکن
                            </Button>
                            <Badge
                                variant="outline"
                                className="rounded-full px-3 py-1"
                            >
                                نسخه عملیاتی ۱
                            </Badge>
                        </div>
                    </div>
                    <p className="mt-4 rounded-xl border border-amber-500/20 bg-amber-500/5 px-4 py-3 text-xs leading-6 text-muted-foreground">
                        این نسخه دفتر ثبت و کنترل عملیاتی دارایی است. محاسبه
                        استهلاک، ارزش‌گذاری مالیاتی و ثبت خودکار سند حسابداری تا
                        زمان تأیید سیاست مالی و مقررات مربوط فعال نیست.
                    </p>
                </header>

                {assetScanFeedback ? (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-xl border bg-muted/40 px-4 py-3 text-sm"
                    >
                        {assetScanFeedback}
                    </p>
                ) : null}

                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Link
                        href={
                            '/workspaces/' +
                            workspace.id +
                            '/fixed-assets/stocktakes'
                        }
                        className="inline-flex min-h-10 items-center rounded-xl border px-4 text-sm font-semibold text-primary hover:bg-muted/50"
                    >
                        موجودی‌برداری فیزیکی دارایی‌ها
                    </Link>
                </div>

                <section
                    aria-label="خلاصه وضعیت دارایی‌ها"
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                >
                    {countCards.map(({ key, label, icon: Icon }) => (
                        <article
                            key={key}
                            className="rounded-2xl border bg-card p-4 shadow-sm"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-sm text-muted-foreground">
                                    {label}
                                </span>
                                <span className="rounded-xl bg-muted p-2">
                                    <Icon
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </span>
                            </div>
                            <p className="mt-3 text-2xl font-bold tabular-nums">
                                {statusCounts[key] ?? 0}
                            </p>
                        </article>
                    ))}
                </section>

                {canManage && (
                    <BusinessTaskSection
                        className="fixed-asset-registration-panel"
                        title="ثبت دارایی جدید"
                        description="برای هر دارایی یک شناسه یکتا ثبت می‌شود و رویداد ثبت اولیه در تاریخچه نگهداری خواهد شد."
                    >
                        <form
                            id="fixed-asset-create-form"
                            noValidate
                            onSubmit={submitCreate}
                            className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                        >
                            <div className="space-y-1.5">
                                <Label htmlFor="asset_code">شناسه دارایی</Label>
                                <Input
                                    id="asset_code"
                                    value={form.data.asset_code}
                                    onChange={(event) =>
                                        setCreateField(
                                            'asset_code',
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'asset_code',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.asset_code ??
                                        createValidation.errors.asset_code,
                                    )}
                                    aria-describedby={
                                        form.errors.asset_code ||
                                        createValidation.errors.asset_code
                                            ? 'fixed-asset-code-error'
                                            : undefined
                                    }
                                    maxLength={64}
                                    required
                                    placeholder="مثلاً LAP-001"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() => openAssetScanner('register')}
                                >
                                    <ScanLine aria-hidden="true" />
                                    اسکن شناسه دارایی
                                </Button>
                                <InputError
                                    id="fixed-asset-code-error"
                                    role="alert"
                                    message={
                                        form.errors.asset_code ??
                                        createValidation.errors.asset_code
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="name">نام دارایی</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        setCreateField(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField('name')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.name ??
                                        createValidation.errors.name,
                                    )}
                                    aria-describedby={
                                        form.errors.name ||
                                        createValidation.errors.name
                                            ? 'fixed-asset-name-error'
                                            : undefined
                                    }
                                    maxLength={160}
                                    required
                                />
                                <InputError
                                    id="fixed-asset-name-error"
                                    role="alert"
                                    message={
                                        form.errors.name ??
                                        createValidation.errors.name
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="category">دسته‌بندی</Label>
                                <Input
                                    id="category"
                                    value={form.data.category}
                                    onChange={(event) =>
                                        setCreateField(
                                            'category',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'category',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.category ??
                                        createValidation.errors.category,
                                    )}
                                    aria-describedby={
                                        form.errors.category ||
                                        createValidation.errors.category
                                            ? 'fixed-asset-category-error'
                                            : undefined
                                    }
                                    maxLength={100}
                                    required
                                    placeholder="تجهیزات اداری"
                                />
                                <InputError
                                    id="fixed-asset-category-error"
                                    role="alert"
                                    message={
                                        form.errors.category ??
                                        createValidation.errors.category
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="serial_number">
                                    شماره سریال
                                </Label>
                                <Input
                                    id="serial_number"
                                    value={form.data.serial_number}
                                    onChange={(event) =>
                                        setCreateField(
                                            'serial_number',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'serial_number',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.serial_number ??
                                        createValidation.errors.serial_number,
                                    )}
                                    aria-describedby={
                                        form.errors.serial_number ||
                                        createValidation.errors.serial_number
                                            ? 'fixed-asset-serial-error'
                                            : undefined
                                    }
                                    maxLength={120}
                                />
                                <InputError
                                    id="fixed-asset-serial-error"
                                    role="alert"
                                    message={
                                        form.errors.serial_number ??
                                        createValidation.errors.serial_number
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="manufacturer">سازنده</Label>
                                <Input
                                    id="manufacturer"
                                    value={form.data.manufacturer}
                                    onChange={(event) =>
                                        setCreateField(
                                            'manufacturer',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'manufacturer',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.manufacturer ??
                                        createValidation.errors.manufacturer,
                                    )}
                                    aria-describedby={
                                        form.errors.manufacturer ||
                                        createValidation.errors.manufacturer
                                            ? 'fixed-asset-manufacturer-error'
                                            : undefined
                                    }
                                    maxLength={120}
                                />
                                <InputError
                                    id="fixed-asset-manufacturer-error"
                                    role="alert"
                                    message={
                                        form.errors.manufacturer ??
                                        createValidation.errors.manufacturer
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="model">مدل</Label>
                                <Input
                                    id="model"
                                    value={form.data.model}
                                    onChange={(event) =>
                                        setCreateField(
                                            'model',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField('model')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.model ??
                                        createValidation.errors.model,
                                    )}
                                    aria-describedby={
                                        form.errors.model ||
                                        createValidation.errors.model
                                            ? 'fixed-asset-model-error'
                                            : undefined
                                    }
                                    maxLength={120}
                                />
                                <InputError
                                    id="fixed-asset-model-error"
                                    role="alert"
                                    message={
                                        form.errors.model ??
                                        createValidation.errors.model
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="acquired_on">تاریخ خرید</Label>
                                <PersianDateInput
                                    id="acquired_on"
                                    type="date"
                                    value={form.data.acquired_on}
                                    onChange={(event) =>
                                        setCreateField(
                                            'acquired_on',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'acquired_on',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.acquired_on ??
                                        createValidation.errors.acquired_on,
                                    )}
                                    aria-describedby={
                                        form.errors.acquired_on ||
                                        createValidation.errors.acquired_on
                                            ? 'fixed-asset-acquired-on-error'
                                            : undefined
                                    }
                                    required
                                />
                                <InputError
                                    id="fixed-asset-acquired-on-error"
                                    role="alert"
                                    message={
                                        form.errors.acquired_on ??
                                        createValidation.errors.acquired_on
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="acquisition_cost">
                                    بهای خرید
                                </Label>
                                <MoneyInput
                                    id="acquisition_cost"
                                    value={form.data.acquisition_cost}
                                    onValueChange={(value) =>
                                        setCreateField(
                                            'acquisition_cost',
                                            value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'acquisition_cost',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.acquisition_cost ??
                                        createValidation.errors
                                            .acquisition_cost,
                                    )}
                                    aria-describedby={
                                        form.errors.acquisition_cost ||
                                        createValidation.errors.acquisition_cost
                                            ? 'fixed-asset-cost-error'
                                            : undefined
                                    }
                                    currency={form.data.currency}
                                    min="0"
                                    required
                                />
                                <InputError
                                    id="fixed-asset-cost-error"
                                    role="alert"
                                    message={
                                        form.errors.acquisition_cost ??
                                        createValidation.errors.acquisition_cost
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="currency">واحد پول</Label>
                                <Input
                                    id="currency"
                                    value={form.data.currency}
                                    onChange={(event) =>
                                        setCreateField(
                                            'currency',
                                            event.target.value
                                                .toUpperCase()
                                                .replace(/[^A-Z]/g, '')
                                                .slice(0, 3),
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'currency',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.currency ??
                                        createValidation.errors.currency,
                                    )}
                                    aria-describedby={
                                        form.errors.currency ||
                                        createValidation.errors.currency
                                            ? 'fixed-asset-currency-error'
                                            : undefined
                                    }
                                    maxLength={3}
                                    minLength={3}
                                    required
                                />
                                <InputError
                                    id="fixed-asset-currency-error"
                                    role="alert"
                                    message={
                                        form.errors.currency ??
                                        createValidation.errors.currency
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="source_reference">
                                    مرجع خرید / سند منبع
                                </Label>
                                <Input
                                    id="source_reference"
                                    value={form.data.source_reference}
                                    onChange={(event) =>
                                        setCreateField(
                                            'source_reference',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'source_reference',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.source_reference ??
                                        createValidation.errors
                                            .source_reference,
                                    )}
                                    aria-describedby={
                                        form.errors.source_reference ||
                                        createValidation.errors.source_reference
                                            ? 'fixed-asset-source-error'
                                            : undefined
                                    }
                                    maxLength={150}
                                    placeholder="شماره سفارش خرید یا فاکتور"
                                />
                                <InputError
                                    id="fixed-asset-source-error"
                                    role="alert"
                                    message={
                                        form.errors.source_reference ??
                                        createValidation.errors.source_reference
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="branch_id">شعبه</Label>
                                <select
                                    id="branch_id"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.branch_id}
                                    onChange={(event) =>
                                        setCreateField(
                                            'branch_id',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'branch_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.branch_id ??
                                        createValidation.errors.branch_id,
                                    )}
                                    aria-describedby={
                                        form.errors.branch_id ||
                                        createValidation.errors.branch_id
                                            ? 'fixed-asset-branch-error'
                                            : undefined
                                    }
                                >
                                    {canManageWorkspaceWide && (
                                        <option value="">
                                            کل فضای کاری / بدون شعبه
                                        </option>
                                    )}
                                    {manageableBranches.map((branch) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="fixed-asset-branch-error"
                                    role="alert"
                                    message={
                                        form.errors.branch_id ??
                                        createValidation.errors.branch_id
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="custodian_user_id">
                                    مسئول دارایی
                                </Label>
                                <select
                                    id="custodian_user_id"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.custodian_user_id}
                                    onChange={(event) =>
                                        setCreateField(
                                            'custodian_user_id',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'custodian_user_id',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.custodian_user_id ??
                                        createValidation.errors
                                            .custodian_user_id,
                                    )}
                                    aria-describedby={
                                        form.errors.custodian_user_id ||
                                        createValidation.errors
                                            .custodian_user_id
                                            ? 'fixed-asset-custodian-error'
                                            : undefined
                                    }
                                >
                                    <option value="">تعیین نشده</option>
                                    {custodians.map((custodian) => (
                                        <option
                                            key={custodian.id}
                                            value={custodian.id}
                                        >
                                            {custodian.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="fixed-asset-custodian-error"
                                    role="alert"
                                    message={
                                        form.errors.custodian_user_id ??
                                        createValidation.errors
                                            .custodian_user_id
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="location">محل استقرار</Label>
                                <Input
                                    id="location"
                                    value={form.data.location}
                                    onChange={(event) =>
                                        setCreateField(
                                            'location',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField(
                                            'location',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.location ??
                                        createValidation.errors.location,
                                    )}
                                    aria-describedby={
                                        form.errors.location ||
                                        createValidation.errors.location
                                            ? 'fixed-asset-location-error'
                                            : undefined
                                    }
                                    maxLength={160}
                                    placeholder="طبقه، اتاق یا انبار"
                                />
                                <InputError
                                    id="fixed-asset-location-error"
                                    role="alert"
                                    message={
                                        form.errors.location ??
                                        createValidation.errors.location
                                    }
                                />
                            </div>
                            <div className="space-y-1.5 sm:col-span-2 xl:col-span-3">
                                <Label htmlFor="notes">یادداشت</Label>
                                <Input
                                    id="notes"
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        setCreateField(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                    onBlur={() =>
                                        createValidation.validateField('notes')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.notes ??
                                        createValidation.errors.notes,
                                    )}
                                    aria-describedby={
                                        form.errors.notes ||
                                        createValidation.errors.notes
                                            ? 'fixed-asset-notes-error'
                                            : undefined
                                    }
                                    maxLength={2000}
                                />
                                <InputError
                                    id="fixed-asset-notes-error"
                                    role="alert"
                                    message={
                                        form.errors.notes ??
                                        createValidation.errors.notes
                                    }
                                />
                            </div>
                            {(Object.keys(form.errors).length > 0 ||
                                Object.keys(createValidation.errors).length >
                                    0) && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive sm:col-span-2 xl:col-span-4"
                                >
                                    {translate(
                                        locale,
                                        'forms.validation.summary',
                                    )}
                                </p>
                            )}
                            <div className="flex items-end">
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        (!canManageWorkspaceWide &&
                                            manageableBranches.length === 0)
                                    }
                                    className="w-full sm:w-auto"
                                >
                                    <Plus className="size-4" />
                                    ثبت در دفتر دارایی
                                </Button>
                            </div>
                        </form>
                        {!canManageWorkspaceWide &&
                            manageableBranches.length === 0 && (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    برای ثبت دارایی، ابتدا باید دسترسی فعال به
                                    یکی از شعب داشته باشید.
                                </p>
                            )}
                    </BusinessTaskSection>
                )}

                <BusinessTaskSection
                    title="فهرست دارایی‌ها"
                    description="جست‌وجو بر اساس شناسه، نام یا شماره سریال."
                >
                    <form
                        onSubmit={submitSearch}
                        className="mb-4 grid gap-2 md:grid-cols-2 xl:grid-cols-[minmax(220px,2fr)_1fr_1fr_1fr_auto_auto]"
                    >
                        <div className="min-w-[220px]">
                            <Label htmlFor="asset-search" className="sr-only">
                                جست‌وجوی دارایی
                            </Label>
                            <Input
                                id="asset-search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="جست‌وجوی شناسه، نام یا سریال..."
                            />
                        </div>
                        <div className="space-y-1">
                            <Label
                                htmlFor="asset-filter-category"
                                className="sr-only"
                            >
                                دسته‌بندی
                            </Label>
                            <select
                                id="asset-filter-category"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={categoryFilter}
                                onChange={(event) =>
                                    setCategoryFilter(event.target.value)
                                }
                            >
                                <option value="">همه دسته‌بندی‌ها</option>
                                {categories.map((category) => (
                                    <option key={category} value={category}>
                                        {category}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1">
                            <Label
                                htmlFor="asset-filter-branch"
                                className="sr-only"
                            >
                                شعبه
                            </Label>
                            <select
                                id="asset-filter-branch"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={branchFilter}
                                onChange={(event) =>
                                    setBranchFilter(event.target.value)
                                }
                            >
                                <option value="">همه شعب مجاز</option>
                                {canManageWorkspaceWide && (
                                    <option value="unassigned">
                                        بدون شعبه / کل فضای کاری
                                    </option>
                                )}
                                {branches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1">
                            <Label
                                htmlFor="asset-filter-status"
                                className="sr-only"
                            >
                                وضعیت
                            </Label>
                            <select
                                id="asset-filter-status"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={statusFilter}
                                onChange={(event) =>
                                    setStatusFilter(
                                        event.target.value as Status | '',
                                    )
                                }
                            >
                                <option value="">همه وضعیت‌ها</option>
                                {(Object.keys(statusLabels) as Status[]).map(
                                    (status) => (
                                        <option key={status} value={status}>
                                            {statusLabels[status]}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>
                        <Button type="submit" variant="outline">
                            <Search className="size-4" /> اعمال فیلتر
                        </Button>
                        {(search !== '' ||
                            categoryFilter !== '' ||
                            branchFilter !== '' ||
                            statusFilter !== '') && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setSearch('');
                                    setCategoryFilter('');
                                    setBranchFilter('');
                                    setStatusFilter('');
                                    router.get(
                                        '/workspaces/' +
                                            workspace.id +
                                            '/fixed-assets',
                                        {},
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                            replace: true,
                                        },
                                    );
                                }}
                            >
                                پاک‌کردن فیلترها
                            </Button>
                        )}
                    </form>
                    {assets.length === 0 ? (
                        <div className="rounded-2xl border border-dashed p-8 text-center">
                            <Building2
                                className="mx-auto mb-3 size-8 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p className="font-semibold">
                                {search
                                    ? 'دارایی منطبق پیدا نشد.'
                                    : 'هنوز دارایی ثابتی ثبت نشده است.'}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                شناسه، نام یا شماره سریال را بررسی کنید؛ یا
                                نخستین دارایی را ثبت کنید.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {assets.map((asset) => (
                                <article
                                    key={asset.id}
                                    className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-4">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">
                                                    {asset.name}
                                                </h3>
                                                <StatusBadge
                                                    status={asset.status}
                                                />
                                                <Badge
                                                    variant="outline"
                                                    className="font-mono"
                                                >
                                                    {asset.assetCode}
                                                </Badge>
                                            </div>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {asset.category}
                                                {asset.manufacturer
                                                    ? ' · ' + asset.manufacturer
                                                    : ''}
                                                {asset.model
                                                    ? ' · ' + asset.model
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="text-left" dir="ltr">
                                            <p className="font-semibold tabular-nums">
                                                {formatCurrencyAmount(
                                                    asset.acquisitionCost,
                                                    asset.currency,
                                                )}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                بهای ثبت‌شده · {asset.acquiredOn}
                                            </p>
                                        </div>
                                    </div>
                                    <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                شعبه
                                            </dt>
                                            <dd className="mt-1 font-medium">
                                                {asset.branchName ??
                                                    'کل فضای کاری'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                محل استقرار
                                            </dt>
                                            <dd className="mt-1 font-medium">
                                                {asset.location || 'ثبت نشده'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                مسئول
                                            </dt>
                                            <dd className="mt-1 font-medium">
                                                {asset.custodianName ||
                                                    'تعیین نشده'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                شماره سریال
                                            </dt>
                                            <dd className="mt-1 font-medium">
                                                {asset.serialNumber ||
                                                    'ثبت نشده'}
                                            </dd>
                                        </div>
                                        {asset.sourceReference && (
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    مرجع خرید / سند منبع
                                                </dt>
                                                <dd className="mt-1 font-medium">
                                                    {asset.sourceReference}
                                                </dd>
                                            </div>
                                        )}
                                    </dl>
                                    {asset.status === 'disposed' && (
                                        <p className="mt-3 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
                                            اسقاط در{' '}
                                            {asset.disposedAt ??
                                                'تاریخ ثبت‌نشده'}{' '}
                                            · {asset.disposedReason}
                                        </p>
                                    )}
                                    {asset.canManage && (
                                        <AssetManagement
                                            asset={asset}
                                            locale={locale}
                                            workspaceId={workspace.id}
                                            branches={manageableBranches}
                                            custodians={custodians}
                                            canManageWorkspaceWide={
                                                canManageWorkspaceWide
                                            }
                                        />
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                    {assets.length === 200 && (
                        <p className="mt-3 text-xs text-muted-foreground">
                            ۲۰۰ مورد اخیر نمایش داده شده‌اند؛ برای یافتن موارد
                            قدیمی‌تر از جست‌وجو استفاده کنید.
                        </p>
                    )}
                </BusinessTaskSection>

                <BusinessTaskSection
                    title="تاریخچه رویدادها"
                    description="ثبت، ویرایش، جابه‌جایی و تغییر وضعیت به‌صورت رویدادهای غیرقابل‌ویرایش نگهداری می‌شوند."
                >
                    {recentEvents.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                            رویدادی برای نمایش وجود ندارد.
                        </p>
                    ) : (
                        <ol className="space-y-3">
                            {recentEvents.map((event) => (
                                <li
                                    key={event.id}
                                    className="flex gap-3 rounded-xl border p-3"
                                >
                                    <span
                                        className="mt-1 size-2 shrink-0 rounded-full bg-primary"
                                        aria-hidden="true"
                                    />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="text-sm font-semibold">
                                                {event.assetName ?? 'دارایی'}{' '}
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {event.assetCode}
                                                </span>
                                            </p>
                                            <time
                                                className="text-xs text-muted-foreground"
                                                dateTime={
                                                    event.createdAt ?? undefined
                                                }
                                            >
                                                {event.createdAt
                                                    ? new Date(
                                                          event.createdAt,
                                                      ).toLocaleString('fa-IR')
                                                    : 'زمان نامشخص'}
                                            </time>
                                        </div>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {event.type === 'registered'
                                                ? 'ثبت اولیه'
                                                : event.type === 'updated'
                                                  ? 'ویرایش مشخصات'
                                                  : event.type === 'transferred'
                                                    ? 'انتقال و تحویل'
                                                    : 'تغییر وضعیت'}
                                            {event.fromStatus && event.toStatus
                                                ? ' · ' +
                                                  statusLabels[
                                                      event.fromStatus
                                                  ] +
                                                  ' ← ' +
                                                  statusLabels[event.toStatus]
                                                : ''}
                                        </p>
                                        {event.reason && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                علت: {event.reason}
                                            </p>
                                        )}
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            ثبت‌کننده: {event.actor ?? 'نامشخص'}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    )}
                </BusinessTaskSection>
            </div>
            <UniversalScannerDialog
                open={assetScannerOpen}
                onOpenChange={setAssetScannerOpen}
                workspaceId={workspace.id}
                title={
                    assetScannerMode === 'lookup'
                        ? 'یافتن دارایی با شناسه QR یا بارکد'
                        : 'ثبت شناسه دارایی با اسکن'
                }
                entityLabel="دارایی"
                resolveEndpoint={
                    '/workspaces/' +
                    workspace.id +
                    '/fixed-assets/scanner/resolve'
                }
                duplicatePolicy="ignore"
                quantityEnabled={false}
                onApply={applyAssetScan}
            />
        </>
    );
}
