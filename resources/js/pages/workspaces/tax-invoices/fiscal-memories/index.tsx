import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatPersianDateTime } from '@/lib/persian-calendar';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type ProfileOption = { id: number; label: string };

type FiscalMemory = {
    id: number;
    label: string;
    maskedIdentifier: string;
    profileId: number;
    profileLabel: string;
    branchId: number | null;
    branchName: string | null;
    environment: string;
    status: string;
    createdAt: string | null;
};

type Credential = {
    id: number;
    memoryId: number;
    version: number;
    providerKey: string;
    certificateFingerprint: string;
    certificateSerial: string | null;
    validFrom: string;
    validUntil: string;
    status: string;
    createdAt: string;
};

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    canReview: boolean;
    keyProviderAvailable: boolean;
    fingerprintingAvailable: boolean;
    profiles: ProfileOption[];
    memories: FiscalMemory[];
    credentials: Credential[];
};

const memoryStatusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    pending_review: 'در انتظار بررسی داخلی',
    verified: 'تأیید داخلی‌شده در Lenya',
    active: 'فعال',
    disabled: 'غیرفعال',
    revoked: 'باطل‌شده',
};

const credentialStatusLabels: Record<string, string> = {
    pending_review: 'در انتظار بررسی',
    active: 'فعال',
    superseded: 'جایگزین‌شده در Lenya',
    expired: 'منقضی',
    revoked: 'باطل‌شده',
    disabled: 'غیرفعال',
};

function formatDate(value: string | null): string {
    if (!value) return '—';
    return formatPersianDateTime(value);
}

