import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { ArrowRight, Building2, Check, ChevronLeft, Save } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OrganizationSection from '@/components/workspaces/core/OrganizationSection';
import WorkspaceOnboardingStepper from '@/components/workspaces/core/WorkspaceOnboardingStepper';
import WorkspaceQuotaNotice from '@/components/workspaces/core/WorkspaceQuotaNotice';
import { dashboard } from '@/routes';
import type {
    Tenancy,
    WorkspaceFamilyOption,
    WorkspaceProfileOption,
} from '@/types';

type BusinessForm = {
    name: string;
    workspace_profile: string;
    optional_modules: string[];
    organization: {
        name: string;
        legal_name: string;
        business_type: string;
        industry_type: string;
        contracting_type: string;
        registration_number: string;
        tax_id: string;
        email: string;
        phone: string;
        website: string;
        country_code: string;
        province: string;
        city: string;
        address: string;
        postal_code: string;
        timezone: string;
        currency: string;
    };
};

type IndustryPackOption = {
    id: string;
    profile_id: string;
    version: string;
    name: string;
    name_en: string;
    family: string;
    description: string;
    required_modules: string[];
    optional_modules: string[];
    dependencies: {
        id: string;
        version?: string;
        minimum_version?: string;
        maximum_version?: string;
    }[];
    capabilities: string[];
    routes: string[];
    navigation: string[];
    permissions: string[];
    roles: string[];
    reports: string[];
    dashboard: string | null;
    min_platform_version: string;
    platform_compatible: boolean;
    status: 'active' | 'compatibility';
};

type ModuleOption = {
    key: string;
    label: string;
};

type CreatePageProps = {
    tenancy: Tenancy;
    workspaceProfiles: WorkspaceProfileOption[];
    workspaceFamilies: WorkspaceFamilyOption[];
    industryPacks: IndustryPackOption[];
    moduleOptions: ModuleOption[];
};

const steps = [
    'فضای کاری',
    'هویت سازمان',
    'راه‌های تماس',
    'نشانی',
    'تنظیمات محلی',
    'بازبینی',
];
const emptyOrganization: BusinessForm['organization'] = {
    name: '',
    legal_name: '',
    business_type: '',
    industry_type: '',
    contracting_type: '',
    registration_number: '',
    tax_id: '',
    email: '',
    phone: '',
    website: '',
    country_code: '',
    province: '',
    city: '',
    address: '',
    postal_code: '',
    timezone: '',
    currency: '',
};

function Field({
    id,
    label,
    value,
    onChange,
    error,
    type = 'text',
    required = false,
    placeholder,
    maxLength,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    required?: boolean;
    placeholder?: string;
    maxLength?: number;
}) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>
                {label}
                {required ? ' *' : ''}
            </Label>
            <Input
                id={id}
                type={type}
                value={value}
                required={required}
                placeholder={placeholder}
                maxLength={maxLength}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={Boolean(error)}
            />
            <InputError message={error} />
        </div>
    );
}

