import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Branch = { id: number; name: string };

type FiscalMemory = {
    id: number;
    taxpayerName: string;
    branchId: number | null;
    branchName: string | null;
    identifierMasked: string | null;
    label: string | null;
    status: string;
    verifiedAt: string | null;
};

type TaxProfile = {
    id: number;
    branchId: number | null;
    branchName: string | null;
    sellerLegalName: string;
    taxpayerIdentifier: string;
    terminalId: string;
    economicCode: string | null;
    environment: 'sandbox';
    providerKey: string;
    status:
        | 'draft'
        | 'pending_review'
        | 'ready_for_sandbox'
        | 'verified'
        | 'rejected';
    submittedById: number | null;
    submittedBy: string | null;
    updatedAt: string;
};

type SalesOrder = {
    id: number;
    number: string;
    totalAmount: string;
    currency: string;
    postedAt: string | null;
    branchId: number | null;
    branchName: string | null;
    customerName: string | null;
};

type Submission = {
    id: number;
    branchId: number | null;
    sourceType: string;
    sourceId: number;
    invoiceUid: string;
    status: string;
    providerKey: string;
    providerTrackingId: string | null;
    attempts: number;
    lastErrorCode: string | null;
    createdAt: string;
    submittedAt: string | null;
    confirmedAt: string | null;
};

type ProfileSnapshot = Record<string, string | number | null>;

type ProfileEvent = {
    id: number;
    profileId: number;
    sellerLegalName: string;
    eventKey: string;
    fromStatus: string | null;
    toStatus: string;
    summary: string | null;
    reviewNote: string | null;
    beforeSnapshot: ProfileSnapshot | null;
    afterSnapshot: ProfileSnapshot | null;
    actorName: string | null;
    occurredAt: string;
};

type Props = {
    workspace: { id: number; name: string; timezone: string };
    submissionFilters: {
        branchId: string;
        status: string;
        from: string;
        to: string;
    };
    canManage: boolean;
    canManageWorkspaceProfile: boolean;
    currentUserId: number;
    profiles: TaxProfile[];
    fiscalMemories: FiscalMemory[];
    profileEvents: ProfileEvent[];
    submissions: Submission[];
    salesOrders: SalesOrder[];
    branches: Branch[];
};

const profileSnapshotLabels: Record<string, string> = {
    scope_key: 'دامنه پروفایل',
    branch_id: 'شناسه شعبه',
    seller_legal_name: 'نام قانونی فروشنده',
    taxpayer_identifier: 'شناسه مؤدی',
    terminal_id: 'شناسه پایانه',
    economic_code: 'کد اقتصادی',
    environment: 'محیط',
    provider_key: 'درگاه اتصال',
    status: 'وضعیت داخلی',
};

const statusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    pending_review: 'در انتظار بررسی داخلی',
    ready_for_sandbox: 'آماده آزمون Sandbox',
    active: 'فعال و تأییدشده',
    rejected: 'ردشده در بررسی داخلی',
    verified: 'تأییدشده',
    awaiting_provider: 'در انتظار اتصال Provider',
    queued: 'در صف ارسال',
    submitted: 'ارسال‌شده',
    accepted: 'پذیرفته‌شده',
    rejected_by_provider: 'ردشده توسط سامانه',
    failed: 'ناموفق',
    cancelled: 'لغوشده پیش از ارسال خارجی',
};