export default function FiscalMemoriesPage(props: Props) {
    const [credentialMemoryId, setCredentialMemoryId] = useState<number | null>(
        null,
    );

    const memoryForm = useForm({
        tax_profile_id: String(props.profiles[0]?.id ?? ''),
        label: '',
        fiscal_memory_identifier: '',
    });

    const credentialForm = useForm({
        key_reference: '',
        certificate_pem: '',
    });

    function createMemory(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        memoryForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/fiscal-memories',
            {
                preserveScroll: true,
                onSuccess: () =>
                    memoryForm.reset('label', 'fiscal_memory_identifier'),
            },
        );
    }

    function registerCredential(
        event: FormEvent<HTMLFormElement>,
        memoryId: number,
    ) {
        event.preventDefault();
        credentialForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/fiscal-memories/' +
                memoryId +
                '/credentials',
            {
                preserveScroll: true,
                onSuccess: () => {
                    credentialForm.reset();
                    setCredentialMemoryId(null);
                },
            },
        );
    }

    function reviewMemory(
        memoryId: number,
        action: 'submit-for-review' | 'approve',
    ) {
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/fiscal-memories/' +
                memoryId +
                '/' +
                action,
            {},
            { preserveScroll: true },
        );
    }

    function approveCredential(memoryId: number, credentialId: number) {
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/fiscal-memories/' +
                memoryId +
                '/credentials/' +
                credentialId +
                '/approve',
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={'حافظه‌های مالیاتی ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--fiscal-memories mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50/90 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                    <Link
                        href={
                            '/workspaces/' +
                            props.workspace.id +
                            '/tax-invoices'
                        }
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به صورتحساب‌های الکترونیکی
                    </Link>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl dark:text-white">
                        حافظه‌های مالیاتی و اعتبارنامه‌ها
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {props.workspace.name} · شناسه‌ها به‌صورت رمز‌شده نگهداری
                        می‌شوند و کلید خصوصی نباید وارد Lenya شود.
                    </p>
                </header>

                <section className="rounded-2xl border border-slate-200/80 bg-white/85 p-4 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900/70">
                    <div className="mb-4 space-y-1">
                        <h2 className="text-lg font-semibold">
                            وضعیت زیرساخت امنیتی
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            اتصال مستقیم تا زمان تأیید پروتکل رسمی و پیکربندی
                            زیرساخت کلید غیرفعال باقی می‌ماند.
                        </p>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2">
                        <div className="rounded-lg border p-3">
                            <p className="text-sm text-muted-foreground">
                                اثر انگشت امن شناسه
                            </p>
                            <p className="mt-1 font-medium">
                                {props.fingerprintingAvailable
                                    ? 'آماده'
                                    : 'کلید HMAC تنظیم نشده'}
                            </p>
                        </div>
                        <div className="rounded-lg border p-3">
                            <p className="text-sm text-muted-foreground">
                                ارائه‌دهنده کلید خارجی
                            </p>
                            <p className="mt-1 font-medium">
                                {props.keyProviderAvailable
                                    ? 'در دسترس'
                                    : 'پیکربندی نشده'}
                            </p>
                        </div>
                    </div>
                </section>

                {props.canManage && (
                    <BusinessTaskSection
                        className="tax-fiscal-memory-create-card"
                        title="ثبت حافظه مالیاتی"
                        description="حافظه مالیاتی را به پروفایل مؤدی متصل کنید؛ شناسه‌ها رمزنگاری‌شده نگهداری می‌شوند."
                    >
                        {props.profiles.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                ابتدا یک پروفایل مؤدی برای این فضای کاری یا یکی
                                از شعب مجاز ثبت کنید.
                            </p>
                        ) : (
                            <form
                                onSubmit={createMemory}
                                className="grid gap-4 md:grid-cols-2"
                            >
                                <div className="space-y-2">
                                    <Label htmlFor="tax_profile_id">
                                        پروفایل مؤدی
                                    </Label>
                                    <select
                                        id="tax_profile_id"
                                        value={memoryForm.data.tax_profile_id}
                                        onChange={(event) =>
                                            memoryForm.setData(
                                                'tax_profile_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        required
                                    >
                                        <option value="">انتخاب پروفایل</option>
                                        {props.profiles.map((profile) => (
                                            <option
                                                key={profile.id}
                                                value={profile.id}
                                            >
                                                {profile.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={
                                            memoryForm.errors.tax_profile_id
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="memory_label">
                                        عنوان نمایشی
                                    </Label>
                                    <Input
                                        id="memory_label"
                                        value={memoryForm.data.label}
                                        onChange={(event) =>
                                            memoryForm.setData(
                                                'label',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={100}
                                        required
                                    />
                                    <InputError
                                        message={memoryForm.errors.label}
                                    />
                                </div>
                                <div className="space-y-2 md:col-span-2">
                                    <Label htmlFor="fiscal_memory_identifier">
                                        شناسه یکتای حافظه مالیاتی
                                    </Label>
                                    <Input
                                        id="fiscal_memory_identifier"
                                        value={
                                            memoryForm.data
                                                .fiscal_memory_identifier
                                        }
                                        onChange={(event) =>
                                            memoryForm.setData(
                                                'fiscal_memory_identifier',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={128}
                                        autoComplete="off"
                                        required
                                    />
                                    <InputError
                                        message={
                                            memoryForm.errors
                                                .fiscal_memory_identifier
                                        }
                                    />
                                </div>
                                {!props.fingerprintingAvailable && (
                                    <p className="text-sm text-amber-700 md:col-span-2">
                                        ثبت تا زمان پیکربندی کلید HMAC اختصاصی
                                        سرور غیرفعال است.
                                    </p>
                                )}
                                <div className="md:col-span-2">
                                    <Button
                                        type="submit"
                                        disabled={
                                            memoryForm.processing ||
                                            !props.fingerprintingAvailable
                                        }
                                    >
                                        {memoryForm.processing
                                            ? 'در حال ثبت…'
                                            : 'ثبت حافظه مالیاتی'}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </BusinessTaskSection>
                )}

                <section className="space-y-4">
                    <div>
                        <h2 className="text-lg font-semibold">
                            حافظه‌های ثبت‌شده
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            شناسه کامل در فهرست نمایش داده نمی‌شود.
                        </p>
                    </div>
                    {props.memories.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            هنوز حافظه مالیاتی‌ای ثبت نشده است.
                        </div>
                    ) : (
                        <div className="grid gap-4">
                            {props.memories.map((memory) => {
                                const credentials = props.credentials.filter(
                                    (credential) =>
                                        credential.memoryId === memory.id,
                                );
                                const showCredentialForm =
                                    credentialMemoryId === memory.id;

                                return (
                                    <article
                                        key={memory.id}
                                        className="space-y-4 rounded-2xl border border-slate-200/80 bg-white/85 p-4 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900/70"
                                    >
                                        <div className="flex flex-col justify-between gap-3 md:flex-row md:items-start">
                                            <div className="space-y-1">
                                                <h3 className="font-semibold">
                                                    {memory.label}
                                                </h3>
                                                <p className="text-sm text-muted-foreground">
                                                    {memory.profileLabel}
                                                    {memory.branchName
                                                        ? ' · ' +
                                                          memory.branchName
                                                        : ''}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    شناسه:{' '}
                                                    {memory.maskedIdentifier}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-2 text-xs">
                                                <span className="rounded-full border px-3 py-1">
                                                    {memoryStatusLabels[
                                                        memory.status
                                                    ] ?? memory.status}
                                                </span>
                                                <span className="rounded-full border px-3 py-1">
                                                    {memory.environment ===
                                                    'production'
                                                        ? 'عملیاتی'
                                                        : 'آزمایشی'}
                                                </span>
                                            </div>
                                        </div>
                                        {(props.canManage &&
                                            memory.status === 'draft') ||
                                        (props.canReview &&
                                            memory.status ===
                                                'pending_review') ? (
                                            <div className="flex flex-wrap gap-2">
                                                {props.canManage &&
                                                    memory.status ===
                                                        'draft' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() =>
                                                                reviewMemory(
                                                                    memory.id,
                                                                    'submit-for-review',
                                                                )
                                                            }
                                                        >
                                                            ارسال برای بررسی
                                                            داخلی
                                                        </Button>
                                                    )}
                                                {props.canReview &&
                                                    memory.status ===
                                                        'pending_review' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() =>
                                                                reviewMemory(
                                                                    memory.id,
                                                                    'approve',
                                                                )
                                                            }
                                                        >
                                                            تأیید داخلی حافظه
                                                        </Button>
                                                    )}
                                            </div>
                                        ) : null}

                                        <div className="space-y-2">
                                            <h4 className="text-sm font-medium">
                                                تاریخچه اعتبارنامه‌ها
                                            </h4>
                                            {credentials.length === 0 ? (
                                                <p className="text-sm text-muted-foreground">
                                                    هنوز اعتبارنامه‌ای ثبت نشده
                                                    است.
                                                </p>
                                            ) : (
                                                <div className="overflow-x-auto">
                                                    <table className="w-full min-w-[640px] text-sm">
                                                        <thead className="text-right text-muted-foreground">
                                                            <tr>
                                                                <th className="p-2">
                                                                    نسخه
                                                                </th>
                                                                <th className="p-2">
                                                                    ارائه‌دهنده
                                                                </th>
                                                                <th className="p-2">
                                                                    اثر انگشت
                                                                    گواهی
                                                                </th>
                                                                <th className="p-2">
                                                                    اعتبار تا
                                                                </th>
                                                                <th className="p-2">
                                                                    وضعیت
                                                                </th>
                                                                <th className="p-2">
                                                                    عملیات داخلی
                                                                </th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {credentials.map(
                                                                (
                                                                    credential,
                                                                ) => (
                                                                    <tr
                                                                        key={
                                                                            credential.id
                                                                        }
                                                                        className="border-t"
                                                                    >
                                                                        <td className="p-2">
                                                                            {
                                                                                credential.version
                                                                            }
                                                                        </td>
                                                                        <td className="p-2">
                                                                            {
                                                                                credential.providerKey
                                                                            }
                                                                        </td>
                                                                        <td className="p-2 font-mono text-xs">
                                                                            {credential.certificateFingerprint.slice(
                                                                                0,
                                                                                16,
                                                                            )}
                                                                            …
                                                                        </td>
                                                                        <td className="p-2">
                                                                            {formatDate(
                                                                                credential.validUntil,
                                                                            )}
                                                                        </td>
                                                                        <td className="p-2">
                                                                            {credentialStatusLabels[
                                                                                credential
                                                                                    .status
                                                                            ] ??
                                                                                credential.status}
                                                                        </td>
                                                                        <td className="p-2">
                                                                            {props.canReview &&
                                                                            credential.status ===
                                                                                'pending_review' ? (
                                                                                <Button
                                                                                    type="button"
                                                                                    size="sm"
                                                                                    onClick={() =>
                                                                                        approveCredential(
                                                                                            memory.id,
                                                                                            credential.id,
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    تأیید
                                                                                    داخلی
                                                                                    اعتبارنامه
                                                                                </Button>
                                                                            ) : props.canManage &&
                                                                              ![
                                                                                  'disabled',
                                                                                  'revoked',
                                                                                  'superseded',
                                                                              ].includes(
                                                                                  credential.status,
                                                                              ) ? (
                                                                                <Button
                                                                                    type="button"
                                                                                    size="sm"
                                                                                    variant="outline"
                                                                                    onClick={() =>
                                                                                        router.post(
                                                                                            '/workspaces/' +
                                                                                                props
                                                                                                    .workspace
                                                                                                    .id +
                                                                                                '/tax-invoices/fiscal-memories/' +
                                                                                                memory.id +
                                                                                                '/credentials/' +
                                                                                                credential.id +
                                                                                                '/disable',
                                                                                            {},
                                                                                            {
                                                                                                preserveScroll: true,
                                                                                            },
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    غیرفعال‌سازی
                                                                                    در
                                                                                    Lenya
                                                                                </Button>
                                                                            ) : (
                                                                                '—'
                                                                            )}
                                                                        </td>
                                                                    </tr>
                                                                ),
                                                            )}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                غیرفعال‌سازی اینجا فقط استفادهٔ
                                                بعدی از اعتبارنامه در Lenya را
                                                متوقف می‌کند و گواهی را در سامانه
                                                مالیاتی ابطال نمی‌کند.
                                            </p>
                                        </div>

                                        {props.canManage &&
                                            props.keyProviderAvailable &&
                                            memory.status === 'verified' && (
                                                <div className="border-t pt-4">
                                                    {showCredentialForm ? (
                                                        <BusinessTaskSection
                                                            className="tax-fiscal-credential-create-card"
                                                            title="ثبت نسخه جدید اعتبارنامه"
                                                            description="ارجاع کلید HSM/KMS و گواهی عمومی را برای این حافظه مالیاتی ثبت کنید."
                                                        >
                                                            <form
                                                                onSubmit={(
                                                                    event,
                                                                ) =>
                                                                    registerCredential(
                                                                        event,
                                                                        memory.id,
                                                                    )
                                                                }
                                                                className="space-y-3"
                                                            >
                                                                <div className="space-y-2">
                                                                    <Label
                                                                        htmlFor={
                                                                            'key_reference_' +
                                                                            memory.id
                                                                        }
                                                                    >
                                                                        ارجاع
                                                                        کلید در
                                                                        HSM/KMS
                                                                    </Label>
                                                                    <Input
                                                                        id={
                                                                            'key_reference_' +
                                                                            memory.id
                                                                        }
                                                                        value={
                                                                            credentialForm
                                                                                .data
                                                                                .key_reference
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            credentialForm.setData(
                                                                                'key_reference',
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        maxLength={
                                                                            2048
                                                                        }
                                                                        placeholder="kms://..."
                                                                        required
                                                                    />
                                                                    <InputError
                                                                        message={
                                                                            credentialForm
                                                                                .errors
                                                                                .key_reference
                                                                        }
                                                                    />
                                                                </div>
                                                                <div className="space-y-2">
                                                                    <Label
                                                                        htmlFor={
                                                                            'certificate_pem_' +
                                                                            memory.id
                                                                        }
                                                                    >
                                                                        گواهی
                                                                        عمومی
                                                                        PEM
                                                                    </Label>
                                                                    <textarea
                                                                        id={
                                                                            'certificate_pem_' +
                                                                            memory.id
                                                                        }
                                                                        value={
                                                                            credentialForm
                                                                                .data
                                                                                .certificate_pem
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            credentialForm.setData(
                                                                                'certificate_pem',
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        rows={6}
                                                                        maxLength={
                                                                            1000000
                                                                        }
                                                                        autoComplete="off"
                                                                        spellCheck={
                                                                            false
                                                                        }
                                                                        className="w-full rounded-md border border-input bg-background p-3 font-mono text-xs"
                                                                        required
                                                                    />
                                                                    <InputError
                                                                        message={
                                                                            credentialForm
                                                                                .errors
                                                                                .certificate_pem
                                                                        }
                                                                    />
                                                                    <p className="text-xs text-muted-foreground">
                                                                        فقط
                                                                        گواهی
                                                                        عمومی را
                                                                        وارد
                                                                        کنید.
                                                                        کلید
                                                                        خصوصی را
                                                                        هرگز در
                                                                        این فرم
                                                                        یا Lenya
                                                                        قرار
                                                                        ندهید.
                                                                    </p>
                                                                </div>
                                                                <div className="flex gap-2">
                                                                    <Button
                                                                        type="submit"
                                                                        disabled={
                                                                            credentialForm.processing
                                                                        }
                                                                    >
                                                                        {credentialForm.processing
                                                                            ? 'در حال بررسی…'
                                                                            : 'بررسی و ثبت نسخه'}
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        onClick={() => {
                                                                            credentialForm.reset();
                                                                            setCredentialMemoryId(
                                                                                null,
                                                                            );
                                                                        }}
                                                                    >
                                                                        انصراف
                                                                    </Button>
                                                                </div>
                                                            </form>
                                                        </BusinessTaskSection>
                                                    ) : (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setCredentialMemoryId(
                                                                    memory.id,
                                                                )
                                                            }
                                                        >
                                                            ثبت اعتبارنامه
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                        {props.canManage &&
                                            !props.keyProviderAvailable && (
                                                <p className="border-t pt-4 text-sm text-muted-foreground">
                                                    ثبت اعتبارنامه تا اتصال یک
                                                    Provider واقعی HSM/KMS
                                                    غیرفعال است.
                                                </p>
                                            )}
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
