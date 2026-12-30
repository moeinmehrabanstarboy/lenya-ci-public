import { Head, Link, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { ArrowLeft, ArrowRight, Boxes, Palette, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OrganizationSection from '@/components/workspaces/core/OrganizationSection';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';

type Organization = {
    id: number;
    name: string;
    legal_name: string | null;
    business_type: string | null;
    registration_number: string | null;
    tax_id: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
    country_code: string | null;
    province: string | null;
    city: string | null;
    address: string | null;
    postal_code: string | null;
    timezone: string | null;
    currency: string | null;
    currency_precision: number;
    rounding_mode: 'half_up' | 'half_even' | 'down' | 'up';
    status: string;
};

type Props = {
    workspace: { id: number; name: string };
    organization: Organization;
};
type OrganizationForm = Omit<Organization, 'id'>;
type TextOrganizationField = Exclude<
    keyof OrganizationForm,
    'currency_precision' | 'rounding_mode'
>;

const businessTypeOptions = [
    { value: 'retail', label: 'فروشگاه' },
    { value: 'restaurant', label: 'رستوران' },
    { value: 'cafe', label: 'کافه' },
    { value: 'gaming_center', label: 'گیم‌نت' },
    { value: 'hotel', label: 'هتل' },
    { value: 'guest_house', label: 'اقامتگاه' },
];
const legacyBusinessTypeAliases: Record<string, string> = {
    gaming: 'gaming_center',
    game_net: 'gaming_center',
    'game-net': 'gaming_center',
    'گیم نت': 'gaming_center',
    گیم‌نت: 'gaming_center',
    hospitality: 'hotel',
    accommodation: 'hotel',
    lodging: 'hotel',
    resort: 'hotel',
    hotel_guesthouse: 'hotel',
    guesthouse: 'guest_house',
    هتل: 'hotel',
    اقامتگاه: 'guest_house',
    'هتل و اقامتگاه': 'hotel',
};

function businessTypeLabel(value: string): string {
    const canonical = legacyBusinessTypeAliases[value] ?? value;
    return (
        businessTypeOptions.find((option) => option.value === canonical)
            ?.label ?? value
    );
}

const fields: {
    name: TextOrganizationField;
    label: string;
    type?: string;
    group: 'identity' | 'contact' | 'address' | 'locale';
    required?: boolean;
    maxLength?: number;
}[] = [
    {
        name: 'name',
        label: 'نام سازمان',
        group: 'identity',
        required: true,
        maxLength: 150,
    },
    {
        name: 'legal_name',
        label: 'نام حقوقی',
        group: 'identity',
        maxLength: 200,
    },
    {
        name: 'business_type',
        label: 'نوع فعالیت',
        group: 'identity',
        required: true,
        maxLength: 50,
    },
    {
        name: 'registration_number',
        label: 'شماره ثبت',
        group: 'identity',
        maxLength: 100,
    },
    {
        name: 'tax_id',
        label: 'شناسه مالیاتی',
        group: 'identity',
        maxLength: 100,
    },
    { name: 'phone', label: 'تلفن', group: 'contact', maxLength: 30 },
    {
        name: 'email',
        label: 'ایمیل',
        type: 'email',
        group: 'contact',
        maxLength: 150,
    },
    {
        name: 'website',
        label: 'وب‌سایت',
        type: 'url',
        group: 'contact',
        maxLength: 255,
    },
    {
        name: 'country_code',
        label: 'کد کشور (دو حرفی)',
        group: 'address',
        maxLength: 2,
    },
    {
        name: 'province',
        label: 'استان / ایالت',
        group: 'address',
        maxLength: 100,
    },
    { name: 'city', label: 'شهر', group: 'address', maxLength: 100 },
    { name: 'postal_code', label: 'کد پستی', group: 'address', maxLength: 20 },
    { name: 'timezone', label: 'منطقه زمانی', group: 'locale', maxLength: 64 },
    {
        name: 'currency',
        label: 'واحد پول (سه حرفی)',
        group: 'locale',
        maxLength: 3,
    },
];

export default function EditOrganization({ workspace, organization }: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm<OrganizationForm>({
        name: organization.name ?? '',
        legal_name: organization.legal_name ?? '',
        business_type: organization.business_type ?? '',
        registration_number: organization.registration_number ?? '',
        tax_id: organization.tax_id ?? '',
        email: organization.email ?? '',
        phone: organization.phone ?? '',
        website: organization.website ?? '',
        country_code: organization.country_code ?? '',
        province: organization.province ?? '',
        city: organization.city ?? '',
        address: organization.address ?? '',
        postal_code: organization.postal_code ?? '',
        timezone: organization.timezone ?? '',
        currency: organization.currency ?? '',
        currency_precision: organization.currency_precision ?? 2,
        rounding_mode: organization.rounding_mode ?? 'half_up',
        status: organization.status ?? 'active',
    });
    const validation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(
                    locale,
                    'workspace.create.field.organizationName',
                ),
                required: true,
                maxLength: 150,
            },
            legal_name: {
                label: translate(locale, 'workspace.create.field.legalName'),
                maxLength: 200,
            },
            business_type: {
                label: translate(locale, 'workspace.create.field.businessType'),
                required: true,
                maxLength: 50,
            },
            registration_number: {
                label: translate(
                    locale,
                    'workspace.create.field.registrationNumber',
                ),
                maxLength: 100,
            },
            tax_id: {
                label: translate(locale, 'workspace.create.field.taxId'),
                maxLength: 100,
            },
            email: {
                label: translate(locale, 'workspace.create.field.email'),
                type: 'email',
                maxLength: 150,
            },
            phone: {
                label: translate(locale, 'workspace.create.field.phone'),
                maxLength: 30,
            },
            website: {
                label: translate(locale, 'workspace.create.field.website'),
                maxLength: 255,
            },
            country_code: {
                label: translate(locale, 'workspace.create.field.countryCode'),
                minLength: 2,
                maxLength: 2,
            },
            province: {
                label: translate(locale, 'workspace.create.field.province'),
                maxLength: 100,
            },
            city: {
                label: translate(locale, 'workspace.create.field.city'),
                maxLength: 100,
            },
            address: {
                label: translate(locale, 'workspace.create.field.address'),
                maxLength: 1000,
            },
            postal_code: {
                label: translate(locale, 'workspace.create.field.postalCode'),
                maxLength: 20,
            },
            currency: {
                label: translate(locale, 'workspace.create.field.currency'),
                minLength: 3,
                maxLength: 3,
            },
            currency_precision: {
                label: 'تعداد رقم اعشار ارز',
                type: 'number',
                integer: true,
                required: true,
                min: 0,
                max: 4,
            },
        },
        locale,
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#organization-update-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        if (form.data.status !== organization.status) {
            const confirmation =
                form.data.status === 'inactive'
                    ? 'سازمان «' +
                      organization.name +
                      '» غیرفعال شود؟ ممکن است عملیات جدید سازمان و شعب آن محدود شود.'
                    : 'سازمان «' + organization.name + '» دوباره فعال شود؟';

            if (!window.confirm(confirmation)) return;
        }

        form.put('/organizations/' + organization.id, {
            preserveScroll: true,
            onSuccess: () => validation.clearErrors(),
            onError: () => {
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#organization-update-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    }

    function renderFields(
        group: 'identity' | 'contact' | 'address' | 'locale',
    ) {
        return fields
            .filter((field) => field.group === group)
            .map((field) => (
                <div key={field.name} className="space-y-2">
                    <Label htmlFor={field.name}>{field.label}</Label>
                    {field.name === 'business_type' ? (
                        <select
                            id={field.name}
                            required={field.required}
                            value={form.data.business_type ?? ''}
                            onChange={(event) => {
                                form.setData(
                                    'business_type',
                                    event.target.value,
                                );
                                form.clearErrors('business_type');
                                validation.clearFieldError('business_type');
                            }}
                            onBlur={() =>
                                validation.validateField('business_type')
                            }
                            aria-invalid={Boolean(
                                form.errors.business_type ??
                                validation.errors.business_type,
                            )}
                            aria-describedby={
                                form.errors.business_type ||
                                validation.errors.business_type
                                    ? 'business_type-error'
                                    : undefined
                            }
                            className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            {!businessTypeOptions.some(
                                (option) =>
                                    option.value === form.data.business_type,
                            ) &&
                                form.data.business_type && (
                                    <option value={form.data.business_type}>
                                        {businessTypeLabel(
                                            form.data.business_type,
                                        ) === form.data.business_type
                                            ? `نوع قدیمی: ${form.data.business_type}`
                                            : businessTypeLabel(
                                                  form.data.business_type,
                                              )}
                                    </option>
                                )}
                            {businessTypeOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    ) : (
                        <Input
                            id={field.name}
                            type={field.type ?? 'text'}
                            required={field.required}
                            maxLength={field.maxLength}
                            value={form.data[field.name] ?? ''}
                            onChange={(event) => {
                                form.setData(field.name, event.target.value);
                                form.clearErrors(field.name);
                                validation.clearFieldError(field.name);
                            }}
                            onBlur={() => validation.validateField(field.name)}
                            aria-invalid={Boolean(
                                form.errors[field.name] ??
                                validation.errors[field.name],
                            )}
                            aria-describedby={
                                form.errors[field.name] ||
                                validation.errors[field.name]
                                    ? `${field.name}-error`
                                    : undefined
                            }
                        />
                    )}
                    <InputError
                        id={`${field.name}-error`}
                        role="alert"
                        message={
                            form.errors[field.name] ??
                            validation.errors[field.name]
                        }
                    />
                </div>
            ));
    }

    return (
        <>
            <Head title="پروفایل فضای کاری" />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--organization workspace-organization-page mx-auto max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>پروفایل فضای کاری</>}
                    description={
                        <>
                            اطلاعات هویتی و تنظیمات اصلی فضای کاری {workspace.name}
                            را از یک مسیر مدیریت کنید.
                        </>
                    }
                    backAction={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/dashboard">
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="ml-2 size-4"
                                    />
                                    بازگشت
                                </Link>
                            </Button>
                        </>
                    }
                    dataTourTarget="workspace-organization-overview"
                ></PageContextHeader>

                <section
                    id="workspace-profile-management"
                    aria-labelledby="workspace-profile-management-title"
                    className="relative isolate overflow-hidden rounded-[1.75rem] border border-border/70 bg-card shadow-sm"
                >
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-x-0 top-0 h-32 bg-gradient-to-l from-primary/10 via-transparent to-violet-500/10"
                    />
                    <div className="relative space-y-5 p-4 sm:p-6">
                        <div className="space-y-1">
                            <p className="text-xs font-semibold tracking-wide text-primary">
                                WORKSPACE PROFILE
                            </p>
                            <h2
                                id="workspace-profile-management-title"
                                className="text-lg font-bold tracking-tight text-foreground"
                            >
                                مدیریت هویت و امکانات کسب‌وکار
                            </h2>
                            <p className="max-w-2xl text-sm leading-6 text-muted-foreground">
                                ظاهر برند و قابلیت‌های تخصصی فضای کاری را از
                                این بخش مدیریت کنید.
                            </p>
                        </div>

                        <div className="grid gap-3 md:grid-cols-2">
                            <Link
                                href={`/workspaces/${workspace.id}/branding`}
                                className="group flex min-h-36 items-center gap-4 rounded-2xl border border-border/70 bg-background/85 p-4 text-start shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            >
                                <span className="grid size-12 shrink-0 place-items-center rounded-2xl border border-primary/15 bg-primary/10 text-primary transition-colors group-hover:bg-primary/15">
                                    <Palette aria-hidden="true" className="size-6" />
                                </span>
                                <span className="min-w-0 flex-1 space-y-1">
                                    <span className="block font-semibold text-foreground">
                                        هویت برند
                                    </span>
                                    <span className="block text-sm leading-6 text-muted-foreground">
                                        نام نمایشی، نشان و اطلاعاتی که برند
                                        کسب‌وکار شما را معرفی می‌کنند.
                                    </span>
                                    <span className="inline-flex items-center gap-2 pt-2 text-sm font-semibold text-primary">
                                        مدیریت هویت برند
                                        <ArrowLeft
                                            aria-hidden="true"
                                            className="size-4 transition-transform group-hover:-translate-x-1"
                                        />
                                    </span>
                                </span>
                            </Link>

                            <Link
                                href={`/workspaces/${workspace.id}/industry-pack`}
                                className="group flex min-h-36 items-center gap-4 rounded-2xl border border-border/70 bg-background/85 p-4 text-start shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            >
                                <span className="grid size-12 shrink-0 place-items-center rounded-2xl border border-violet-500/15 bg-violet-500/10 text-violet-600 dark:text-violet-300 transition-colors group-hover:bg-violet-500/15">
                                    <Boxes aria-hidden="true" className="size-6" />
                                </span>
                                <span className="min-w-0 flex-1 space-y-1">
                                    <span className="block font-semibold text-foreground">
                                        بسته تخصصی فعالیت
                                    </span>
                                    <span className="block text-sm leading-6 text-muted-foreground">
                                        ماژول‌ها، تنظیمات و قابلیت‌های متناسب
                                        با حوزه فعالیت فضای کاری.
                                    </span>
                                    <span className="inline-flex items-center gap-2 pt-2 text-sm font-semibold text-primary">
                                        مدیریت بسته تخصصی
                                        <ArrowLeft
                                            aria-hidden="true"
                                            className="size-4 transition-transform group-hover:-translate-x-1"
                                        />
                                    </span>
                                </span>
                            </Link>
                        </div>
                    </div>
                </section>

                <form
                    id="organization-update-form"
                    noValidate
                    onSubmit={submit}
                    className="workspace-organization-form space-y-5"
                >
                    <OrganizationSection
                        tourTarget="organization-identity"
                        title="اطلاعات هویتی و حقوقی"
                        description="اطلاعات رسمی سازمان؛ فقط فیلدهای موجود در قرارداد فعلی ارسال می‌شوند."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            {renderFields('identity')}
                        </div>
                    </OrganizationSection>

                    <OrganizationSection
                        tourTarget="organization-contact"
                        title="راه‌های تماس"
                        description="اطلاعات ارتباطی سازمان."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            {renderFields('contact')}
                        </div>
                    </OrganizationSection>

                    <OrganizationSection
                        tourTarget="organization-address"
                        title="نشانی"
                        description="نشانی محل فعالیت سازمان."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            {renderFields('address')}
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="address">نشانی کامل</Label>
                            <textarea
                                id="address"
                                rows={4}
                                maxLength={1000}
                                value={form.data.address ?? ''}
                                onChange={(event) => {
                                    form.setData('address', event.target.value);
                                    form.clearErrors('address');
                                    validation.clearFieldError('address');
                                }}
                                onBlur={() =>
                                    validation.validateField('address')
                                }
                                aria-invalid={Boolean(
                                    form.errors.address ??
                                    validation.errors.address,
                                )}
                                aria-describedby={
                                    form.errors.address ||
                                    validation.errors.address
                                        ? 'address-error'
                                        : undefined
                                }
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            />
                            <InputError
                                id="address-error"
                                role="alert"
                                message={
                                    form.errors.address ??
                                    validation.errors.address
                                }
                            />
                        </div>
                    </OrganizationSection>

                    <OrganizationSection
                        tourTarget="organization-local-settings"
                        title="تنظیمات محلی و سیاست پولی"
                        description="منطقه زمانی، ارز مبنا، دقت اعشار و روش گردکردن اسناد مالی."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            {renderFields('locale')}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="currency_precision">
                                    تعداد رقم اعشار ارز
                                </Label>
                                <input
                                    id="currency_precision"
                                    type="number"
                                    min={0}
                                    max={4}
                                    step={1}
                                    value={form.data.currency_precision}
                                    onChange={(event) => {
                                        form.setData(
                                            'currency_precision',
                                            Number(event.target.value),
                                        );
                                        form.clearErrors('currency_precision');
                                        validation.clearFieldError(
                                            'currency_precision',
                                        );
                                    }}
                                    onBlur={() =>
                                        validation.validateField(
                                            'currency_precision',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.currency_precision ??
                                        validation.errors.currency_precision,
                                    )}
                                    aria-describedby={
                                        form.errors.currency_precision ||
                                        validation.errors.currency_precision
                                            ? 'currency-precision-error'
                                            : undefined
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                />
                                <InputError
                                    id="currency-precision-error"
                                    role="alert"
                                    message={
                                        form.errors.currency_precision ??
                                        validation.errors.currency_precision
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="rounding_mode">
                                    روش گردکردن
                                </Label>
                                <select
                                    id="rounding_mode"
                                    value={form.data.rounding_mode}
                                    onChange={(event) =>
                                        form.setData(
                                            'rounding_mode',
                                            event.target
                                                .value as OrganizationForm['rounding_mode'],
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.rounding_mode,
                                    )}
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="half_up">نیم به بالا</option>
                                    <option value="half_even">
                                        نیم به زوج
                                    </option>
                                    <option value="down">به سمت صفر</option>
                                    <option value="up">دور از صفر</option>
                                </select>
                                <InputError
                                    message={form.errors.rounding_mode}
                                />
                            </div>
                        </div>
                        <p className="text-xs leading-5 text-muted-foreground">
                            تغییر این سیاست فقط روی اسناد جدید اثر می‌گذارد؛ نرخ
                            و مقادیر اسناد ثبت‌شده تغییر نمی‌کنند.
                        </p>
                    </OrganizationSection>

                    <OrganizationSection
                        tourTarget="organization-status"
                        title="وضعیت سازمان"
                        description="تغییر وضعیت با همان فیلد فعلی Backend انجام می‌شود."
                    >
                        <div className="max-w-sm space-y-2">
                            <Label htmlFor="status">وضعیت</Label>
                            <select
                                id="status"
                                value={form.data.status}
                                onChange={(event) =>
                                    form.setData('status', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.status)}
                                className="h-11 w-full rounded-md border bg-background px-3"
                            >
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                            </select>
                            <InputError message={form.errors.status} />
                        </div>
                    </OrganizationSection>

                    <OrganizationSection
                        tourTarget="organization-review"
                        title="خلاصه پیش از ذخیره"
                        description="نمایی از مقادیر فعلی فرم برای بازبینی نهایی."
                    >
                        <dl className="workspace-organization-review grid gap-3 sm:grid-cols-2">
                            {[
                                ['نام سازمان', form.data.name],
                                ['نام حقوقی', form.data.legal_name],
                                [
                                    'نوع فعالیت',
                                    businessTypeLabel(
                                        form.data.business_type ?? '',
                                    ),
                                ],
                                ['ایمیل', form.data.email],
                                ['تلفن', form.data.phone],
                                ['شهر', form.data.city],
                                ['منطقه زمانی', form.data.timezone],
                                ['واحد پول', form.data.currency],
                                [
                                    'دقت ارز',
                                    String(form.data.currency_precision),
                                ],
                                ['روش گردکردن', form.data.rounding_mode],
                                [
                                    'وضعیت',
                                    form.data.status === 'active'
                                        ? 'فعال'
                                        : 'غیرفعال',
                                ],
                            ].map(([label, value]) => (
                                <div
                                    key={label}
                                    className="workspace-organization-review-item rounded-lg p-3"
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
                    </OrganizationSection>

                    {Object.keys(form.errors).length > 0 && (
                        <p
                            role="alert"
                            className="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
                        >
                            برخی اطلاعات نیاز به اصلاح دارند. خطا زیر فیلد مربوط
                            نمایش داده شده است.
                        </p>
                    )}
                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-lenya-tour-target="organization-save"
                        >
                            <Save aria-hidden="true" className="ml-2 size-4" />
                            {form.processing
                                ? 'در حال ذخیره...'
                                : 'ذخیره تغییرات'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