export default function WorkspaceTaxInvoicesPage(props: Props) {
    const [notice, setNotice] = useState('');
    const submissionFilterForm = useForm({
        branch_id: props.submissionFilters.branchId,
        status: props.submissionFilters.status,
        from: props.submissionFilters.from,
        to: props.submissionFilters.to,
    });
    const [selectedProfileId, setSelectedProfileId] = useState<number | null>(
        null,
    );
    const [submittingProfileId, setSubmittingProfileId] = useState<
        number | null
    >(null);
    const [snapshotOrderId, setSnapshotOrderId] = useState<number | null>(null);
    const [selectedFiscalMemoryByOrder, setSelectedFiscalMemoryByOrder] =
        useState<Record<number, string>>({});
    const [submissionToCancel, setSubmissionToCancel] = useState('');
    const cancelForm = useForm({ reason: '' });
    const [rejectingProfileId, setRejectingProfileId] = useState<number | null>(
        null,
    );
    const reviewForm = useForm({ reason: '' });

    const profileForm = useForm({
        branch_id: props.canManageWorkspaceProfile
            ? ''
            : String(props.branches[0]?.id ?? ''),
        seller_legal_name: '',
        taxpayer_identifier: '',
        terminal_id: '',
        economic_code: '',
        credential_reference: '',
    });

    function filterSubmissions(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submissionFilterForm.get(
            '/workspaces/' + props.workspace.id + '/tax-invoices',
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    function clearSubmissionFilters() {
        const emptyFilters = {
            branch_id: '',
            status: '',
            from: '',
            to: '',
        };
        submissionFilterForm.setData(emptyFilters);
        router.get(
            '/workspaces/' + props.workspace.id + '/tax-invoices',
            emptyFilters,
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    function selectProfile(profile: TaxProfile) {
        setSelectedProfileId(profile.id);
        profileForm.setData({
            branch_id:
                profile.branchId === null ? '' : String(profile.branchId),
            seller_legal_name: profile.sellerLegalName,
            taxpayer_identifier: profile.taxpayerIdentifier,
            terminal_id: profile.terminalId,
            economic_code: profile.economicCode ?? '',
            credential_reference: '',
        });
        setNotice(
            'پروفایل انتخاب شد. مرجع گواهی در فرم خالی است؛ برای حفظ محرمانگی آن را دوباره از محل امن وارد کنید.',
        );
    }

    function resetProfile() {
        setSelectedProfileId(null);
        profileForm.reset();
        profileForm.clearErrors();
    }

    function saveProfile(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        profileForm.post(
            '/workspaces/' + props.workspace.id + '/tax-invoices/profiles',
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'پروفایل مالیاتی به‌صورت پیش‌نویس ذخیره شد؛ ارسال واقعی فعال نیست.',
                    );
                    setSelectedProfileId(null);
                    profileForm.reset();
                },
                onError: () =>
                    setNotice(
                        'ذخیره پروفایل انجام نشد. اطلاعات و سطح دسترسی شعبه را بررسی کنید.',
                    ),
            },
        );
    }

    return (
        <>
            <Head title={'صورتحساب الکترونیکی ـ ' + props.workspace.name} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Link
                            href={
                                '/workspaces/' + props.workspace.id + '/ledger'
                            }
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            بازگشت به دفترکل
                        </Link>
                        <Link
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/tax-invoices/registry'
                            }
                            className="text-sm font-medium text-primary hover:underline"
                        >
                            مدیریت مؤدی و حافظه‌های مالیاتی
                        </Link>
                    </div>
                    <h1 className="text-2xl font-bold md:text-3xl">
                        سامانه صورتحساب الکترونیکی
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {props.workspace.name} · پروفایل مؤدی، پایانه و وضعیت صف
                        صورتحساب‌ها
                    </p>
                </header>

                <section className="rounded-xl border p-4 text-sm leading-7">
                    <h2 className="font-semibold">وضعیت اتصال</h2>
                    <p className="text-muted-foreground">
                        Provider هنوز پیکربندی و قرارداد فنی جاری آن تأیید نشده
                        است. محیط فقط Sandbox و پروفایل‌ها ابتدا پیش‌نویس هستند و
                        ممکن است پس از بررسی داخلی برای آزمون Sandbox آماده
                        شوند. ثبت اطلاعات در این صفحه به معنی ارسال، ثبت یا پذیرش
                        صورتحساب در سامانه مودیان نیست.
                    </p>
                </section>

                {notice ? (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {notice}
                    </p>
                ) : null}

                <section className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">
                            پروفایل‌های مؤدی و پایانه
                        </h2>
                        {props.canManage ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={resetProfile}
                            >
                                پروفایل جدید
                            </Button>
                        ) : null}
                    </div>

                    {props.profiles.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            هنوز پروفایل مالیاتی ثبت نشده است.
                        </p>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2">
                            {props.profiles.map((profile) => (
                                <article
                                    key={profile.id}
                                    className="space-y-2 rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="font-semibold">
                                            {profile.sellerLegalName}
                                        </h3>
                                        <span className="rounded-full border px-2 py-1 text-xs">
                                            {statusLabels[profile.status] ??
                                                profile.status}
                                        </span>
                                    </div>
                                    <dl className="grid gap-2 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-muted-foreground">
                                                شعبه
                                            </dt>
                                            <dd>
                                                {profile.branchName ??
                                                    'سطح کل فضای کاری'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                شناسه مؤدی
                                            </dt>
                                            <dd className="tabular-nums">
                                                {profile.taxpayerIdentifier}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                شناسه پایانه
                                            </dt>
                                            <dd className="tabular-nums">
                                                {profile.terminalId}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                کد اقتصادی
                                            </dt>
                                            <dd>
                                                {profile.economicCode ?? '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                محیط
                                            </dt>
                                            <dd>Sandbox</dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Provider
                                            </dt>
                                            <dd>{profile.providerKey}</dd>
                                        </div>
                                    </dl>
                                    {props.canManage &&
                                    ['draft', 'rejected'].includes(
                                        profile.status,
                                    ) &&
                                    (profile.branchId !== null ||
                                        props.canManageWorkspaceProfile) ? (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    selectProfile(profile)
                                                }
                                            >
                                                ویرایش پیش‌نویس
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={
                                                    submittingProfileId ===
                                                    profile.id
                                                }
                                                onClick={() => {
                                                    setSubmittingProfileId(
                                                        profile.id,
                                                    );
                                                    router.post(
                                                        '/workspaces/' +
                                                            props.workspace.id +
                                                            '/tax-invoices/profiles/' +
                                                            profile.id +
                                                            '/submit',
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () =>
                                                                setNotice(
                                                                    'پروفایل برای بررسی داخلی ارسال شد؛ ارسال واقعی فعال نشده است.',
                                                                ),
                                                            onError: () =>
                                                                setNotice(
                                                                    'ارسال برای بررسی انجام نشد. سطح دسترسی یا وضعیت پروفایل را بررسی کنید.',
                                                                ),
                                                            onFinish: () =>
                                                                setSubmittingProfileId(
                                                                    null,
                                                                ),
                                                        },
                                                    );
                                                }}
                                            >
                                                {submittingProfileId ===
                                                profile.id
                                                    ? 'در حال ارسال…'
                                                    : 'ارسال برای بررسی'}
                                            </Button>
                                        </div>
                                    ) : null}

                                    {props.canManageWorkspaceProfile &&
                                    profile.status === 'pending_review' &&
                                    profile.submittedById !==
                                        props.currentUserId ? (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={
                                                    submittingProfileId ===
                                                    profile.id
                                                }
                                                onClick={() => {
                                                    setSubmittingProfileId(
                                                        profile.id,
                                                    );
                                                    router.post(
                                                        '/workspaces/' +
                                                            props.workspace.id +
                                                            '/tax-invoices/profiles/' +
                                                            profile.id +
                                                            '/approve-sandbox',
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () =>
                                                                setNotice(
                                                                    'پروفایل برای آزمون Sandbox آماده شد؛ این تأیید داخلی است و پذیرش سازمان امور مالیاتی محسوب نمی‌شود.',
                                                                ),
                                                            onError: () =>
                                                                setNotice(
                                                                    'تأیید داخلی پروفایل انجام نشد. وضعیت و تفکیک وظایف را بررسی کنید.',
                                                                ),
                                                            onFinish: () =>
                                                                setSubmittingProfileId(
                                                                    null,
                                                                ),
                                                        },
                                                    );
                                                }}
                                            >
                                                {submittingProfileId ===
                                                profile.id
                                                    ? 'در حال بررسی…'
                                                    : 'تأیید داخلی برای Sandbox'}
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="destructive"
                                                disabled={
                                                    submittingProfileId ===
                                                    profile.id
                                                }
                                                onClick={() => {
                                                    setRejectingProfileId(
                                                        rejectingProfileId ===
                                                            profile.id
                                                            ? null
                                                            : profile.id,
                                                    );
                                                    reviewForm.reset();
                                                    reviewForm.clearErrors();
                                                }}
                                            >
                                                رد پروفایل
                                            </Button>
                                        </div>
                                    ) : props.canManageWorkspaceProfile &&
                                      profile.status === 'pending_review' &&
                                      profile.submittedById ===
                                          props.currentUserId ? (
                                        <p className="text-xs text-muted-foreground">
                                            شما این پروفایل را ارسال کرده‌اید؛
                                            تأیید یا رد داخلی باید توسط مدیر
                                            دیگری انجام شود.
                                        </p>
                                    ) : null}
                                    {props.canManageWorkspaceProfile &&
                                    rejectingProfileId === profile.id ? (
                                        <form
                                            onSubmit={(event) => {
                                                event.preventDefault();
                                                setSubmittingProfileId(
                                                    profile.id,
                                                );
                                                reviewForm.post(
                                                    '/workspaces/' +
                                                        props.workspace.id +
                                                        '/tax-invoices/profiles/' +
                                                        profile.id +
                                                        '/reject',
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: () => {
                                                            reviewForm.reset();
                                                            setRejectingProfileId(
                                                                null,
                                                            );
                                                            setNotice(
                                                                'پروفایل رد شد و دلیل بررسی در تاریخچه محرمانه ثبت شد.',
                                                            );
                                                        },
                                                        onError: () =>
                                                            setNotice(
                                                                'رد پروفایل انجام نشد. وضعیت یا تفکیک وظایف بررسی‌کننده را بررسی کنید.',
                                                            ),
                                                        onFinish: () =>
                                                            setSubmittingProfileId(
                                                                null,
                                                            ),
                                                    },
                                                );
                                            }}
                                            className="space-y-2 rounded-lg border border-destructive/30 p-3"
                                        >
                                            <label className="block space-y-1">
                                                <span className="text-sm font-medium">
                                                    دلیل رد در بررسی داخلی
                                                </span>
                                                <textarea
                                                    required
                                                    minLength={5}
                                                    maxLength={500}
                                                    rows={3}
                                                    value={
                                                        reviewForm.data.reason
                                                    }
                                                    onChange={(event) =>
                                                        reviewForm.setData(
                                                            'reason',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                    placeholder="موارد ناقص یا نیازمند اصلاح را بنویسید."
                                                />
                                            </label>
                                            <InputError
                                                message={
                                                    reviewForm.errors.reason
                                                }
                                            />
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    variant="destructive"
                                                    disabled={
                                                        reviewForm.processing
                                                    }
                                                >
                                                    {reviewForm.processing
                                                        ? 'در حال ثبت…'
                                                        : 'ثبت رد و دلیل'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => {
                                                        setRejectingProfileId(
                                                            null,
                                                        );
                                                        reviewForm.reset();
                                                        reviewForm.clearErrors();
                                                    }}
                                                >
                                                    انصراف
                                                </Button>
                                            </div>
                                        </form>
                                    ) : null}
                                </article>
                            ))}
                        </div>
                    )}

                    {props.canManage ? (
                        <form
                            onSubmit={saveProfile}
                            className="space-y-4 rounded-xl border p-5"
                        >
                            <h3 className="font-semibold">
                                {selectedProfileId === null
                                    ? 'ثبت پروفایل جدید'
                                    : 'ویرایش پیش‌نویس / اصلاح پروفایل ردشده'}
                            </h3>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="tax-branch">
                                        دامنه پروفایل
                                    </Label>
                                    <select
                                        id="tax-branch"
                                        value={profileForm.data.branch_id}
                                        onChange={(event) =>
                                            profileForm.setData(
                                                'branch_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    >
                                        {props.canManageWorkspaceProfile ? (
                                            <option value="">
                                                کل فضای کاری
                                            </option>
                                        ) : null}
                                        {props.branches.map((branch) => (
                                            <option
                                                key={branch.id}
                                                value={branch.id}
                                            >
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={profileForm.errors.branch_id}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="tax-seller">
                                        نام حقوقی مؤدی
                                    </Label>
                                    <Input
                                        id="tax-seller"
                                        required
                                        maxLength={180}
                                        value={
                                            profileForm.data.seller_legal_name
                                        }
                                        onChange={(event) =>
                                            profileForm.setData(
                                                'seller_legal_name',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            profileForm.errors.seller_legal_name
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="tax-taxpayer">
                                        شناسه مؤدی / شناسه ملی
                                    </Label>
                                    <Input
                                        id="tax-taxpayer"
                                        required
                                        maxLength={64}
                                        value={
                                            profileForm.data.taxpayer_identifier
                                        }
                                        onChange={(event) =>
                                            profileForm.setData(
                                                'taxpayer_identifier',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            profileForm.errors
                                                .taxpayer_identifier
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="tax-terminal">
                                        شناسه پایانه
                                    </Label>
                                    <Input
                                        id="tax-terminal"
                                        required
                                        maxLength={64}
                                        value={profileForm.data.terminal_id}
                                        onChange={(event) =>
                                            profileForm.setData(
                                                'terminal_id',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={profileForm.errors.terminal_id}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="tax-economic">
                                        کد اقتصادی (اختیاری)
                                    </Label>
                                    <Input
                                        id="tax-economic"
                                        maxLength={64}
                                        value={profileForm.data.economic_code}
                                        onChange={(event) =>
                                            profileForm.setData(
                                                'economic_code',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            profileForm.errors.economic_code
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="tax-credential-ref">
                                        مرجع امن گواهی (اختیاری)
                                    </Label>
                                    <Input
                                        id="tax-credential-ref"
                                        maxLength={160}
                                        value={
                                            profileForm.data
                                                .credential_reference
                                        }
                                        onChange={(event) =>
                                            profileForm.setData(
                                                'credential_reference',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="نام Secret در خزانه امن؛ نه کلید یا رمز واقعی"
                                    />
                                    <InputError
                                        message={
                                            profileForm.errors
                                                .credential_reference
                                        }
                                    />
                                </div>
                            </div>
                            <p className="text-xs leading-6 text-muted-foreground">
                                کلید خصوصی، فایل گواهی، رمز عبور یا توکن را در
                                این فرم وارد نکنید. فقط ارجاع یک Secret که بیرون
                                از مخزن و در محیط امن نگه‌داری می‌شود قابل ثبت
                                است.
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    disabled={profileForm.processing}
                                >
                                    {profileForm.processing
                                        ? 'در حال ذخیره…'
                                        : 'ذخیره پیش‌نویس'}
                                </Button>
                                {selectedProfileId !== null ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={resetProfile}
                                    >
                                        لغو ویرایش
                                    </Button>
                                ) : null}
                            </div>
                        </form>
                    ) : null}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        تاریخچه بررسی پروفایل مؤدی
                    </h2>
                    {props.profileEvents.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            رویدادی برای پروفایل‌ها ثبت نشده است.
                        </p>
                    ) : (
                        <div className="space-y-2">
                            {props.profileEvents.map((event) => (
                                <article
                                    key={event.id}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="font-semibold">
                                            {event.sellerLegalName}
                                        </p>
                                        <time className="text-xs text-muted-foreground tabular-nums">
                                            {event.occurredAt}
                                        </time>
                                    </div>
                                    <p className="mt-1 text-sm">
                                        {event.fromStatus ?? '—'}{' '}
                                        <span aria-hidden="true">←</span>{' '}
                                        {statusLabels[event.toStatus] ??
                                            event.toStatus}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {{
                                            saved: 'ذخیره پیش‌نویس',
                                            submitted: 'ارسال برای بررسی داخلی',
                                            approved_for_sandbox:
                                                'تأیید داخلی برای Sandbox',
                                            rejected: 'رد در بررسی داخلی',
                                        }[event.eventKey] ?? event.eventKey}
                                        {' · '}
                                        {event.actorName ?? 'کاربر حذف‌شده'}
                                        {event.summary
                                            ? ' · ' + event.summary
                                            : ''}
                                    </p>
                                    {event.reviewNote ? (
                                        <p className="mt-2 rounded-lg bg-muted/40 p-3 text-sm whitespace-pre-wrap">
                                            دلیل بررسی: {event.reviewNote}
                                        </p>
                                    ) : null}
                                    {event.afterSnapshot ? (
                                        <details className="mt-2 rounded-lg border p-3">
                                            <summary className="cursor-pointer text-sm font-medium">
                                                مشاهده نسخه قبل و بعد اطلاعات
                                                پروفایل
                                            </summary>
                                            <div className="mt-3 space-y-2">
                                                {Object.keys(
                                                    event.afterSnapshot,
                                                ).map((key) => (
                                                    <div
                                                        key={key}
                                                        className="grid gap-2 rounded-md bg-muted/30 p-2 sm:grid-cols-[10rem_1fr_1fr]"
                                                    >
                                                        <p className="text-xs font-medium">
                                                            {profileSnapshotLabels[
                                                                key
                                                            ] ?? key}
                                                        </p>
                                                        <div className="min-w-0">
                                                            <p className="text-[11px] text-muted-foreground">
                                                                نسخه قبل
                                                            </p>
                                                            <p className="text-xs break-all">
                                                                {String(
                                                                    event
                                                                        .beforeSnapshot?.[
                                                                        key
                                                                    ] ?? '—',
                                                                )}
                                                            </p>
                                                        </div>
                                                        <div className="min-w-0">
                                                            <p className="text-[11px] text-muted-foreground">
                                                                نسخه جدید
                                                            </p>
                                                            <p className="text-xs break-all">
                                                                {String(
                                                                    event
                                                                        .afterSnapshot?.[
                                                                        key
                                                                    ] ?? '—',
                                                                )}
                                                            </p>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                            <p className="mt-2 text-[11px] text-muted-foreground">
                                                نسخه‌ها رمزنگاری‌شده نگهداری
                                                می‌شوند و فقط برای مالک و مدیر
                                                فضای کاری نمایش داده می‌شوند.
                                            </p>
                                        </details>
                                    ) : null}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">
                            فروش‌های نهایی‌شده برای تهیه Snapshot
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            حداکثر ۱۰۰ فروش ثبت‌نشده در Outbox
                        </span>
                    </div>
                    <p className="rounded-lg border p-3 text-xs leading-6 text-muted-foreground">
                        این عملیات فقط Snapshot داخلی و رمزنگاری‌شده می‌سازد.
                        صورتحساب به سامانه مؤدیان ارسال نمی‌شود؛ نرخ و معافیت
                        مالیاتی نیز تا زمان تأیید قواعد رسمی محاسبه نخواهد شد.
                    </p>
                    {props.salesOrders.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            فروش نهایی‌شده و واجد شرایطی برای تهیه Snapshot پیدا
                            نشد.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[54rem] text-sm">
                                <thead className="bg-muted/50 text-right">
                                    <tr>
                                        <th className="p-3">شماره فروش</th>
                                        <th className="p-3">مشتری</th>
                                        <th className="p-3">شعبه</th>
                                        <th className="p-3">مبلغ</th>
                                        <th className="p-3">زمان نهایی‌سازی</th>
                                        <th className="p-3">عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.salesOrders.map((order) => {
                                        const availableMemories =
                                            props.fiscalMemories.filter(
                                                (memory) =>
                                                    (memory.branchId ===
                                                        order.branchId ||
                                                        (memory.branchId ===
                                                            null &&
                                                            props.canManageWorkspaceProfile)) &&
                                                    memory.status ===
                                                        'active' &&
                                                    memory.verifiedAt !== null,
                                            );
                                        const selectedMemory =
                                            selectedFiscalMemoryByOrder[
                                                order.id
                                            ] ?? '';
                                        const selectedFiscalMemoryId =
                                            selectedMemory === ''
                                                ? null
                                                : Number(selectedMemory);
                                        const canCreateSnapshot =
                                            selectedFiscalMemoryId !== null &&
                                            availableMemories.some(
                                                (memory) =>
                                                    memory.id ===
                                                    selectedFiscalMemoryId,
                                            );
                                        const showMemoryRequired =
                                            props.canManage &&
                                            availableMemories.length === 0;
                                        const showMemorySelector =
                                            props.canManage &&
                                            availableMemories.length > 0;

                                        return (
                                            <tr
                                                key={order.id}
                                                className="border-t align-top"
                                            >
                                                <td className="p-3 font-mono">
                                                    {order.number}
                                                </td>
                                                <td className="p-3">
                                                    {order.customerName ?? '—'}
                                                </td>
                                                <td className="p-3">
                                                    {order.branchName ??
                                                        'کل فضای کاری'}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {order.totalAmount}{' '}
                                                    {order.currency}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {order.postedAt ?? '—'}
                                                </td>
                                                <td className="min-w-[14rem] space-y-2 p-3">
                                                    {showMemoryRequired ? (
                                                        <p className="rounded-md border border-dashed p-2 text-xs leading-5">
                                                            برای تهیه سند، ابتدا
                                                            یک حافظه مالیاتی
                                                            فعال و تأییدشده در
                                                            همین شعبه ثبت کنید.
                                                        </p>
                                                    ) : null}
                                                    {showMemorySelector ? (
                                                        <label className="block space-y-1">
                                                            <span className="text-xs font-medium text-muted-foreground">
                                                                حافظه مالیاتی
                                                                برای سند داخلی
                                                            </span>
                                                            <select
                                                                aria-label={
                                                                    'حافظه مالیاتی فروش ' +
                                                                    order.number
                                                                }
                                                                value={
                                                                    selectedMemory
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setSelectedFiscalMemoryByOrder(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [order.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="w-full rounded-md border bg-background px-2 py-2 text-xs"
                                                            >
                                                                <option value="">
                                                                    انتخاب حافظه
                                                                    مالیاتی
                                                                </option>
                                                                {availableMemories.map(
                                                                    (
                                                                        memory,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                memory.id
                                                                            }
                                                                            value={String(
                                                                                memory.id,
                                                                            )}
                                                                        >
                                                                            {(memory.label ||
                                                                                memory.taxpayerName) +
                                                                                ' · ' +
                                                                                (memory.identifierMasked ??
                                                                                    'شناسه محفوظ') +
                                                                                ' · ' +
                                                                                (memory.branchName ??
                                                                                    'کل فضای کاری')}
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                    ) : null}
                                                    {props.canManage ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            disabled={
                                                                !canCreateSnapshot ||
                                                                snapshotOrderId ===
                                                                    order.id
                                                            }
                                                            onClick={() => {
                                                                setSnapshotOrderId(
                                                                    order.id,
                                                                );
                                                                router.post(
                                                                    '/workspaces/' +
                                                                        props
                                                                            .workspace
                                                                            .id +
                                                                        '/tax-invoices/sales-orders/' +
                                                                        order.id +
                                                                        '/snapshot',
                                                                    {
                                                                        fiscal_memory_id:
                                                                            selectedFiscalMemoryId,
                                                                    },
                                                                    {
                                                                        preserveScroll: true,
                                                                        onSuccess:
                                                                            () =>
                                                                                setNotice(
                                                                                    'سند داخلی نسخه‌دار به حافظه مالیاتی انتخاب‌شده متصل شد؛ ارسال خارجی انجام نشده است.',
                                                                                ),
                                                                        onError:
                                                                            () =>
                                                                                setNotice(
                                                                                    'ساخت سند انجام نشد. حافظه مالیاتی، شعبه فروش و سطح دسترسی را بررسی کنید.',
                                                                                ),
                                                                        onFinish:
                                                                            () =>
                                                                                setSnapshotOrderId(
                                                                                    null,
                                                                                ),
                                                                    },
                                                                );
                                                            }}
                                                        >
                                                            {snapshotOrderId ===
                                                            order.id
                                                                ? 'در حال تهیه…'
                                                                : 'ثبت سند داخلی'}
                                                        </Button>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            فقط مشاهده
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {props.canManageWorkspaceProfile &&
                props.submissions.some(
                    (submission) => submission.status === 'awaiting_provider',
                ) ? (
                    <section className="space-y-3 rounded-xl border border-destructive/30 p-4">
                        <div>
                            <h2 className="font-semibold">
                                لغو Snapshot داخلیِ ارسال‌نشده
                            </h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                فقط Snapshot با وضعیت «در صف داخلی» و بدون شناسه
                                ارسال خارجی قابل لغو است. لغو، رویداد و دلیل را
                                در تاریخچه نگه می‌دارد و اجازه تهیه نسخه جایگزین
                                را می‌دهد.
                            </p>
                        </div>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                if (!submissionToCancel) return;
                                cancelForm.post(
                                    '/workspaces/' +
                                        props.workspace.id +
                                        '/tax-invoices/submissions/' +
                                        submissionToCancel +
                                        '/cancel',
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            cancelForm.reset();
                                            setSubmissionToCancel('');
                                            setNotice(
                                                'Snapshot داخلی لغو شد؛ امکان تهیه نسخه اصلاح‌شده وجود دارد.',
                                            );
                                        },
                                        onError: () =>
                                            setNotice(
                                                'لغو انجام نشد؛ وضعیت ارسال یا دسترسی مدیر را بررسی کنید.',
                                            ),
                                    },
                                );
                            }}
                            className="grid gap-3 md:grid-cols-[minmax(12rem,1fr)_minmax(16rem,2fr)_auto]"
                        >
                            <label className="space-y-1">
                                <span className="text-xs font-medium">
                                    Snapshot
                                </span>
                                <select
                                    required
                                    value={submissionToCancel}
                                    onChange={(event) =>
                                        setSubmissionToCancel(
                                            event.target.value,
                                        )
                                    }
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">انتخاب Snapshot</option>
                                    {props.submissions
                                        .filter(
                                            (submission) =>
                                                submission.status ===
                                                'awaiting_provider',
                                        )
                                        .map((submission) => (
                                            <option
                                                key={submission.id}
                                                value={submission.id}
                                            >
                                                #{submission.id} · شناسه داخلی
                                            </option>
                                        ))}
                                </select>
                            </label>
                            <label className="space-y-1">
                                <span className="text-xs font-medium">
                                    دلیل لغو
                                </span>
                                <Input
                                    required
                                    minLength={5}
                                    maxLength={500}
                                    value={cancelForm.data.reason}
                                    onChange={(event) =>
                                        cancelForm.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="دلیل اصلاح یا جایگزینی Snapshot"
                                />
                                <InputError
                                    message={cancelForm.errors.reason}
                                />
                            </label>
                            <Button
                                type="submit"
                                size="sm"
                                variant="destructive"
                                disabled={
                                    cancelForm.processing || !submissionToCancel
                                }
                                className="self-end"
                            >
                                {cancelForm.processing
                                    ? 'در حال لغو…'
                                    : 'لغو و ثبت دلیل'}
                            </Button>
                        </form>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">
                            صف صورتحساب‌ها و وضعیت پیگیری
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            حداکثر ۱۰۰ نتیجه منطبق با فیلتر
                        </span>
                    </div>
                    <form
                        onSubmit={filterSubmissions}
                        className="grid gap-3 rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-5"
                    >
                        <label className="space-y-1">
                            <span className="text-xs font-medium">شعبه</span>
                            <select
                                value={submissionFilterForm.data.branch_id}
                                onChange={(event) =>
                                    submissionFilterForm.setData(
                                        'branch_id',
                                        event.target.value,
                                    )
                                }
                                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">همه شعب مجاز</option>
                                {props.branches.map((branch) => (
                                    <option
                                        key={branch.id}
                                        value={String(branch.id)}
                                    >
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                message={submissionFilterForm.errors.branch_id}
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="text-xs font-medium">
                                وضعیت فعلی
                            </span>
                            <select
                                value={submissionFilterForm.data.status}
                                onChange={(event) =>
                                    submissionFilterForm.setData(
                                        'status',
                                        event.target.value,
                                    )
                                }
                                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">همه وضعیت‌ها</option>
                                <option value="awaiting_provider">
                                    در انتظار اتصال Provider
                                </option>
                                <option value="cancelled">
                                    لغوشده پیش از ارسال خارجی
                                </option>
                            </select>
                            <InputError
                                message={submissionFilterForm.errors.status}
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="text-xs font-medium">
                                از تاریخ ثبت (محلی)
                            </span>
                            <Input
                                type="date"
                                value={submissionFilterForm.data.from}
                                onChange={(event) =>
                                    submissionFilterForm.setData(
                                        'from',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={submissionFilterForm.errors.from}
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="text-xs font-medium">
                                تا تاریخ ثبت (محلی)
                            </span>
                            <Input
                                type="date"
                                value={submissionFilterForm.data.to}
                                onChange={(event) =>
                                    submissionFilterForm.setData(
                                        'to',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={submissionFilterForm.errors.to}
                            />
                        </label>
                        <div className="flex items-end gap-2">
                            <Button
                                type="submit"
                                disabled={submissionFilterForm.processing}
                                className="flex-1"
                            >
                                {submissionFilterForm.processing
                                    ? 'در حال فیلتر…'
                                    : 'اعمال فیلتر'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={clearSubmissionFilters}
                            >
                                پاک‌کردن
                            </Button>
                        </div>
                    </form>
                    {props.submissions.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            صورتحسابی در صف Outbox ثبت نشده است.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[58rem] text-sm">
                                <thead className="bg-muted/50 text-right">
                                    <tr>
                                        <th className="p-3">شناسه</th>
                                        <th className="p-3">
                                            شناسه یکتای صورتحساب
                                        </th>
                                        <th className="p-3">سند مبدأ</th>
                                        <th className="p-3">وضعیت</th>
                                        <th className="p-3">Provider</th>
                                        <th className="p-3">کد پیگیری</th>
                                        <th className="p-3">تلاش</th>
                                        <th className="p-3">زمان ثبت</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.submissions.map((submission) => (
                                        <tr
                                            key={submission.id}
                                            className="border-t align-top"
                                        >
                                            <td className="p-3 tabular-nums">
                                                <Link
                                                    href={
                                                        '/workspaces/' +
                                                        props.workspace.id +
                                                        '/tax-invoices/submissions/' +
                                                        submission.id
                                                    }
                                                    className="hover:underline"
                                                >
                                                    #{submission.id}
                                                </Link>
                                            </td>
                                            <td className="p-3 font-mono text-xs">
                                                {submission.invoiceUid}
                                            </td>
                                            <td className="p-3">
                                                {submission.sourceType} #
                                                {submission.sourceId}
                                            </td>
                                            <td className="p-3">
                                                {statusLabels[
                                                    submission.status
                                                ] ?? submission.status}
                                            </td>
                                            <td className="p-3">
                                                {submission.providerKey}
                                            </td>
                                            <td className="p-3">
                                                {submission.providerTrackingId ??
                                                    '—'}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {submission.attempts}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {submission.createdAt}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
