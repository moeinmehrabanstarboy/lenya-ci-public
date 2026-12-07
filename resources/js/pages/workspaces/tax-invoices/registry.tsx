import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Branch = { id: number; name: string };

type Taxpayer = {
    id: number;
    sellerLegalName: string;
    taxpayerIdentifierMasked: string | null;
    economicCodeMasked: string | null;
    status: string;
    verifiedAt: string | null;
    fiscalMemoryCount: number;
};

type FiscalMemory = {
    id: number;
    taxpayerProfileId: number;
    sellerLegalName: string | null;
    branchId: number | null;
    branchName: string | null;
    identifierMasked: string | null;
    label: string | null;
    status: string;
    verifiedAt: string | null;
    credentialCount: number;
};

type Credential = {
    id: number;
    fiscalMemoryId: number;
    fiscalMemoryLabel: string | null;
    secretProvider: string;
    certificateFingerprintSuffix: string | null;
    certificateSerial: string | null;
    validFrom: string | null;
    validUntil: string | null;
    status: string;
    activatedAt: string | null;
    activatedBy: number | null;
    createdAt: string | null;
};

type Props = {
    workspace: { id: number; name: string };
    taxpayers: Taxpayer[];
    memories: FiscalMemory[];
    credentials: Credential[];
    branches: Branch[];
    canManageTaxpayers: boolean;
    canManageMemories: boolean;
    canManageCredentials: boolean;
    configuredCredentialProviders: string[];
};

const statusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    pending_review: 'در انتظار بررسی داخلی',
    ready_for_sandbox: 'آماده آزمون Sandbox',
    active: 'فعال',
    expired: 'منقضی',
    revoked: 'لغوشده',
};

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('fa-IR', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(date);
}

