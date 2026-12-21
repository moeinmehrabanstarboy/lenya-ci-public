import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Box,
    CalendarDays,
    ClipboardList,
    CreditCard,
    Package,
    Plus,
    Wrench,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmount, sumDecimalAmounts } from '@/lib/finance';

type PageMode = 'overview' | 'assets' | 'bookings' | 'contracts';
type AssetStatus = 'available' | 'rented' | 'maintenance' | 'retired';
type BookingStatus = 'confirmed' | 'cancelled' | 'converted';
type ContractStatus = 'active' | 'returned';

type RentalAsset = {
    id: number;
    assetCode: string;
    name: string;
    category: string;
    serialNumber: string | null;
    dailyRate: string;
    lateFeePerDay: string;
    securityDepositAmount: string;
    currency: string;
    status: AssetStatus;
    condition: string;
    location: string | null;
    notes: string | null;
    revision: number;
};

type RentalBooking = {
    id: number;
    assetId: number;
    assetCode: string | null;
    assetName: string | null;
    customerName: string;
    customerPhone: string | null;
    startDate: string;
    expectedReturnDate: string;
    dailyRate: string;
    deposit: string;
    currency: string;
    status: BookingStatus;
    notes: string | null;
    revision: number;
};

type RentalContract = {
    id: number;
    contractNumber: string;
    assetId: number;
    assetCode: string | null;
    assetName: string | null;
    customerName: string;
    customerPhone: string | null;
    startDate: string;
    expectedReturnDate: string;
    returnedAt: string | null;
    status: ContractStatus;
    currency: string;
    depositReceived: string;
    depositRefundable: string;
    depositApplied: string;
    rentAmount: string;
    lateFeeAmount: string;
    damageFeeAmount: string;
    totalCharge: string;
    receivedAmount: string;
    outstandingAmount: string;
    lateDays: number;
    rentalDays: number;
    revision: number;
};

type FinancialAccount = {
    id: number;
    name: string;
    type: string;
    currency: string;
    branchId: number | null;
};

type Props = {
    workspace: { id: number; name: string };
    branch: { id: number; name: string };
    currency: string;
    pageMode: PageMode;
    canManage: boolean;
    canManageFinance: boolean;
    assets: RentalAsset[];
    bookings: RentalBooking[];
    contracts: RentalContract[];
    financialAccounts: FinancialAccount[];
    summary: {
        assets: number;
        availableAssets: number;
        confirmedBookings: number;
        activeContracts: number;
        overdueContracts: number;
        outstandingAmount: string;
    };
};

function makeIdempotencyKey(prefix: string): string {
    return `${prefix}.${Date.now()}.${Math.random().toString(16).slice(2, 14)}`;
}