export default function CreateBusinessWorkspace() {
    const {
        tenancy,
        workspaceProfiles,
        workspaceFamilies,
        industryPacks,
        moduleOptions,
    } = usePage<CreatePageProps>().props;
    const subscription = tenancy.subscription;
    const quota = subscription?.businessWorkspace;
    const canCreate = quota?.canCreate ?? false;
    const { data, setData, post, processing, errors } = useForm<BusinessForm>({
        name: '',
        workspace_profile: '',
        optional_modules: [],
        organization: { ...emptyOrganization },
    });
    const selectedProfile =
        workspaceProfiles.find(
            (profile) => profile.id === data.workspace_profile,
        ) ?? null;
    const selectedFamily = selectedProfile?.family ?? 'commercial';
    const selectedPack =
        industryPacks.find(
            (pack) => pack.profile_id === selectedProfile?.id,
        ) ?? null;
    const moduleLabels = new Map(
        moduleOptions.map((module) => [module.key, module.label]),
    );
    const familyProfiles = workspaceProfiles.filter(
        (profile) =>
            profile.family === selectedFamily &&
            profile.id !== 'commercial.legacy',
    );
    const [activeStep, setActiveStep] = useState(0);
    const [quotaAcknowledged, setQuotaAcknowledged] = useState(false);
    const [localErrors, setLocalErrors] = useState<Record<string, string>>({});

    function goToStep(targetStep: number) {
        const firstMissingStep =
            !data.name.trim() || !data.workspace_profile
                ? 0
                : !data.organization.name.trim()
                  ? 1
                  : null;

        if (
            targetStep > activeStep &&
            firstMissingStep !== null &&
            targetStep > firstMissingStep
        ) {
            setLocalErrors((current) => ({
                ...current,
                ...(firstMissingStep === 0 && !data.name.trim()
                    ? { name: 'نام فضای کاری را وارد کنید.' }
                    : {}),
                ...(firstMissingStep === 0 && !data.workspace_profile
                    ? {
                          workspace_profile:
                              'خانواده و نوع فعالیت را انتخاب کنید.',
                      }
                    : {}),
                ...(firstMissingStep === 1 && !data.organization.name.trim()
                    ? { 'organization.name': 'نام سازمان را وارد کنید.' }
                    : {}),
            }));
            setActiveStep(firstMissingStep);
            return;
        }

        setActiveStep(targetStep);
    }

    function updateOrganization(
        field: keyof BusinessForm['organization'],
        value: string,
    ) {
        setData('organization', { ...data.organization, [field]: value });
    }

    function selectProfile(profileId: string) {
        const profile = workspaceProfiles.find((item) => item.id === profileId);
        if (!profile) return;

        const pack = industryPacks.find((item) => item.profile_id === profile.id);

        setQuotaAcknowledged(false);
        setData({
            ...data,
            workspace_profile: profile.id,
            optional_modules: pack?.optional_modules ?? [],
            organization: {
                ...data.organization,
                business_type: profile.business_type ?? '',
                industry_type: profile.industry_type ?? '',
                contracting_type: profile.contracting_type ?? '',
            },
        });
        setLocalErrors((current) => ({
            ...current,
            workspace_profile: '',
            'organization.business_type': '',
            'organization.industry_type': '',
            'organization.contracting_type': '',
        }));
    }

    function selectFamily(familyId: string) {
        const firstProfile = workspaceProfiles.find(
            (profile) =>
                profile.family === familyId &&
                profile.id !== 'commercial.legacy',
        );
        if (firstProfile) selectProfile(firstProfile.id);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !processing
            && canCreate
            && selectedPack?.platform_compatible
            && quotaAcknowledged
        ) {
            post('/workspaces/business', {
                preserveScroll: true,
                onError: (serverErrors) => {
                    const first = Object.keys(serverErrors)[0] ?? '';
                    if (
                        first === 'name' ||
                        first === 'workspace_profile' ||
                        first.includes('business_type') ||
                        first.includes('industry_type') ||
                        first.includes('contracting_type')
                    )
                        setActiveStep(0);
                    else if (
                        [
                            'organization.name',
                            'organization.legal_name',
                            'registration_number',
                            'tax_id',
                        ].some((key) => first.includes(key))
                    )
                        setActiveStep(1);
                    else if (
                        ['email', 'phone', 'website'].some((key) =>
                            first.includes(key),
                        )
                    )
                        setActiveStep(2);
                    else if (
                        [
                            'province',
                            'city',
                            'address',
                            'postal_code',
                            'country_code',
                        ].some((key) => first.includes(key))
                    )
                        setActiveStep(3);
                    else if (
                        ['timezone', 'currency'].some((key) =>
                            first.includes(key),
                        )
                    )
                        setActiveStep(4);
                },
            });
        }
    }

    function FieldRow({ children }: { children: ReactNode }) {
        return <div className="grid gap-4 sm:grid-cols-2">{children}</div>;
    }

    return (
        <>
            <Head title="ایجاد فضای کسب‌وکار" />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance workspace-onboarding-page mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="workspace-onboarding-hero">
                    <Button
                        variant="ghost"
                        asChild
                        className="workspace-onboarding-back mb-3"
                    >
                        <Link href={dashboard()}>
                            <ArrowRight
                                aria-hidden="true"
                                className="ml-2 size-4"
                            />
                            بازگشت به داشبورد
                        </Link>
                    </Button>
                    <span className="workspace-onboarding-eyebrow">
                        <Building2 aria-hidden="true" className="size-4" />{' '}
                        راه‌اندازی مرحله‌به‌مرحله
                    </span>
                    <h1 className="workspace-onboarding-title">
                        راه‌اندازی فضای کسب‌وکار
                    </h1>
                    <p className="workspace-onboarding-description mt-2 max-w-2xl text-sm leading-7 text-muted-foreground">
                        اطلاعات را در چند مرحله وارد کنید. تا پیش از ثبت نهایی
                        می‌توانید بین مراحل جابه‌جا شوید و اطلاعات واردشده حفظ
                        می‌شود.
                    </p>
                </header>

                <WorkspaceQuotaNotice
                    planName={subscription?.plan.name}
                    used={quota?.used ?? 0}
                    limit={quota?.limit ?? null}
                    canCreate={canCreate}
                    mode={quota?.mode ?? 'none'}
                />

                {!canCreate ? (
                    <section
                        className="workspace-onboarding-blocked rounded-2xl border p-6"
                        role="alert"
                    >
                        <h2 className="font-semibold">
                            ایجاد فضای کسب‌وکار در حال حاضر امکان‌پذیر نیست
                        </h2>
                        <p className="mt-2 text-sm leading-7 text-muted-foreground">
                            محدودیت پلن یا وضعیت اشتراک اجازه ایجاد فضای جدید را
                            نمی‌دهد. برای بررسی گزینه‌ها و شرایط سهمیه به صفحه
                            پلن‌ها بروید.
                        </p>
                        <Button asChild className="mt-4">
                            <Link href="/plans">
                                مشاهده پلن‌ها
                                <ChevronLeft className="mr-2 size-4" />
                            </Link>
                        </Button>
                    </section>
                ) : (
                    <form
                        onSubmit={submit}
                        className="workspace-onboarding-form space-y-6"
                    >
                        <WorkspaceOnboardingStepper
                            steps={steps}
                            activeStep={activeStep}
                            onStepChange={goToStep}
                        />

                        {activeStep === 0 && (
                            <OrganizationSection
                                title="اطلاعات پایه فضای کاری"
                                description="ابتدا خانواده فعالیت و سپس نوع مجموعه را انتخاب کنید."
                            >
                                <Field
                                    id="workspace-name"
                                    label="نام فضای کاری"
                                    required
                                    maxLength={150}
                                    value={data.name}
                                    onChange={(value) => {
                                        setData('name', value);
                                        setLocalErrors((current) => ({
                                            ...current,
                                            name: '',
                                        }));
                                    }}
                                    error={errors.name ?? localErrors.name}
                                    placeholder="نام قابل نمایش فضای کاری"
                                />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="workspace-family">
                                            خانواده فعالیت *
                                        </Label>
                                        <select
                                            id="workspace-family"
                                            value={selectedFamily}
                                            onChange={(event) =>
                                                selectFamily(event.target.value)
                                            }
                                            className="workspace-onboarding-select h-11 w-full rounded-lg border bg-background px-3 text-sm"
                                        >
                                            {workspaceFamilies.map((family) => (
                                                <option
                                                    key={family.id}
                                                    value={family.id}
                                                >
                                                    {family.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="workspace-profile">
                                            نوع فعالیت *
                                        </Label>
                                        <select
                                            id="workspace-profile"
                                            required
                                            value={data.workspace_profile}
                                            onChange={(event) =>
                                                selectProfile(
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.workspace_profile ??
                                                localErrors.workspace_profile,
                                            )}
                                            className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        >
                                            <option value="">
                                                نوع فعالیت را انتخاب کنید
                                            </option>
                                            {familyProfiles.map((profile) => (
                                                <option
                                                    key={profile.id}
                                                    value={profile.id}
                                                >
                                                    {profile.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={
                                                errors.workspace_profile ??
                                                localErrors.workspace_profile
                                            }
                                        />
                                    </div>
                                </div>
                                {selectedProfile && (
                                    <p className="workspace-onboarding-profile-note rounded-lg border border-dashed px-3 py-3 text-sm leading-7 text-muted-foreground">
                                        {selectedProfile.description}
                                    </p>
                                )}
                                {selectedPack && (
                                    <section
                                        aria-label="پیش‌نمایش بسته صنفی"
                                        className="rounded-xl border bg-card p-4 shadow-sm"
                                    >
                                        <header
                                            className="flex flex-wrap items-start justify-between gap-3"
                                        >
                                            <div className="min-w-0 space-y-1">
                                                <p className="text-xs font-medium text-muted-foreground">
                                                    بسته صنفی نسخه‌دار
                                                </p>
                                                <h2 className="text-base font-semibold">
                                                    {selectedPack.name}
                                                </h2>
                                                <p className="text-xs text-muted-foreground">
                                                    {selectedPack.name_en} · {selectedPack.id}
                                                </p>
                                            </div>
                                            <span
                                                className="shrink-0 rounded-full border px-3 py-1 text-xs font-medium"
                                            >
                                                نسخه {selectedPack.version}
                                            </span>
                                        </header>
                                        <p
                                            className="mt-3 text-sm leading-7 text-muted-foreground"
                                        >
                                            {selectedPack.description}
                                        </p>
                                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <p className="text-xs font-semibold">
                                                    ماژول‌های مورد نیاز
                                                </p>
                                                <div className="mt-2 flex flex-wrap gap-2">
                                                    {selectedPack.required_modules.map((module) => (
                                                        <span
                                                            key={module}
                                                            className="rounded-md border bg-background px-2 py-1 text-xs"
                                                        >
                                                            {moduleLabels.get(module) ?? module}
                                                        </span>
                                                    ))}
                                                </div>
                                            </div>
                                            <fieldset className="rounded-lg bg-muted/40 p-3">
                                                <legend className="text-xs font-semibold">
                                                    ماژول‌های اختیاری
                                                </legend>
                                                {selectedPack.optional_modules.length > 0 ? (
                                                    <div className="mt-2 space-y-3">
                                                        {selectedPack.optional_modules.map((module) => (
                                                            <label
                                                                key={module}
                                                                className="flex items-start gap-2 text-sm"
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={data.optional_modules.includes(module)}
                                                                    onChange={(event) => {
                                                                        setData(
                                                                            'optional_modules',
                                                                            event.target.checked
                                                                                ? [...data.optional_modules, module]
                                                                                : data.optional_modules.filter((item) => item !== module),
                                                                        );
                                                                    }}
                                                                    className="mt-1 size-4 rounded border-input"
                                                                />
                                                                <span className="min-w-0">
                                                                    <span className="block font-medium">
                                                                        {moduleLabels.get(module) ?? module}
                                                                    </span>
                                                                    <span className="mt-1 block text-xs text-muted-foreground">
                                                                        {module === 'branches'
                                                                            ? 'مدیریت چند شعبه و دسترسی‌های وابسته به شعب.'
                                                                            : 'در صورت نیاز در این فضای کاری فعال شود.'}
                                                                    </span>
                                                                </span>
                                                            </label>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <p className="mt-2 text-xs text-muted-foreground">
                                                        برای این بسته ماژول اختیاری ثبت نشده است.
                                                    </p>
                                                )}
                                            </fieldset>
                                            <div className="rounded-lg bg-muted/40 p-3 sm:col-span-2">
                                                <p className="text-xs font-semibold">
                                                    قابلیت‌های اعلام‌شده
                                                </p>
                                                <div className="mt-2 flex flex-wrap gap-2">
                                                    {selectedPack.capabilities.map((capability) => (
                                                        <span
                                                            key={capability}
                                                            className="rounded-md border bg-background px-2 py-1 text-xs"
                                                        >
                                                            {capability}
                                                        </span>
                                                    ))}
                                                </div>
                                            </div>
                                        </div>
                                        <details
                                            className="mt-3 rounded-lg border px-3 py-2"
                                        >
                                            <summary
                                                className="cursor-pointer text-xs font-semibold"
                                            >
                                                جزئیات اتصال به امکانات Lenya
                                            </summary>
                                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                                {([
                                                    ['مسیرها', selectedPack.routes],
                                                    ['ناوبری', selectedPack.navigation],
                                                    ['مجوزها', selectedPack.permissions],
                                                    ['نقش‌ها', selectedPack.roles],
                                                    ['گزارش‌ها', selectedPack.reports],
                                                ] as [string, string[]][]).map(
                                                    ([label, values]) => (
                                                    <div key={label}>
                                                        <p className="text-xs font-semibold">
                                                            {label}
                                                        </p>
                                                        <div className="mt-1 flex flex-wrap gap-1">
                                                            {values.map((value) => (
                                                                <span
                                                                    key={value}
                                                                    className="max-w-full break-all rounded border bg-background px-2 py-1 text-[11px] text-muted-foreground"
                                                                >
                                                                    {value}
                                                                </span>
                                                            ))}
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        </details>
                                        <footer
                                            className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                                        >
                                            <span>
                                                حداقل نسخه پلتفرم: {selectedPack.min_platform_version}
                                            </span>
                                            {selectedPack.status === 'compatibility' && (
                                                <span className="rounded-md border px-2 py-1">
                                                    بسته سازگاری برای فضای کاری قدیمی
                                                </span>
                                            )}
                                        </footer>
                                        {!selectedPack.platform_compatible && (
                                            <p
                                                role="alert"
                                                className="mt-3 rounded-lg border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                                            >
                                                این بسته به نسخه جدیدتری از Lenya نیاز دارد؛ تا ارتقای پلتفرم امکان ساخت این فضای کاری وجود ندارد.
                                            </p>
                                        )}
                                    </section>
                                )}
                            </OrganizationSection>
                        )}

                        {activeStep === 1 && (
                            <OrganizationSection
                                title="اطلاعات هویتی سازمان"
                                description="مشخصات عمومی و حقوقی سازمان را ثبت کنید."
                            >
                                <FieldRow>
                                    <Field
                                        id="organization-name"
                                        label="نام سازمان"
                                        required
                                        maxLength={150}
                                        value={data.organization.name}
                                        onChange={(value) => {
                                            updateOrganization('name', value);
                                            setLocalErrors((current) => ({
                                                ...current,
                                                'organization.name': '',
                                            }));
                                        }}
                                        error={
                                            errors['organization.name'] ??
                                            localErrors['organization.name']
                                        }
                                    />
                                    <Field
                                        id="legal-name"
                                        label="نام حقوقی"
                                        maxLength={200}
                                        value={data.organization.legal_name}
                                        onChange={(value) =>
                                            updateOrganization(
                                                'legal_name',
                                                value,
                                            )
                                        }
                                        error={
                                            errors['organization.legal_name']
                                        }
                                    />
                                    <div className="space-y-2">
                                        <Label>نوع فعالیت</Label>
                                        <div className="flex min-h-10 items-center rounded-md border border-input bg-muted/40 px-3 text-sm">
                                            {selectedProfile?.name ??
                                                'ابتدا نوع فعالیت را انتخاب کنید'}
                                        </div>
                                        <InputError
                                            message={
                                                errors[
                                                    'organization.business_type'
                                                ] ??
                                                errors[
                                                    'organization.industry_type'
                                                ] ??
                                                errors[
                                                    'organization.contracting_type'
                                                ]
                                            }
                                        />
                                    </div>
                                    <Field
                                        id="registration-number"
                                        label="شماره ثبت"
                                        maxLength={100}
                                        value={
                                            data.organization
                                                .registration_number
                                        }
                                        onChange={(value) =>
                                            updateOrganization(
                                                'registration_number',
                                                value,
                                            )
                                        }
                                        error={
                                            errors[
                                                'organization.registration_number'
                                            ]
                                        }
                                    />
                                    <Field
                                        id="tax-id"
                                        label="شناسه مالیاتی"
                                        maxLength={100}
                                        value={data.organization.tax_id}
                                        onChange={(value) =>
                                            updateOrganization('tax_id', value)
                                        }
                                        error={errors['organization.tax_id']}
                                    />
                                </FieldRow>
                            </OrganizationSection>
                        )}

                        {activeStep === 2 && (
                            <OrganizationSection
                                title="راه‌های تماس"
                                description="اطلاعات تماس برای ارتباطات سازمانی."
                            >
                                <FieldRow>
                                    <Field
                                        id="organization-phone"
                                        label="تلفن"
                                        maxLength={30}
                                        value={data.organization.phone}
                                        onChange={(value) =>
                                            updateOrganization('phone', value)
                                        }
                                        error={errors['organization.phone']}
                                    />
                                    <Field
                                        id="organization-email"
                                        label="ایمیل"
                                        type="email"
                                        maxLength={150}
                                        value={data.organization.email}
                                        onChange={(value) =>
                                            updateOrganization('email', value)
                                        }
                                        error={errors['organization.email']}
                                    />
                                    <Field
                                        id="organization-website"
                                        label="وب‌سایت"
                                        type="url"
                                        maxLength={255}
                                        value={data.organization.website}
                                        onChange={(value) =>
                                            updateOrganization('website', value)
                                        }
                                        error={errors['organization.website']}
                                        placeholder="https://..."
                                    />
                                </FieldRow>
                            </OrganizationSection>
                        )}

                        {activeStep === 3 && (
                            <OrganizationSection
                                title="نشانی سازمان"
                                description="نشانی را مطابق اطلاعات رسمی سازمان وارد کنید."
                            >
                                <FieldRow>
                                    <Field
                                        id="country-code"
                                        label="کد کشور (دو حرفی)"
                                        maxLength={2}
                                        value={data.organization.country_code}
                                        onChange={(value) =>
                                            updateOrganization(
                                                'country_code',
                                                value.toUpperCase(),
                                            )
                                        }
                                        error={
                                            errors['organization.country_code']
                                        }
                                    />
                                    <Field
                                        id="province"
                                        label="استان / ایالت"
                                        maxLength={100}
                                        value={data.organization.province}
                                        onChange={(value) =>
                                            updateOrganization(
                                                'province',
                                                value,
                                            )
                                        }
                                        error={errors['organization.province']}
                                    />
                                    <Field
                                        id="city"
                                        label="شهر"
                                        maxLength={100}
                                        value={data.organization.city}
                                        onChange={(value) =>
                                            updateOrganization('city', value)
                                        }
                                        error={errors['organization.city']}
                                    />
                                    <Field
                                        id="postal-code"
                                        label="کد پستی"
                                        maxLength={20}
                                        value={data.organization.postal_code}
                                        onChange={(value) =>
                                            updateOrganization(
                                                'postal_code',
                                                value,
                                            )
                                        }
                                        error={
                                            errors['organization.postal_code']
                                        }
                                    />
                                </FieldRow>
                                <div className="space-y-2">
                                    <Label htmlFor="organization-address">
                                        نشانی کامل
                                    </Label>
                                    <textarea
                                        id="organization-address"
                                        rows={4}
                                        maxLength={1000}
                                        value={data.organization.address}
                                        onChange={(event) =>
                                            updateOrganization(
                                                'address',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors['organization.address'],
                                        )}
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    />
                                    <InputError
                                        message={errors['organization.address']}
                                    />
                                </div>
                            </OrganizationSection>
                        )}

                        {activeStep === 4 && (
                            <OrganizationSection
                                title="تنظیمات محلی"
                                description="این مقادیر را فقط در صورت اطلاع دقیق وارد کنید؛ هیچ مقدار پیش‌فرضی به فرم تحمیل نشده است."
                            >
                                <FieldRow>
                                    <Field
                                        id="timezone"
                                        label="منطقه زمانی"
                                        maxLength={64}
                                        value={data.organization.timezone}
                                        onChange={(value) =>
                                            updateOrganization(
                                                'timezone',
                                                value,
                                            )
                                        }
                                        error={errors['organization.timezone']}
                                        placeholder="مثلاً نام منطقه زمانی IANA"
                                    />
                                    <Field
                                        id="currency"
                                        label="واحد پول (سه حرفی)"
                                        maxLength={3}
                                        value={data.organization.currency}
                                        onChange={(value) =>
                                            updateOrganization(
                                                'currency',
                                                value.toUpperCase(),
                                            )
                                        }
                                        error={errors['organization.currency']}
                                        placeholder="کد ارز مطابق استاندارد"
                                    />
                                </FieldRow>
                            </OrganizationSection>
                        )}

                        {activeStep === 5 && (
                            <OrganizationSection
                                title="بازبینی نهایی"
                                description="پیش از ثبت، خلاصه اطلاعات را بررسی کنید. با انتخاب بازگشت می‌توانید هر بخش را اصلاح کنید."
                            >
                                <dl className="workspace-onboarding-review grid gap-3 sm:grid-cols-2">
                                    {[
                                        ['نام فضای کاری', data.name],
                                        ['نام سازمان', data.organization.name],
                                        [
                                            'نام حقوقی',
                                            data.organization.legal_name,
                                        ],
                                        [
                                            'خانواده فعالیت',
                                            workspaceFamilies.find(
                                                (family) =>
                                                    family.id ===
                                                    selectedProfile?.family,
                                            )?.name ?? '',
                                        ],
                                        [
                                            'نوع فعالیت',
                                            selectedProfile?.name ?? '',
                                        ],
                                        [
                                            'ماژول‌های اختیاری',
                                            data.optional_modules.length > 0
                                                ? data.optional_modules.map((module) => moduleLabels.get(module) ?? module).join('، ')
                                                : 'هیچ‌کدام',
                                        ],
                                        [
                                            'شماره ثبت',
                                            data.organization
                                                .registration_number,
                                        ],
                                        [
                                            'شناسه مالیاتی',
                                            data.organization.tax_id,
                                        ],
                                        ['تلفن', data.organization.phone],
                                        ['ایمیل', data.organization.email],
                                        ['وب‌سایت', data.organization.website],
                                        [
                                            'کد کشور',
                                            data.organization.country_code,
                                        ],
                                        [
                                            'استان / ایالت',
                                            data.organization.province,
                                        ],
                                        ['شهر', data.organization.city],
                                        ['نشانی', data.organization.address],
                                        [
                                            'کد پستی',
                                            data.organization.postal_code,
                                        ],
                                        [
                                            'منطقه زمانی',
                                            data.organization.timezone,
                                        ],
                                        [
                                            'واحد پول',
                                            data.organization.currency,
                                        ],
                                    ].map(([label, value]) => (
                                        <div
                                            key={label}
                                            className="workspace-onboarding-review-item min-w-0 rounded-lg p-3"
                                        >
                                            <dt className="text-xs text-muted-foreground">
                                                {label}
                                            </dt>
                                            <dd className="mt-1 text-sm font-medium break-words">
                                                {value || 'وارد نشده'}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                                {selectedPack && (
                                    <section
                                        aria-label="بازبینی بسته صنفی و وابستگی‌ها"
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <header>
                                            <h3 className="font-semibold">
                                                خلاصه بسته و امکانات فعال
                                            </h3>
                                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                                این خلاصه بر اساس مانیفست معتبر سمت سرور تهیه شده است.
                                            </p>
                                        </header>
                                        <dl className="grid gap-3 sm:grid-cols-2">
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    بسته و نسخه
                                                </dt>
                                                <dd className="mt-1 text-sm font-medium">
                                                    {selectedPack.name} · {selectedPack.version}
                                                </dd>
                                            </div>
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    حداقل نسخه پلتفرم
                                                </dt>
                                                <dd className="mt-1 text-sm font-medium">
                                                    {selectedPack.min_platform_version}
                                                    {selectedPack.platform_compatible
                                                        ? ' · سازگار'
                                                        : ' · نیازمند ارتقا'}
                                                </dd>
                                            </div>
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    ماژول‌های الزامی
                                                </dt>
                                                <dd className="mt-1 text-sm">
                                                    {selectedPack.required_modules.length > 0
                                                        ? selectedPack.required_modules.map((module) => moduleLabels.get(module) ?? module).join('، ')
                                                        : 'موردی ثبت نشده است'}
                                                </dd>
                                            </div>
                                            <div className="rounded-lg bg-muted/40 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    ماژول‌های اختیاری انتخاب‌شده
                                                </dt>
                                                <dd className="mt-1 text-sm">
                                                    {data.optional_modules.length > 0
                                                        ? data.optional_modules.map((module) => moduleLabels.get(module) ?? module).join('، ')
                                                        : 'هیچ‌کدام'}
                                                </dd>
                                            </div>
                                        </dl>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs font-semibold">
                                                وابستگی‌های بین‌بسته‌ای
                                            </p>
                                            {selectedPack.dependencies.length > 0 ? (
                                                <ul className="mt-2 space-y-2">
                                                    {selectedPack.dependencies.map((dependency) => {
                                                        const dependencyPack = industryPacks.find(
                                                            (pack) => pack.id === dependency.id,
                                                        );
                                                        const constraint = dependency.version
                                                            ? `نسخه دقیق ${dependency.version}`
                                                            : `از ${dependency.minimum_version} تا پیش از ${dependency.maximum_version}`;

                                                        return (
                                                            <li key={dependency.id} className="text-sm">
                                                                <span className="font-medium">
                                                                    {dependencyPack?.name ?? dependency.id}
                                                                </span>
                                                                <span className="text-muted-foreground">
                                                                    {' '}· {constraint}
                                                                    {dependencyPack
                                                                        ? ` · نسخه موجود ${dependencyPack.version}`
                                                                        : ' · اعتبارسنجی وابستگی در رجیستری سمت سرور انجام می‌شود'}
                                                                </span>
                                                            </li>
                                                        );
                                                    })}
                                                </ul>
                                            ) : (
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    برای این بسته وابستگی به بسته صنفی دیگری در مانیفست ثبت نشده است.
                                                </p>
                                            )}
                                        </div>
                                    </section>
                                )}
                                <section
                                    aria-label="تأیید سهمیه پلن"
                                    className="space-y-3 rounded-xl border p-4"
                                >
                                    <header>
                                        <h3 className="font-semibold">
                                            وضعیت پلن و ظرفیت ایجاد فضای کسب‌وکار
                                        </h3>
                                        <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                            این وضعیت پیش‌نمایش فعلی اشتراک است؛ سهمیه و اعتبار اشتراک هنگام ثبت نیز در سمت سرور و داخل تراکنش دوباره بررسی می‌شود.
                                        </p>
                                    </header>
                                    <WorkspaceQuotaNotice
                                        planName={subscription?.plan.name}
                                        used={quota?.used ?? 0}
                                        limit={quota?.limit ?? null}
                                        canCreate={canCreate}
                                        mode={quota?.mode ?? 'none'}
                                    />
                                    <dl className="grid gap-3 sm:grid-cols-2">
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <dt className="text-xs text-muted-foreground">
                                                پلن فعال
                                            </dt>
                                            <dd className="mt-1 text-sm font-medium">
                                                {subscription?.plan.name ?? 'اشتراک فعال پیدا نشد'}
                                            </dd>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <dt className="text-xs text-muted-foreground">
                                                ظرفیت فعلی
                                            </dt>
                                            <dd className="mt-1 text-sm font-medium">
                                                {quota?.mode === 'multi'
                                                    ? `${(quota?.used ?? 0).toLocaleString('fa-IR')} فضای ساخته‌شده · بدون سقف عددی`
                                                    : quota?.limit === null || quota?.limit === undefined
                                                      ? 'سقف عددی در اطلاعات پلن مشخص نشده است'
                                                      : `${(quota?.used ?? 0).toLocaleString('fa-IR')} از ${quota.limit.toLocaleString('fa-IR')} فضای مجاز`}
                                            </dd>
                                        </div>
                                    </dl>
                                    <label className="flex items-start gap-3 rounded-lg border p-3 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={quotaAcknowledged}
                                            onChange={(event) => setQuotaAcknowledged(event.target.checked)}
                                            className="mt-1 size-4 shrink-0 rounded border-input"
                                            required
                                        />
                                        <span className="leading-6">
                                            وضعیت پلن و ظرفیت نمایش‌داده‌شده را بررسی کردم و تأیید می‌کنم. می‌دانم که هنگام ثبت، اعتبار اشتراک و سهمیه جاری دوباره در سرور کنترل می‌شود.
                                        </span>
                                    </label>
                                    {!quotaAcknowledged && (
                                        <p className="text-xs text-muted-foreground">
                                            برای فعال‌شدن ثبت نهایی، تأیید این بخش لازم است.
                                        </p>
                                    )}
                                </section>
                                {Object.keys(errors).length > 0 && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        برخی اطلاعات نیاز به اصلاح دارند. به مرحله
                                        دارای خطا بازگردید.
                                    </p>
                                )}
                            </OrganizationSection>
                        )}

                        <div className="workspace-onboarding-actions flex flex-col-reverse justify-between gap-3 sm:flex-row">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setActiveStep((step) =>
                                        Math.max(0, step - 1),
                                    )
                                }
                                disabled={activeStep === 0}
                            >
                                مرحله قبل
                            </Button>
                            {activeStep < steps.length - 1 ? (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        goToStep(
                                            Math.min(
                                                steps.length - 1,
                                                activeStep + 1,
                                            ),
                                        )
                                    }
                                >
                                    مرحله بعد
                                    <ChevronLeft
                                        aria-hidden="true"
                                        className="mr-2 size-4"
                                    />
                                </Button>
                            ) : (
                                <Button
                                    type="submit"
                                    disabled={
                                        processing
                                        || !selectedPack?.platform_compatible
                                        || !canCreate
                                        || !quotaAcknowledged
                                    }
                                >
                                    {processing
                                        ? 'در حال ثبت اطلاعات...'
                                        : 'ثبت فضای کسب‌وکار'}
                                    {processing ? null : (
                                        <>
                                            <Save
                                                aria-hidden="true"
                                                className="mr-2 size-4"
                                            />
                                            <Check
                                                aria-hidden="true"
                                                className="mr-1 size-4"
                                            />
                                        </>
                                    )}
                                </Button>
                            )}
                        </div>
                        <div className="workspace-onboarding-progress text-center text-xs text-muted-foreground">
                            مرحله {(activeStep + 1).toLocaleString('fa-IR')} از{' '}
                            {steps.length.toLocaleString('fa-IR')}
                        </div>
                    </form>
                )}
            </div>
        </>
    );
}