export default function TaxRegistrationRegistryPage(props: Props) {
    const [notice, setNotice] = useState('');
    const [revokeReasons, setRevokeReasons] = useState<Record<number, string>>({});
    const taxpayerForm = useForm({
        seller_legal_name: '',
        taxpayer_identifier: '',
        economic_code: '',
    });
    const memoryForm = useForm({
        taxpayer_profile_id: '',
        branch_id: props.branches[0] ? String(props.branches[0].id) : '',
        fiscal_memory_identifier: '',
        label: '',
    });
    const credentialForm = useForm({
        secret_provider: '',
        secret_reference: '',
        public_certificate_fingerprint: '',
        certificate_serial: '',
        valid_from: '',
        valid_until: '',
    });

    function submitTaxpayer(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        taxpayerForm.post(
            '/workspaces/' + props.workspace.id + '/tax-invoices/registry/taxpayers',
            {
                preserveScroll: true,
                onSuccess: () => {
                    taxpayerForm.reset();
                    setNotice('پروفایل مؤدی با موفقیت ثبت شد.');
                },
            },
        );
    }

    function submitMemory(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        memoryForm.post(
            '/workspaces/' + props.workspace.id + '/tax-invoices/registry/fiscal-memories',
            {
                preserveScroll: true,
                onSuccess: () => {
                    memoryForm.reset();
                    setNotice('حافظه مالیاتی با موفقیت ثبت شد.');
                },
            },
        );
    }

    function verifyTaxpayer(taxpayerId: number) {
        if (
            !window.confirm(
                'تأیید داخلی یعنی اطلاعات مؤدی را خارج از Lenya بررسی کرده‌اید. این اقدام تأیید سازمان امور مالیاتی نیست. ادامه می‌دهید؟',
            )
        ) {
            return;
        }

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/registry/taxpayers/' +
                taxpayerId +
                '/verify',
            { confirmed: true },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice('تأیید داخلی پروفایل مؤدی ثبت شد؛ تأیید رسمی سازمان محسوب نمی‌شود.'),
            },
        );
    }

    function verifyMemory(memoryId: number) {
        if (
            !window.confirm(
                'فقط پس از بررسی مستقل شناسه حافظه در سامانه رسمی، تأیید داخلی را ثبت کنید. ادامه می‌دهید؟',
            )
        ) {
            return;
        }

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/registry/fiscal-memories/' +
                memoryId +
                '/verify',
            { confirmed: true },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice('تأیید داخلی حافظه مالیاتی ثبت شد؛ تأیید رسمی سازمان محسوب نمی‌شود.'),
            },
        );
    }

    function activateCredential(credentialId: number) {
        if (
            !window.confirm(
                'فعال‌سازی فقط پس از تطبیق گواهی عمومی دریافت‌شده از Secret Manager با اثر انگشت ثبت‌شده انجام می‌شود. ادامه می‌دهید؟',
            )
        ) {
            return;
        }

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/registry/credentials/' +
                credentialId +
                '/activate',
            { confirmed: true },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice('گواهی بررسی و اعتبارنامه فعال شد؛ ارسال صورتحساب هنوز فعال نیست.'),
            },
        );
    }

    return (
        <>
            <Head title={'مدیریت مؤدی و حافظه مالیاتی ـ ' + props.workspace.name} />
            <main
                dir="rtl"
                className="mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                {notice ? (
                    <section
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3 text-sm"
                    >
                        {notice}
                    </section>
                ) : null}
                <header className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Link
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/tax-invoices'
                            }
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            بازگشت به صورتحساب‌های مالیاتی
                        </Link>
                        <span className="text-sm text-muted-foreground">
                            {props.workspace.name}
                        </span>
                    </div>
                    <h1 className="text-2xl font-bold md:text-3xl">
                        مؤدیان و حافظه‌های مالیاتی
                    </h1>
                    <p className="max-w-3xl text-sm leading-7 text-muted-foreground">
                        اطلاعات هویتی مؤدی، حافظه‌های مالیاتی متعدد و مشخصات
                        اعتبارنامه‌ها در بخش‌های جداگانه نگهداری می‌شوند.
                        شناسه‌ها در فهرست به‌صورت پوشیده نمایش داده می‌شوند.
                    </p>
                </header>

                <section
                    role="status"
                    className="rounded-xl border p-4 text-sm leading-7"
                >
                    <h2 className="font-semibold">وضعیت اتصال خارجی</h2>
                    <p className="text-muted-foreground">
                        این صفحه فقط مدیریت اطلاعات داخلی و ارجاع Secret
                        Manager را انجام می‌دهد. اتصال Secret Manager،
                        احراز هویت Self‑TSP، امضا، رمزنگاری پروتکلی و ارسال به
                        سازمان هنوز فعال نیست. کلید خصوصی یا محتوای گواهی را
                        در این فرم وارد نکنید.
                    </p>
                </section>

                {props.canManageTaxpayers ? (
                    <section className="space-y-4 rounded-xl border p-4 md:p-6">
                        <div>
                            <h2 className="text-lg font-semibold">
                                ثبت پروفایل مؤدی
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                هر پروفایل می‌تواند چند حافظه مالیاتی داشته باشد.
                            </p>
                        </div>
                        <form onSubmit={submitTaxpayer} className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="seller_legal_name">
                                    نام قانونی فروشنده
                                </Label>
                                <Input
                                    id="seller_legal_name"
                                    value={taxpayerForm.data.seller_legal_name}
                                    onChange={(event) =>
                                        taxpayerForm.setData(
                                            'seller_legal_name',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    maxLength={180}
                                />
                                <InputError message={taxpayerForm.errors.seller_legal_name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="taxpayer_identifier">
                                    شناسه مؤدی
                                </Label>
                                <Input
                                    id="taxpayer_identifier"
                                    value={taxpayerForm.data.taxpayer_identifier}
                                    onChange={(event) =>
                                        taxpayerForm.setData(
                                            'taxpayer_identifier',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="off"
                                    required
                                    maxLength={64}
                                />
                                <InputError message={taxpayerForm.errors.taxpayer_identifier} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="economic_code">
                                    کد اقتصادی (اختیاری)
                                </Label>
                                <Input
                                    id="economic_code"
                                    value={taxpayerForm.data.economic_code}
                                    onChange={(event) =>
                                        taxpayerForm.setData(
                                            'economic_code',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="off"
                                    maxLength={64}
                                />
                                <InputError message={taxpayerForm.errors.economic_code} />
                            </div>
                            <div className="flex items-end">
                                <Button type="submit" disabled={taxpayerForm.processing}>
                                    {taxpayerForm.processing
                                        ? 'در حال ثبت…'
                                        : 'ثبت پروفایل مؤدی'}
                                </Button>
                            </div>
                        </form>
                    </section>
                ) : null}

                {props.canManageMemories ? (
                    <section className="space-y-4 rounded-xl border p-4 md:p-6">
                        <div>
                            <h2 className="text-lg font-semibold">
                                افزودن حافظه مالیاتی
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                ثبت چند حافظه برای یک مؤدی مجاز است؛ شناسه
                                تکراری در محدوده همین فضای کاری رد می‌شود.
                            </p>
                        </div>
                        {props.taxpayers.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                ابتدا باید یک پروفایل مؤدی ثبت شود.
                            </p>
                        ) : (
                            <form onSubmit={submitMemory} className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="taxpayer_profile_id">
                                        مؤدی
                                    </Label>
                                    <select
                                        id="taxpayer_profile_id"
                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        value={memoryForm.data.taxpayer_profile_id}
                                        onChange={(event) =>
                                            memoryForm.setData(
                                                'taxpayer_profile_id',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        <option value="">انتخاب مؤدی</option>
                                        {props.taxpayers.map((taxpayer) => (
                                            <option
                                                key={taxpayer.id}
                                                value={String(taxpayer.id)}
                                            >
                                                {taxpayer.sellerLegalName} · {taxpayer.taxpayerIdentifierMasked ?? 'شناسه نامشخص'}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={memoryForm.errors.taxpayer_profile_id} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="branch_id">شعبه</Label>
                                    <select
                                        id="branch_id"
                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        value={memoryForm.data.branch_id}
                                        onChange={(event) =>
                                            memoryForm.setData(
                                                'branch_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {props.canManageTaxpayers ? (
                                            <option value="">کل فضای کاری</option>
                                        ) : null}
                                        {props.branches.map((branch) => (
                                            <option
                                                key={branch.id}
                                                value={String(branch.id)}
                                            >
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={memoryForm.errors.branch_id} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="fiscal_memory_identifier">
                                        شناسه حافظه مالیاتی
                                    </Label>
                                    <Input
                                        id="fiscal_memory_identifier"
                                        value={memoryForm.data.fiscal_memory_identifier}
                                        onChange={(event) =>
                                            memoryForm.setData(
                                                'fiscal_memory_identifier',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="off"
                                        required
                                        maxLength={512}
                                    />
                                    <InputError message={memoryForm.errors.fiscal_memory_identifier} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="memory_label">
                                        عنوان داخلی (اختیاری)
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
                                        maxLength={120}
                                    />
                                    <InputError message={memoryForm.errors.label} />
                                </div>
                                <div className="md:col-span-2">
                                    <Button type="submit" disabled={memoryForm.processing}>
                                        {memoryForm.processing
                                            ? 'در حال ثبت…'
                                            : 'افزودن حافظه مالیاتی'}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        پروفایل‌های مؤدی
                    </h2>
                    {props.taxpayers.length === 0 ? (
                        <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                            پروفایل مؤدی قابل‌نمایشی وجود ندارد.
                        </p>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2">
                            {props.taxpayers.map((taxpayer) => (
                                <article
                                    key={taxpayer.id}
                                    className="space-y-2 rounded-xl border p-4"
                                >
                                    <h3 className="font-semibold">
                                        {taxpayer.sellerLegalName}
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        شناسه مؤدی: {taxpayer.taxpayerIdentifierMasked ?? '—'}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        کد اقتصادی: {taxpayer.economicCodeMasked ?? '—'}
                                    </p>
                                    <div className="flex flex-wrap gap-3 text-xs text-muted-foreground">
                                        <span>وضعیت: {statusLabels[taxpayer.status] ?? taxpayer.status}</span>
                                        <span>تعداد حافظه: {taxpayer.fiscalMemoryCount}</span>
                                        {taxpayer.verifiedAt ? (
                                            <span>تأیید داخلی: {formatDate(taxpayer.verifiedAt)}</span>
                                        ) : null}
                                    </div>
                                    {props.canManageTaxpayers && (taxpayer.status === 'draft' || !taxpayer.verifiedAt) ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() => verifyTaxpayer(taxpayer.id)}
                                        >
                                            تأیید داخلی مؤدی
                                        </Button>
                                    ) : null}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        حافظه‌های مالیاتی
                    </h2>
                    {props.memories.length === 0 ? (
                        <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                            حافظه مالیاتی ثبت نشده است.
                        </p>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2">
                            {props.memories.map((memory) => (
                                <article
                                    key={memory.id}
                                    className="space-y-2 rounded-xl border p-4"
                                >
                                    <h3 className="font-semibold">
                                        {memory.label || 'حافظه مالیاتی بدون عنوان'}
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        مؤدی: {memory.sellerLegalName ?? '—'}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        شناسه: {memory.identifierMasked ?? '—'}
                                    </p>
                                    <div className="flex flex-wrap gap-3 text-xs text-muted-foreground">
                                        <span>شعبه: {memory.branchName ?? 'کل فضای کاری'}</span>
                                        <span>وضعیت: {statusLabels[memory.status] ?? memory.status}</span>
                                        <span>اعتبارنامه: {memory.credentialCount}</span>
                                        {memory.verifiedAt ? (
                                            <span>تأیید داخلی: {formatDate(memory.verifiedAt)}</span>
                                        ) : null}
                                    </div>
                                    {props.canManageTaxpayers && (memory.status === 'draft' || !memory.verifiedAt) ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() => verifyMemory(memory.id)}
                                        >
                                            تأیید داخلی حافظه
                                        </Button>
                                    ) : null}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                {props.canManageCredentials ? (
                    <section className="space-y-4 rounded-xl border p-4 md:p-6">
                        <div>
                            <h2 className="text-lg font-semibold">
                                ثبت ارجاع اعتبارنامه
                            </h2>
                            <p className="text-sm leading-6 text-muted-foreground">
                                فقط URI/ARN مربوط به Secret Manager ثبت می‌شود.
                                مقدار ارجاع پس از ذخیره دوباره نمایش داده نمی‌شود
                                و هیچ کلید خصوصی در Lenya ذخیره نمی‌شود.
                            </p>
                        </div>
                        {props.memories.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                ابتدا یک حافظه مالیاتی ایجاد کنید.
                            </p>
                        ) : (
                            <form
                                onSubmit={(event: FormEvent<HTMLFormElement>) => {
                                    event.preventDefault();
                                    const form = event.currentTarget;
                                    const memorySelect = form.elements.namedItem(
                                        'credential_memory_id',
                                    ) as HTMLSelectElement | null;
                                    const memoryId = Number(memorySelect?.value ?? 0);
                                    if (!memoryId) {
                                        credentialForm.setError(
                                            'secret_reference',
                                            'حافظه مالیاتی را انتخاب کنید.',
                                        );
                                        return;
                                    }
                                    credentialForm.post(
                                        '/workspaces/' +
                                            props.workspace.id +
                                            '/tax-invoices/registry/fiscal-memories/' +
                                            memoryId +
                                            '/credentials',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                credentialForm.reset();
                                                setNotice('ارجاع اعتبارنامه با موفقیت ثبت شد.');
                                            },
                                        },
                                    );
                                }}
                                className="grid gap-4 md:grid-cols-2"
                            >
                                <div className="space-y-2">
                                    <Label htmlFor="credential_memory_id">
                                        حافظه مالیاتی
                                    </Label>
                                    <select
                                        id="credential_memory_id"
                                        name="credential_memory_id"
                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        required
                                        defaultValue=""
                                    >
                                        <option value="">انتخاب حافظه</option>
                                        {props.memories.map((memory) => (
                                            <option
                                                key={memory.id}
                                                value={String(memory.id)}
                                            >
                                                {memory.label || 'حافظه'} · {memory.identifierMasked ?? 'شناسه پوشیده'}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="secret_provider">
                                        نام Secret Manager
                                    </Label>
                                    <Input
                                        id="secret_provider"
                                        value={credentialForm.data.secret_provider}
                                        onChange={(event) =>
                                            credentialForm.setData(
                                                'secret_provider',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        maxLength={40}
                                        placeholder="vault"
                                    />
                                    <InputError message={credentialForm.errors.secret_provider} />
                                </div>
                                <div className="space-y-2 md:col-span-2">
                                    <Label htmlFor="secret_reference">
                                        URI / ARN ارجاع Secret
                                    </Label>
                                    <Input
                                        id="secret_reference"
                                        value={credentialForm.data.secret_reference}
                                        onChange={(event) =>
                                            credentialForm.setData(
                                                'secret_reference',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="off"
                                        required
                                        maxLength={1024}
                                        placeholder="vault://path/to/secret/version"
                                    />
                                    <InputError message={credentialForm.errors.secret_reference} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="public_certificate_fingerprint">
                                        اثر انگشت گواهی (SHA-256)
                                    </Label>
                                    <Input
                                        id="public_certificate_fingerprint"
                                        value={credentialForm.data.public_certificate_fingerprint}
                                        onChange={(event) =>
                                            credentialForm.setData(
                                                'public_certificate_fingerprint',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={64}
                                        required
                                    />
                                    <InputError message={credentialForm.errors.public_certificate_fingerprint} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="certificate_serial">
                                        شماره سریال گواهی
                                    </Label>
                                    <Input
                                        id="certificate_serial"
                                        value={credentialForm.data.certificate_serial}
                                        onChange={(event) =>
                                            credentialForm.setData(
                                                'certificate_serial',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={128}
                                    />
                                    <InputError message={credentialForm.errors.certificate_serial} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="valid_from">شروع اعتبار</Label>
                                    <Input
                                        id="valid_from"
                                        type="datetime-local"
                                        value={credentialForm.data.valid_from}
                                        onChange={(event) =>
                                            credentialForm.setData(
                                                'valid_from',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={credentialForm.errors.valid_from} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="valid_until">پایان اعتبار</Label>
                                    <Input
                                        id="valid_until"
                                        type="datetime-local"
                                        value={credentialForm.data.valid_until}
                                        onChange={(event) =>
                                            credentialForm.setData(
                                                'valid_until',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={credentialForm.errors.valid_until} />
                                </div>
                                <div className="md:col-span-2">
                                    <Button type="submit" disabled={credentialForm.processing}>
                                        {credentialForm.processing
                                            ? 'در حال ثبت…'
                                            : 'ثبت ارجاع اعتبارنامه'}
                                    </Button>
                                </div>
                            </form>
                        )}
                        <div className="space-y-3">
                            <h3 className="font-semibold">سوابق اعتبارنامه</h3>
                            {props.credentials.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    هنوز ارجاع اعتبارنامه‌ای ثبت نشده است.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {props.credentials.map((credential) => (
                                        <article
                                            key={credential.id}
                                            className="grid gap-2 rounded-lg border p-3 text-sm sm:grid-cols-2"
                                        >
                                            <p>
                                                ارائه‌دهنده: {credential.secretProvider}
                                            </p>
                                            <p>
                                                حافظه: {credential.fiscalMemoryLabel ?? ('#' + credential.fiscalMemoryId)}
                                            </p>
                                            <p>
                                                شماره سریال: {credential.certificateSerial ?? '—'}
                                            </p>
                                            <p>
                                                اثر انگشت: {credential.certificateFingerprintSuffix ?? '—'}
                                            </p>
                                            <p>
                                                شروع اعتبار: {formatDate(credential.validFrom)}
                                            </p>
                                            <p>
                                                پایان اعتبار: {formatDate(credential.validUntil)}
                                            </p>
                                            <p className="text-muted-foreground">
                                                وضعیت داخلی: {statusLabels[credential.status] ?? credential.status}
                                            </p>
                                            {credential.activatedAt ? (
                                                <p className="text-muted-foreground">
                                                    فعال‌سازی: {formatDate(credential.activatedAt)}
                                                </p>
                                            ) : credential.status === 'active' ? (
                                                <p className="text-xs text-destructive sm:col-span-2">
                                                    اعتبارنامه قدیمی فاقد سابقه فعال‌سازی و تأیید گواهی است؛ استفاده از آن مسدود است. یک اعتبارنامه جدید با اثر انگشت معتبر ثبت کنید.
                                                </p>
                                            ) : null}
                                            {credential.status === 'draft' &&
                                            props.configuredCredentialProviders.includes(credential.secretProvider) ? (
                                                <div className="sm:col-span-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() => activateCredential(credential.id)}
                                                    >
                                                        بررسی گواهی و فعال‌سازی
                                                    </Button>
                                                </div>
                                            ) : null}
                                            {credential.status === 'draft' &&
                                            !props.configuredCredentialProviders.includes(credential.secretProvider) ? (
                                                <p className="text-xs text-muted-foreground sm:col-span-2">
                                                    فعال‌سازی پس از پیکربندی امن ارائه‌دهنده Secret Manager در دسترس خواهد بود.
                                                </p>
                                            ) : null}
                                            {credential.status !== 'revoked' ? (
                                                <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                                                    <select
                                                        aria-label="علت غیرفعال‌سازی اعتبارنامه"
                                                        className="h-9 rounded-md border border-input bg-background px-3 text-xs"
                                                        value={revokeReasons[credential.id] ?? 'operator_request'}
                                                        onChange={(event) =>
                                                            setRevokeReasons((current) => ({
                                                                ...current,
                                                                [credential.id]: event.target.value,
                                                            }))
                                                        }
                                                    >
                                                        <option value="operator_request">درخواست مدیر</option>
                                                        <option value="credential_compromised">احتمال افشای اعتبارنامه</option>
                                                        <option value="key_rotation">چرخش کلید</option>
                                                        <option value="certificate_expired">انقضای گواهی</option>
                                                        <option value="taxpayer_offboarding">خروج مؤدی</option>
                                                    </select>
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        onClick={() => {
                                                            if (
                                                                !window.confirm(
                                                                    'با غیرفعال‌سازی این اعتبارنامه، استفاده از آن برای امضا مسدود می‌شود. ادامه می‌دهید؟',
                                                                )
                                                            ) {
                                                                return;
                                                            }

                                                            router.post(
                                                                '/workspaces/' +
                                                                    props.workspace.id +
                                                                    '/tax-invoices/registry/credentials/' +
                                                                    credential.id +
                                                                    '/revoke',
                                                                {
                                                                    reason_code:
                                                                        revokeReasons[credential.id] ??
                                                                        'operator_request',
                                                                },
                                                                {
                                                                    preserveScroll: true,
                                                                    onSuccess: () =>
                                                                        setNotice(
                                                                            'اعتبارنامه غیرفعال شد و علت در Audit ثبت شد.',
                                                                        ),
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        غیرفعال‌سازی اعتبارنامه
                                                    </Button>
                                                </div>
                                            ) : null}
                                        </article>
                                    ))}
                                </div>
                            )}
                        </div>
                    </section>
                ) : null}
            </main>
        </>
    );
}