function localDate(offset = 0): string {
    const date = new Date();
    date.setDate(date.getDate() + offset);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function assetStatusLabel(status: AssetStatus): string {
    return {
        available: 'آماده اجاره',
        rented: 'در اختیار مشتری',
        maintenance: 'در تعمیر / توقف',
        retired: 'خارج از چرخه',
    }[status];
}

function bookingStatusLabel(status: BookingStatus): string {
    return {
        confirmed: 'رزرو تأییدشده',
        cancelled: 'لغوشده',
        converted: 'تبدیل به قرارداد',
    }[status];
}

function contractStatusLabel(status: ContractStatus): string {
    return status === 'active' ? 'اجاره فعال' : 'بازگشت ثبت‌شده';
}

function StatusBadge({
    children,
    variant = 'secondary',
}: {
    children: ReactNode;
    variant?: 'default' | 'secondary' | 'destructive' | 'outline';
}) {
    return <Badge variant={variant}>{children}</Badge>;
}

function ErrorText({ message }: { message?: string }) {
    return message ? <InputError message={message} /> : null;
}

function formErrorMessage(errors: unknown, key: string): string | undefined {
    if (typeof errors !== 'object' || errors === null) {
        return undefined;
    }

    const value = (errors as Record<string, unknown>)[key];

    return typeof value === 'string' ? value : undefined;
}

function Field({
    label,
    htmlFor,
    children,
    error,
}: {
    label: string;
    htmlFor: string;
    children: ReactNode;
    error?: string;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            <ErrorText message={error} />
        </div>
    );
}

function AssetCard({
    asset,
    branchBase,
    canManage,
    currency,
}: {
    asset: RentalAsset;
    branchBase: string;
    canManage: boolean;
    currency: string;
}) {
    const [expanded, setExpanded] = useState(false);
    const edit = useForm({
        revision: asset.revision,
        name: asset.name,
        category: asset.category,
        serial_number: asset.serialNumber ?? '',
        daily_rate: asset.dailyRate,
        late_fee_per_day: asset.lateFeePerDay,
        security_deposit_amount: asset.securityDepositAmount,
        location: asset.location ?? '',
        notes: asset.notes ?? '',
    });
    const transition = useForm({
        revision: asset.revision,
        status: (asset.status === 'maintenance'
            ? 'available'
            : 'maintenance') as 'available' | 'maintenance' | 'retired',
        asset_condition:
            asset.status === 'maintenance' ? 'good' : asset.condition,
        reason: '',
        idempotency_key: makeIdempotencyKey('rental.asset.status'),
    });

    function submitEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        edit.patch(`${branchBase}/assets/${asset.id}`, {
            preserveScroll: true,
            onSuccess: () => setExpanded(false),
        });
    }

    function submitTransition(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        transition.patch(`${branchBase}/assets/${asset.id}/status`, {
            preserveScroll: true,
            onSuccess: () => {
                transition.setData('reason', '');
                transition.setData(
                    'idempotency_key',
                    makeIdempotencyKey('rental.asset.status'),
                );
            },
        });
    }

    const statusVariant =
        asset.status === 'available'
            ? 'default'
            : asset.status === 'retired'
              ? 'destructive'
              : 'secondary';

    return (
        <article className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold">{asset.name}</h3>
                        <StatusBadge variant={statusVariant}>
                            {assetStatusLabel(asset.status)}
                        </StatusBadge>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground" dir="ltr">
                        {asset.assetCode}
                        {asset.serialNumber ? ` · ${asset.serialNumber}` : ''}
                    </p>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {asset.category}
                        {asset.location ? ` · ${asset.location}` : ''}
                    </p>
                </div>
                <div className="text-left">
                    <p className="text-xs text-muted-foreground">نرخ روزانه</p>
                    <p className="font-bold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(asset.dailyRate, currency)}
                    </p>
                </div>
            </div>
            <div className="mt-4 grid grid-cols-2 gap-3 rounded-xl bg-muted/40 p-3 text-sm sm:grid-cols-3">
                <div>
                    <p className="text-xs text-muted-foreground">سپرده تضمین</p>
                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(
                            asset.securityDepositAmount,
                            currency,
                        )}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        جریمه هر روز تأخیر
                    </p>
                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(asset.lateFeePerDay, currency)}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">وضعیت سلامت</p>
                    <p className="mt-1 font-semibold">
                        {asset.condition === 'good'
                            ? 'سالم'
                            : asset.condition === 'damaged'
                              ? 'آسیب‌دیده'
                              : asset.condition === 'maintenance'
                                ? 'نیازمند تعمیر'
                                : 'کارکرده'}
                    </p>
                </div>
            </div>
            {canManage && asset.status !== 'retired' && (
                <div className="mt-3 flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setExpanded((value) => !value)}
                    >
                        {expanded ? 'بستن مدیریت' : 'ویرایش و وضعیت'}
                    </Button>
                </div>
            )}
            {expanded && canManage && (
                <div className="mt-4 grid gap-5 border-t pt-4 xl:grid-cols-2">
                    <form
                        onSubmit={submitEdit}
                        className="grid gap-3 sm:grid-cols-2"
                    >
                        <h4 className="font-semibold sm:col-span-2">
                            ویرایش مشخصات و نرخ
                        </h4>
                        <Field
                            label="نام کالا"
                            htmlFor={`rental-asset-name-${asset.id}`}
                            error={edit.errors.name}
                        >
                            <Input
                                id={`rental-asset-name-${asset.id}`}
                                value={edit.data.name}
                                onChange={(event) =>
                                    edit.setData('name', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="دسته‌بندی"
                            htmlFor={`rental-asset-category-${asset.id}`}
                            error={edit.errors.category}
                        >
                            <Input
                                id={`rental-asset-category-${asset.id}`}
                                value={edit.data.category}
                                onChange={(event) =>
                                    edit.setData('category', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="نرخ روزانه"
                            htmlFor={`rental-asset-rate-${asset.id}`}
                            error={edit.errors.daily_rate}
                        >
                            <Input
                                id={`rental-asset-rate-${asset.id}`}
                                inputMode="decimal"
                                dir="ltr"
                                value={edit.data.daily_rate}
                                onChange={(event) =>
                                    edit.setData(
                                        'daily_rate',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="سپرده"
                            htmlFor={`rental-asset-deposit-${asset.id}`}
                            error={edit.errors.security_deposit_amount}
                        >
                            <Input
                                id={`rental-asset-deposit-${asset.id}`}
                                inputMode="decimal"
                                dir="ltr"
                                value={edit.data.security_deposit_amount}
                                onChange={(event) =>
                                    edit.setData(
                                        'security_deposit_amount',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="هزینه تأخیر روزانه"
                            htmlFor={`rental-asset-late-${asset.id}`}
                            error={edit.errors.late_fee_per_day}
                        >
                            <Input
                                id={`rental-asset-late-${asset.id}`}
                                inputMode="decimal"
                                dir="ltr"
                                value={edit.data.late_fee_per_day}
                                onChange={(event) =>
                                    edit.setData(
                                        'late_fee_per_day',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="محل نگهداری"
                            htmlFor={`rental-asset-location-${asset.id}`}
                        >
                            <Input
                                id={`rental-asset-location-${asset.id}`}
                                value={edit.data.location}
                                onChange={(event) =>
                                    edit.setData('location', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="سریال"
                            htmlFor={`rental-asset-serial-${asset.id}`}
                        >
                            <Input
                                id={`rental-asset-serial-${asset.id}`}
                                value={edit.data.serial_number}
                                onChange={(event) =>
                                    edit.setData(
                                        'serial_number',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="یادداشت"
                            htmlFor={`rental-asset-notes-${asset.id}`}
                        >
                            <Input
                                id={`rental-asset-notes-${asset.id}`}
                                value={edit.data.notes}
                                onChange={(event) =>
                                    edit.setData('notes', event.target.value)
                                }
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Button
                                size="sm"
                                type="submit"
                                disabled={edit.processing}
                            >
                                ذخیره تغییرات
                            </Button>
                        </div>
                    </form>
                    <form
                        onSubmit={submitTransition}
                        className="space-y-3 rounded-xl bg-muted/30 p-3"
                    >
                        <h4 className="font-semibold">تغییر وضعیت دارایی</h4>
                        <Field
                            label="وضعیت بعدی"
                            htmlFor={`rental-asset-status-${asset.id}`}
                            error={transition.errors.status}
                        >
                            <select
                                id={`rental-asset-status-${asset.id}`}
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={transition.data.status}
                                onChange={(event) =>
                                    transition.setData(
                                        'status',
                                        event.target.value as
                                            | 'available'
                                            | 'maintenance'
                                            | 'retired',
                                    )
                                }
                            >
                                <option value="maintenance">
                                    در تعمیر / توقف
                                </option>
                                <option value="available">آماده اجاره</option>
                                <option value="retired">خارج از چرخه</option>
                            </select>
                        </Field>
                        <Field
                            label="علت تغییر"
                            htmlFor={`rental-asset-reason-${asset.id}`}
                            error={transition.errors.reason}
                        >
                            <Input
                                id={`rental-asset-reason-${asset.id}`}
                                value={transition.data.reason}
                                onChange={(event) =>
                                    transition.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                maxLength={500}
                                required
                            />
                        </Field>
                        <Button
                            size="sm"
                            type="submit"
                            variant="outline"
                            disabled={transition.processing}
                        >
                            ثبت وضعیت
                        </Button>
                    </form>
                </div>
            )}
        </article>
    );
}

function BookingCard({
    booking,
    branchBase,
    accounts,
    canManage,
}: {
    booking: RentalBooking;
    branchBase: string;
    accounts: FinancialAccount[];
    canManage: boolean;
}) {
    const cancel = useForm({
        reason: 'درخواست مشتری',
        idempotency_key: makeIdempotencyKey('rental.booking.cancel'),
    });
    const handover = useForm({
        handover_condition: 'good',
        handover_notes: '',
        deposit_financial_account_id: '',
        idempotency_key: makeIdempotencyKey('rental.booking.handover'),
    });
    const depositRequired = Number(booking.deposit) > 0;
    const accountAvailable = accounts.some(
        (account) => account.currency === booking.currency,
    );

    function submitCancel(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        cancel.post(`${branchBase}/bookings/${booking.id}/cancel`, {
            preserveScroll: true,
            onSuccess: () =>
                cancel.setData(
                    'idempotency_key',
                    makeIdempotencyKey('rental.booking.cancel'),
                ),
        });
    }

    function submitHandover(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        handover.post(`${branchBase}/bookings/${booking.id}/handover`, {
            preserveScroll: true,
            onSuccess: () =>
                handover.setData(
                    'idempotency_key',
                    makeIdempotencyKey('rental.booking.handover'),
                ),
        });
    }

    return (
        <article className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{booking.customerName}</h3>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {booking.assetName ?? 'کالای اجاره‌ای'} ·{' '}
                        <span dir="ltr">{booking.assetCode}</span>
                    </p>
                </div>
                <StatusBadge
                    variant={
                        booking.status === 'cancelled'
                            ? 'destructive'
                            : booking.status === 'converted'
                              ? 'default'
                              : 'secondary'
                    }
                >
                    {bookingStatusLabel(booking.status)}
                </StatusBadge>
            </div>
            <div className="mt-3 grid grid-cols-2 gap-3 rounded-xl bg-muted/40 p-3 text-sm sm:grid-cols-3">
                <div>
                    <p className="text-xs text-muted-foreground">شروع</p>
                    <p className="mt-1 font-semibold" dir="ltr">
                        {booking.startDate}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        بازگشت برنامه‌ریزی‌شده
                    </p>
                    <p className="mt-1 font-semibold" dir="ltr">
                        {booking.expectedReturnDate}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">نرخ روزانه</p>
                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(
                            booking.dailyRate,
                            booking.currency,
                        )}
                    </p>
                </div>
            </div>
            {canManage && booking.status === 'confirmed' && (
                <div className="mt-4 grid gap-4 lg:grid-cols-2">
                    <form
                        onSubmit={submitHandover}
                        className="space-y-3 rounded-xl border p-3"
                    >
                        <h4 className="font-semibold">
                            تحویل کالا و شروع قرارداد
                        </h4>
                        <Field
                            label="وضعیت هنگام تحویل"
                            htmlFor={`handover-condition-${booking.id}`}
                        >
                            <select
                                id={`handover-condition-${booking.id}`}
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={handover.data.handover_condition}
                                onChange={(event) =>
                                    handover.setData(
                                        'handover_condition',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="good">سالم</option>
                                <option value="fair">کارکرده</option>
                                <option value="damaged">آسیب‌دیده</option>
                            </select>
                        </Field>
                        {depositRequired && (
                            <Field
                                label="حساب دریافت سپرده"
                                htmlFor={`handover-account-${booking.id}`}
                                error={
                                    handover.errors.deposit_financial_account_id
                                }
                            >
                                <select
                                    id={`handover-account-${booking.id}`}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={
                                        handover.data
                                            .deposit_financial_account_id
                                    }
                                    onChange={(event) =>
                                        handover.setData(
                                            'deposit_financial_account_id',
                                            event.target.value,
                                        )
                                    }
                                    required
                                >
                                    <option value="">انتخاب حساب مالی</option>
                                    {accounts
                                        .filter(
                                            (account) =>
                                                account.currency ===
                                                booking.currency,
                                        )
                                        .map((account) => (
                                            <option
                                                key={account.id}
                                                value={account.id}
                                            >
                                                {account.name}
                                            </option>
                                        ))}
                                </select>
                            </Field>
                        )}
                        <Field
                            label="یادداشت تحویل"
                            htmlFor={`handover-notes-${booking.id}`}
                        >
                            <Input
                                id={`handover-notes-${booking.id}`}
                                value={handover.data.handover_notes}
                                onChange={(event) =>
                                    handover.setData(
                                        'handover_notes',
                                        event.target.value,
                                    )
                                }
                                maxLength={2000}
                            />
                        </Field>
                        <Button
                            size="sm"
                            type="submit"
                            disabled={
                                handover.processing ||
                                (depositRequired && !accountAvailable)
                            }
                        >
                            ثبت تحویل و قرارداد
                        </Button>
                        {depositRequired && !accountAvailable && (
                            <p className="text-xs text-destructive">
                                حساب مالی هم‌ارز در این شعبه در دسترس نیست.
                            </p>
                        )}
                        <ErrorText
                            message={formErrorMessage(
                                handover.errors,
                                'booking',
                            )}
                        />
                    </form>
                    <form
                        onSubmit={submitCancel}
                        className="space-y-3 rounded-xl border p-3"
                    >
                        <h4 className="font-semibold">لغو رزرو</h4>
                        <Field
                            label="دلیل لغو"
                            htmlFor={`cancel-reason-${booking.id}`}
                            error={cancel.errors.reason}
                        >
                            <Input
                                id={`cancel-reason-${booking.id}`}
                                value={cancel.data.reason}
                                onChange={(event) =>
                                    cancel.setData('reason', event.target.value)
                                }
                                maxLength={500}
                                required
                            />
                        </Field>
                        <Button
                            size="sm"
                            type="submit"
                            variant="outline"
                            disabled={cancel.processing}
                        >
                            لغو رزرو
                        </Button>
                    </form>
                </div>
            )}
        </article>
    );
}

function ContractCard({
    contract,
    branchBase,
    accounts,
    canManage,
    canManageFinance,
}: {
    contract: RentalContract;
    branchBase: string;
    accounts: FinancialAccount[];
    canManage: boolean;
    canManageFinance: boolean;
}) {
    const [expanded, setExpanded] = useState(false);
    const today = localDate();
    const returned = contract.status === 'returned';
    const lateAndDamageAmount = sumDecimalAmounts([
        contract.lateFeeAmount,
        contract.damageFeeAmount,
    ]);
    const returnForm = useForm({
        actual_return_date: today,
        return_condition: 'good',
        return_notes: '',
        damage_fee_amount: '0',
        damage_reason: '',
        idempotency_key: makeIdempotencyKey('rental.contract.return'),
    });
    const refundForm = useForm({
        amount: contract.depositRefundable,
        financial_account_id: '',
        note: '',
        idempotency_key: makeIdempotencyKey('rental.contract.refund'),
    });
    const paymentForm = useForm({
        amount: contract.outstandingAmount,
        financial_account_id: '',
        note: '',
        idempotency_key: makeIdempotencyKey('rental.contract.payment'),
    });
    const matchingAccounts = accounts.filter(
        (account) => account.currency === contract.currency,
    );

    function submitReturn(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        returnForm.post(`${branchBase}/contracts/${contract.id}/return`, {
            preserveScroll: true,
            onSuccess: () =>
                returnForm.setData(
                    'idempotency_key',
                    makeIdempotencyKey('rental.contract.return'),
                ),
        });
    }

    function submitRefund(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        refundForm.post(
            `${branchBase}/contracts/${contract.id}/deposit-refunds`,
            {
                preserveScroll: true,
                onSuccess: () =>
                    refundForm.setData(
                        'idempotency_key',
                        makeIdempotencyKey('rental.contract.refund'),
                    ),
            },
        );
    }

    function submitPayment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        paymentForm.post(`${branchBase}/contracts/${contract.id}/payments`, {
            preserveScroll: true,
            onSuccess: () =>
                paymentForm.setData(
                    'idempotency_key',
                    makeIdempotencyKey('rental.contract.payment'),
                ),
        });
    }

    return (
        <article className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{contract.customerName}</h3>
                    <p className="mt-1 text-xs text-muted-foreground" dir="ltr">
                        {contract.contractNumber} · {contract.assetCode}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {contract.assetName}
                    </p>
                </div>
                <StatusBadge variant={returned ? 'default' : 'secondary'}>
                    {contractStatusLabel(contract.status)}
                </StatusBadge>
            </div>
            <div className="mt-4 grid grid-cols-2 gap-3 rounded-xl bg-muted/40 p-3 text-sm md:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">
                        سپرده دریافتی
                    </p>
                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(
                            contract.depositReceived,
                            contract.currency,
                        )}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">هزینه اجاره</p>
                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(
                            contract.rentAmount,
                            contract.currency,
                        )}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        جریمه و خسارت
                    </p>
                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                        {lateAndDamageAmount === null
                            ? '—'
                            : formatCurrencyAmount(
                                  lateAndDamageAmount,
                                  contract.currency,
                              )}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">مانده</p>
                    <p className="mt-1 font-bold tabular-nums" dir="ltr">
                        {formatCurrencyAmount(
                            contract.outstandingAmount,
                            contract.currency,
                        )}
                    </p>
                </div>
            </div>
            {canManage && (
                <div className="mt-4 flex flex-wrap gap-2">
                    {!returned && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setExpanded((value) => !value)}
                        >
                            ثبت بازگشت کالا
                        </Button>
                    )}
                    {returned && Number(contract.depositRefundable) > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setExpanded((value) => !value)}
                        >
                            استرداد سپرده
                        </Button>
                    )}
                    {returned && Number(contract.outstandingAmount) > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setExpanded((value) => !value)}
                        >
                            دریافت مانده
                        </Button>
                    )}
                </div>
            )}
            {expanded && canManage && (
                <div className="mt-4 grid gap-4 border-t pt-4 lg:grid-cols-2">
                    {!returned && (
                        <form
                            onSubmit={submitReturn}
                            className="space-y-3 rounded-xl bg-muted/30 p-3"
                        >
                            <h4 className="font-semibold">
                                ثبت بازگشت و تسویه اولیه
                            </h4>
                            <Field
                                label="تاریخ واقعی بازگشت"
                                htmlFor={`return-date-${contract.id}`}
                                error={returnForm.errors.actual_return_date}
                            >
                                <Input
                                    id={`return-date-${contract.id}`}
                                    type="date"
                                    dir="ltr"
                                    value={returnForm.data.actual_return_date}
                                    onChange={(event) =>
                                        returnForm.setData(
                                            'actual_return_date',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                label="وضعیت کالا هنگام بازگشت"
                                htmlFor={`return-condition-${contract.id}`}
                            >
                                <select
                                    id={`return-condition-${contract.id}`}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={returnForm.data.return_condition}
                                    onChange={(event) =>
                                        returnForm.setData(
                                            'return_condition',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="good">
                                        سالم و آماده اجاره
                                    </option>
                                    <option value="damaged">آسیب‌دیده</option>
                                    <option value="maintenance">
                                        نیازمند تعمیر
                                    </option>
                                </select>
                            </Field>
                            <Field
                                label="هزینه خسارت"
                                htmlFor={`damage-amount-${contract.id}`}
                                error={returnForm.errors.damage_fee_amount}
                            >
                                <Input
                                    id={`damage-amount-${contract.id}`}
                                    inputMode="decimal"
                                    dir="ltr"
                                    value={returnForm.data.damage_fee_amount}
                                    onChange={(event) =>
                                        returnForm.setData(
                                            'damage_fee_amount',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="شرح خسارت (در صورت وجود هزینه)"
                                htmlFor={`damage-reason-${contract.id}`}
                                error={returnForm.errors.damage_reason}
                            >
                                <Input
                                    id={`damage-reason-${contract.id}`}
                                    value={returnForm.data.damage_reason}
                                    onChange={(event) =>
                                        returnForm.setData(
                                            'damage_reason',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={500}
                                />
                            </Field>
                            <Field
                                label="یادداشت بازگشت"
                                htmlFor={`return-notes-${contract.id}`}
                            >
                                <Input
                                    id={`return-notes-${contract.id}`}
                                    value={returnForm.data.return_notes}
                                    onChange={(event) =>
                                        returnForm.setData(
                                            'return_notes',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={2000}
                                />
                            </Field>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={
                                    returnForm.processing || !canManageFinance
                                }
                            >
                                ثبت بازگشت و سند مالی
                            </Button>
                            {!canManageFinance && (
                                <p className="text-xs text-destructive">
                                    برای ثبت سند تسویه، مجوز مدیریت مالی لازم
                                    است.
                                </p>
                            )}
                            <ErrorText
                                message={formErrorMessage(
                                    returnForm.errors,
                                    'contract',
                                )}
                            />
                        </form>
                    )}
                    {returned && Number(contract.depositRefundable) > 0 && (
                        <form
                            onSubmit={submitRefund}
                            className="space-y-3 rounded-xl bg-muted/30 p-3"
                        >
                            <h4 className="font-semibold">
                                استرداد سپرده با سند مالی
                            </h4>
                            <p className="text-sm text-muted-foreground">
                                مانده قابل استرداد:{' '}
                                {formatCurrencyAmount(
                                    contract.depositRefundable,
                                    contract.currency,
                                )}
                            </p>
                            <Field
                                label="مبلغ استرداد"
                                htmlFor={`refund-amount-${contract.id}`}
                                error={refundForm.errors.amount}
                            >
                                <Input
                                    id={`refund-amount-${contract.id}`}
                                    inputMode="decimal"
                                    dir="ltr"
                                    value={refundForm.data.amount}
                                    onChange={(event) =>
                                        refundForm.setData(
                                            'amount',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="حساب پرداخت"
                                htmlFor={`refund-account-${contract.id}`}
                                error={refundForm.errors.financial_account_id}
                            >
                                <select
                                    id={`refund-account-${contract.id}`}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={refundForm.data.financial_account_id}
                                    onChange={(event) =>
                                        refundForm.setData(
                                            'financial_account_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب حساب مالی</option>
                                    {matchingAccounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={
                                    refundForm.processing ||
                                    !canManageFinance ||
                                    matchingAccounts.length === 0
                                }
                            >
                                ثبت استرداد
                            </Button>
                        </form>
                    )}
                    {returned && Number(contract.outstandingAmount) > 0 && (
                        <form
                            onSubmit={submitPayment}
                            className="space-y-3 rounded-xl bg-muted/30 p-3"
                        >
                            <h4 className="font-semibold">
                                دریافت مانده و تسویه دریافتنی
                            </h4>
                            <p className="text-sm text-muted-foreground">
                                مانده دریافتنی:{' '}
                                {formatCurrencyAmount(
                                    contract.outstandingAmount,
                                    contract.currency,
                                )}
                            </p>
                            <Field
                                label="مبلغ دریافت"
                                htmlFor={`payment-amount-${contract.id}`}
                                error={paymentForm.errors.amount}
                            >
                                <Input
                                    id={`payment-amount-${contract.id}`}
                                    inputMode="decimal"
                                    dir="ltr"
                                    value={paymentForm.data.amount}
                                    onChange={(event) =>
                                        paymentForm.setData(
                                            'amount',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="حساب دریافت"
                                htmlFor={`payment-account-${contract.id}`}
                                error={paymentForm.errors.financial_account_id}
                            >
                                <select
                                    id={`payment-account-${contract.id}`}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={
                                        paymentForm.data.financial_account_id
                                    }
                                    onChange={(event) =>
                                        paymentForm.setData(
                                            'financial_account_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب حساب مالی</option>
                                    {matchingAccounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={
                                    paymentForm.processing ||
                                    !canManageFinance ||
                                    matchingAccounts.length === 0
                                }
                            >
                                ثبت دریافت
                            </Button>
                        </form>
                    )}
                </div>
            )}
        </article>
    );
}

export default function RentalWorkspacePage(props: Props) {
    const {
        workspace,
        branch,
        currency,
        pageMode,
        canManage,
        canManageFinance,
        assets,
        bookings,
        contracts,
        financialAccounts,
        summary,
    } = props;
    const branchBase = `/workspaces/${workspace.id}/branches/${branch.id}/rental`;
    const assetForm = useForm({
        asset_code: '',
        name: '',
        category: '',
        serial_number: '',
        daily_rate: '',
        late_fee_per_day: '0',
        security_deposit_amount: '0',
        location: '',
        notes: '',
    });
    const bookingForm = useForm({
        rental_asset_id: '',
        customer_party_id: '',
        customer_name: '',
        customer_phone: '',
        customer_email: '',
        start_date: localDate(),
        expected_return_date: localDate(1),
        notes: '',
        idempotency_key: makeIdempotencyKey('rental.booking'),
    });
    const [showAssetForm, setShowAssetForm] = useState(false);

    const tabs: {
        key: PageMode;
        label: string;
        href: string;
        icon: ReactNode;
    }[] = [
        {
            key: 'overview',
            label: 'نمای کلی',
            href: branchBase,
            icon: <Box className="size-4" />,
        },
        {
            key: 'assets',
            label: 'دارایی‌ها',
            href: `${branchBase}/assets`,
            icon: <Package className="size-4" />,
        },
        {
            key: 'bookings',
            label: 'رزروها',
            href: `${branchBase}/bookings`,
            icon: <CalendarDays className="size-4" />,
        },
        {
            key: 'contracts',
            label: 'قراردادها',
            href: `${branchBase}/contracts`,
            icon: <ClipboardList className="size-4" />,
        },
    ];

    const visibleAssets = useMemo(
        () => (pageMode === 'assets' ? assets : assets.slice(0, 4)),
        [assets, pageMode],
    );
    const visibleBookings = useMemo(
        () => (pageMode === 'bookings' ? bookings : bookings.slice(0, 4)),
        [bookings, pageMode],
    );
    const visibleContracts = useMemo(
        () => (pageMode === 'contracts' ? contracts : contracts.slice(0, 4)),
        [contracts, pageMode],
    );

    function submitAsset(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        assetForm.post(`${branchBase}/assets`, {
            preserveScroll: true,
            onSuccess: () => {
                assetForm.reset();
                setShowAssetForm(false);
            },
        });
    }

    function submitBooking(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bookingForm.post(`${branchBase}/bookings`, {
            preserveScroll: true,
            onSuccess: () => {
                bookingForm.reset();
                bookingForm.setData('start_date', localDate());
                bookingForm.setData('expected_return_date', localDate(1));
                bookingForm.setData(
                    'idempotency_key',
                    makeIdempotencyKey('rental.booking'),
                );
            },
        });
    }

    const assetsSection = (
        <section className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-lg font-bold">دارایی‌های قابل اجاره</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        هر دارایی فیزیکی جداگانه ثبت می‌شود و نرخ و سپرده هر رزرو
                        از مشخصات زمان ثبت snapshot می‌گیرد.
                    </p>
                </div>
                {canManage && (
                    <Button
                        onClick={() => setShowAssetForm((value) => !value)}
                        size="sm"
                    >
                        <Plus className="ml-1 size-4" />
                        ثبت دارایی
                    </Button>
                )}
            </div>
            {showAssetForm && canManage && (
                <form
                    onSubmit={submitAsset}
                    className="grid gap-3 rounded-2xl border bg-card p-4 md:grid-cols-2 xl:grid-cols-3"
                >
                    <h3 className="font-semibold md:col-span-2 xl:col-span-3">
                        دارایی جدید
                    </h3>
                    <Field
                        label="کد دارایی"
                        htmlFor="rental-asset-code"
                        error={assetForm.errors.asset_code}
                    >
                        <Input
                            id="rental-asset-code"
                            value={assetForm.data.asset_code}
                            onChange={(event) =>
                                assetForm.setData(
                                    'asset_code',
                                    event.target.value.toUpperCase(),
                                )
                            }
                            maxLength={64}
                            required
                            dir="ltr"
                        />
                    </Field>
                    <Field
                        label="نام کالا"
                        htmlFor="rental-asset-name-new"
                        error={assetForm.errors.name}
                    >
                        <Input
                            id="rental-asset-name-new"
                            value={assetForm.data.name}
                            onChange={(event) =>
                                assetForm.setData('name', event.target.value)
                            }
                            maxLength={160}
                            required
                        />
                    </Field>
                    <Field
                        label="دسته‌بندی"
                        htmlFor="rental-asset-category-new"
                        error={assetForm.errors.category}
                    >
                        <Input
                            id="rental-asset-category-new"
                            value={assetForm.data.category}
                            onChange={(event) =>
                                assetForm.setData(
                                    'category',
                                    event.target.value,
                                )
                            }
                            maxLength={100}
                            required
                        />
                    </Field>
                    <Field
                        label="شماره سریال"
                        htmlFor="rental-asset-serial-new"
                        error={assetForm.errors.serial_number}
                    >
                        <Input
                            id="rental-asset-serial-new"
                            value={assetForm.data.serial_number}
                            onChange={(event) =>
                                assetForm.setData(
                                    'serial_number',
                                    event.target.value,
                                )
                            }
                            maxLength={120}
                        />
                    </Field>
                    <Field
                        label="نرخ روزانه"
                        htmlFor="rental-asset-rate-new"
                        error={assetForm.errors.daily_rate}
                    >
                        <Input
                            id="rental-asset-rate-new"
                            inputMode="decimal"
                            dir="ltr"
                            value={assetForm.data.daily_rate}
                            onChange={(event) =>
                                assetForm.setData(
                                    'daily_rate',
                                    event.target.value,
                                )
                            }
                            required
                        />
                    </Field>
                    <Field
                        label="سپرده تضمین"
                        htmlFor="rental-asset-deposit-new"
                        error={assetForm.errors.security_deposit_amount}
                    >
                        <Input
                            id="rental-asset-deposit-new"
                            inputMode="decimal"
                            dir="ltr"
                            value={assetForm.data.security_deposit_amount}
                            onChange={(event) =>
                                assetForm.setData(
                                    'security_deposit_amount',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="جریمه تأخیر روزانه"
                        htmlFor="rental-asset-late-new"
                        error={assetForm.errors.late_fee_per_day}
                    >
                        <Input
                            id="rental-asset-late-new"
                            inputMode="decimal"
                            dir="ltr"
                            value={assetForm.data.late_fee_per_day}
                            onChange={(event) =>
                                assetForm.setData(
                                    'late_fee_per_day',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="محل نگهداری"
                        htmlFor="rental-asset-location-new"
                    >
                        <Input
                            id="rental-asset-location-new"
                            value={assetForm.data.location}
                            onChange={(event) =>
                                assetForm.setData(
                                    'location',
                                    event.target.value,
                                )
                            }
                            maxLength={160}
                        />
                    </Field>
                    <Field label="یادداشت" htmlFor="rental-asset-notes-new">
                        <Input
                            id="rental-asset-notes-new"
                            value={assetForm.data.notes}
                            onChange={(event) =>
                                assetForm.setData('notes', event.target.value)
                            }
                            maxLength={2000}
                        />
                    </Field>
                    <div className="flex flex-wrap items-end gap-2 md:col-span-2 xl:col-span-3">
                        <Button type="submit" disabled={assetForm.processing}>
                            ثبت دارایی
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => setShowAssetForm(false)}
                        >
                            انصراف
                        </Button>
                    </div>
                </form>
            )}
            {visibleAssets.length === 0 ? (
                <EmptyState
                    title="هنوز دارایی اجاره‌ای ثبت نشده است."
                    detail="اولین کالا را با نرخ روزانه و سپرده موردنیاز تعریف کنید."
                />
            ) : (
                <div className="grid gap-3 xl:grid-cols-2">
                    {visibleAssets.map((asset) => (
                        <AssetCard
                            key={asset.id}
                            asset={asset}
                            branchBase={branchBase}
                            canManage={canManage}
                            currency={currency}
                        />
                    ))}
                </div>
            )}
            {pageMode !== 'assets' && assets.length > visibleAssets.length && (
                <Link
                    className="inline-flex text-sm font-semibold text-primary hover:underline"
                    href={`${branchBase}/assets`}
                >
                    مشاهده همه دارایی‌ها
                </Link>
            )}
        </section>
    );

    const bookingsSection = (
        <section className="space-y-4">
            <div>
                <h2 className="text-lg font-bold">رزرو و برنامه تحویل</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    بازه رزرو نیمه‌باز است؛ رزروهای هم‌پوشان برای یک دارایی رد
                    می‌شوند.
                </p>
            </div>
            {canManage && (
                <form
                    onSubmit={submitBooking}
                    className="grid gap-3 rounded-2xl border bg-card p-4 md:grid-cols-2 xl:grid-cols-3"
                >
                    <h3 className="font-semibold md:col-span-2 xl:col-span-3">
                        ثبت رزرو جدید
                    </h3>
                    <Field
                        label="کالای قابل رزرو"
                        htmlFor="rental-booking-asset"
                        error={bookingForm.errors.rental_asset_id}
                    >
                        <select
                            id="rental-booking-asset"
                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                            value={bookingForm.data.rental_asset_id}
                            onChange={(event) =>
                                bookingForm.setData(
                                    'rental_asset_id',
                                    event.target.value,
                                )
                            }
                            required
                        >
                            <option value="">انتخاب دارایی</option>
                            {assets
                                .filter((asset) =>
                                    ['available', 'rented'].includes(
                                        asset.status,
                                    ),
                                )
                                .map((asset) => (
                                    <option key={asset.id} value={asset.id}>
                                        {asset.assetCode} · {asset.name}
                                    </option>
                                ))}
                        </select>
                    </Field>
                    <Field
                        label="نام مشتری"
                        htmlFor="rental-booking-customer"
                        error={bookingForm.errors.customer_name}
                    >
                        <Input
                            id="rental-booking-customer"
                            value={bookingForm.data.customer_name}
                            onChange={(event) =>
                                bookingForm.setData(
                                    'customer_name',
                                    event.target.value,
                                )
                            }
                            maxLength={180}
                            required
                        />
                    </Field>
                    <Field
                        label="تلفن مشتری"
                        htmlFor="rental-booking-phone"
                        error={bookingForm.errors.customer_phone}
                    >
                        <Input
                            id="rental-booking-phone"
                            value={bookingForm.data.customer_phone}
                            onChange={(event) =>
                                bookingForm.setData(
                                    'customer_phone',
                                    event.target.value,
                                )
                            }
                            maxLength={40}
                            dir="ltr"
                        />
                    </Field>
                    <Field
                        label="ایمیل مشتری"
                        htmlFor="rental-booking-email"
                        error={bookingForm.errors.customer_email}
                    >
                        <Input
                            id="rental-booking-email"
                            type="email"
                            value={bookingForm.data.customer_email}
                            onChange={(event) =>
                                bookingForm.setData(
                                    'customer_email',
                                    event.target.value,
                                )
                            }
                            maxLength={190}
                            dir="ltr"
                        />
                    </Field>
                    <Field
                        label="تاریخ شروع"
                        htmlFor="rental-booking-start"
                        error={bookingForm.errors.start_date}
                    >
                        <Input
                            id="rental-booking-start"
                            type="date"
                            dir="ltr"
                            value={bookingForm.data.start_date}
                            onChange={(event) =>
                                bookingForm.setData(
                                    'start_date',
                                    event.target.value,
                                )
                            }
                            required
                        />
                    </Field>
                    <Field
                        label="تاریخ بازگشت برنامه‌ریزی‌شده"
                        htmlFor="rental-booking-end"
                        error={bookingForm.errors.expected_return_date}
                    >
                        <Input
                            id="rental-booking-end"
                            type="date"
                            dir="ltr"
                            value={bookingForm.data.expected_return_date}
                            onChange={(event) =>
                                bookingForm.setData(
                                    'expected_return_date',
                                    event.target.value,
                                )
                            }
                            required
                        />
                    </Field>
                    <Field label="یادداشت رزرو" htmlFor="rental-booking-notes">
                        <Input
                            id="rental-booking-notes"
                            value={bookingForm.data.notes}
                            onChange={(event) =>
                                bookingForm.setData('notes', event.target.value)
                            }
                            maxLength={2000}
                        />
                    </Field>
                    <div className="flex items-end md:col-span-2 xl:col-span-3">
                        <Button
                            type="submit"
                            disabled={
                                bookingForm.processing || assets.length === 0
                            }
                        >
                            ثبت رزرو
                        </Button>
                    </div>
                </form>
            )}
            {visibleBookings.length === 0 ? (
                <EmptyState
                    title="رزروی ثبت نشده است."
                    detail="پس از تعریف دارایی، بازه اجاره مشتری را رزرو کنید."
                />
            ) : (
                <div className="grid gap-3 xl:grid-cols-2">
                    {visibleBookings.map((booking) => (
                        <BookingCard
                            key={booking.id}
                            booking={booking}
                            branchBase={branchBase}
                            accounts={financialAccounts}
                            canManage={canManage}
                        />
                    ))}
                </div>
            )}
            {pageMode !== 'bookings' &&
                bookings.length > visibleBookings.length && (
                    <Link
                        className="inline-flex text-sm font-semibold text-primary hover:underline"
                        href={`${branchBase}/bookings`}
                    >
                        مشاهده همه رزروها
                    </Link>
                )}
        </section>
    );

    const contractsSection = (
        <section className="space-y-4">
            <div>
                <h2 className="text-lg font-bold">قراردادهای اجاره</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    سپرده مشتری بدهی است؛ درآمد اجاره، دیرکرد و خسارت هنگام ثبت
                    بازگشت در دفترکل ثبت می‌شوند.
                </p>
            </div>
            {visibleContracts.length === 0 ? (
                <EmptyState
                    title="قراردادی ثبت نشده است."
                    detail="پس از تأیید رزرو و تحویل کالا، قرارداد در این بخش نمایش داده می‌شود."
                />
            ) : (
                <div className="grid gap-3 xl:grid-cols-2">
                    {visibleContracts.map((contract) => (
                        <ContractCard
                            key={contract.id}
                            contract={contract}
                            branchBase={branchBase}
                            accounts={financialAccounts}
                            canManage={canManage}
                            canManageFinance={canManageFinance}
                        />
                    ))}
                </div>
            )}
            {pageMode !== 'contracts' &&
                contracts.length > visibleContracts.length && (
                    <Link
                        className="inline-flex text-sm font-semibold text-primary hover:underline"
                        href={`${branchBase}/contracts`}
                    >
                        مشاهده همه قراردادها
                    </Link>
                )}
        </section>
    );

    return (
        <div dir="rtl" className="min-h-full space-y-6 p-4 md:p-6">
            <Head title={`اجاره کالا | ${workspace.name}`} />
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <div className="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                        <Package className="size-6" />
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            {workspace.name} · {branch.name}
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight">
                            مرکز اجاره کالا
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            مدیریت دارایی، رزرو، تحویل، بازگشت و تسویه مالی
                        </p>
                    </div>
                </div>
                <Link
                    href={`/workspaces/${workspace.id}/branches`}
                    className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-muted"
                >
                    <ArrowLeft className="size-4" />
                    بازگشت به شعب
                </Link>
            </header>

            <nav
                aria-label="بخش‌های اجاره کالا"
                className="flex flex-wrap gap-2 rounded-2xl border bg-card p-2"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.key}
                        href={tab.href}
                        aria-current={pageMode === tab.key ? 'page' : undefined}
                        className={`inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm transition ${pageMode === tab.key ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                    >
                        {tab.icon}
                        {tab.label}
                    </Link>
                ))}
            </nav>

            {(pageMode === 'overview' || pageMode === 'assets') && (
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <Metric
                        title="کل دارایی‌ها"
                        value={summary.assets}
                        icon={<Package className="size-4" />}
                    />
                    <Metric
                        title="آماده اجاره"
                        value={summary.availableAssets}
                        icon={<Box className="size-4" />}
                    />
                    <Metric
                        title="رزروهای تأییدشده"
                        value={summary.confirmedBookings}
                        icon={<CalendarDays className="size-4" />}
                    />
                    <Metric
                        title="قراردادهای فعال"
                        value={summary.activeContracts}
                        icon={<ClipboardList className="size-4" />}
                    />
                    <Metric
                        title="قراردادهای سررسیدگذشته"
                        value={summary.overdueContracts}
                        icon={<Wrench className="size-4" />}
                        danger={summary.overdueContracts > 0}
                    />
                </div>
            )}

            {pageMode === 'overview' && (
                <div className="grid gap-3 md:grid-cols-2">
                    <div className="rounded-2xl border bg-card p-4">
                        <p className="text-sm text-muted-foreground">
                            مانده دریافتنی قراردادهای اجاره
                        </p>
                        <p
                            className="mt-2 text-2xl font-bold tabular-nums"
                            dir="ltr"
                        >
                            {formatCurrencyAmount(
                                summary.outstandingAmount,
                                currency,
                            )}
                        </p>
                    </div>
                    <div className="rounded-2xl border bg-card p-4">
                        <div className="flex items-center gap-2 font-semibold">
                            <CreditCard className="size-4 text-muted-foreground" />
                            کنترل مالی
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {canManageFinance
                                ? 'دسترسی ثبت دریافت سپرده، سند درآمد، استرداد و دریافت مانده فعال است.'
                                : 'برای ثبت اسناد سپرده و تسویه، مجوز مدیریت مالی لازم است.'}
                        </p>
                    </div>
                </div>
            )}

            {(pageMode === 'overview' || pageMode === 'assets') &&
                assetsSection}
            {(pageMode === 'overview' || pageMode === 'bookings') &&
                bookingsSection}
            {(pageMode === 'overview' || pageMode === 'contracts') &&
                contractsSection}

            <footer className="rounded-2xl border border-dashed p-4 text-xs leading-6 text-muted-foreground">
                مبالغ و شرایط هر رزرو هنگام ثبت snapshot می‌شوند. موجودی اجاره‌ای
                از موجودی فروش جداست. تعطیلی یا تعمیر دارایی در حضور
                رزرو/قرارداد فعال رد می‌شود و همه تغییرات در تاریخچه ثبت می‌شوند.
            </footer>
        </div>
    );
}

function Metric({
    title,
    value,
    icon,
    danger = false,
}: {
    title: string;
    value: number;
    icon: ReactNode;
    danger?: boolean;
}) {
    return (
        <div className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                <span>{title}</span>
                <span>{icon}</span>
            </div>
            <p
                className={`mt-3 text-2xl font-bold tabular-nums ${danger ? 'text-destructive' : ''}`}
            >
                {value.toLocaleString('fa-IR')}
            </p>
        </div>
    );
}

function EmptyState({ title, detail }: { title: string; detail: string }) {
    return (
        <div className="rounded-2xl border border-dashed bg-muted/20 p-8 text-center">
            <Package className="mx-auto size-8 text-muted-foreground" />
            <h3 className="mt-3 font-semibold">{title}</h3>
            <p className="mt-1 text-sm text-muted-foreground">{detail}</p>
        </div>
    );
}
