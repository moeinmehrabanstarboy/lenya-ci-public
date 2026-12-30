import { Head, Link, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ArrowRight, ImagePlus, Save, Upload } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OrganizationSection from '@/components/workspaces/core/OrganizationSection';
import MediaDropzone from '@/components/media/media-dropzone';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';

type Logo = {
    id: number;
    url: string;
    mimeType: string;
    revision: number;
    width: number;
    height: number;
} | null;

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    organization: {
        name: string | null;
        email: string | null;
        phone: string | null;
        website: string | null;
        address: string | null;
    };
    brand: {
        displayName: string | null;
        slogan: string | null;
        description: string | null;
        revision: number;
        logos: {
            primary: Logo;
            light: Logo;
            dark: Logo;
            symbol: Logo;
        };
    };
};

type BrandForm = {
    display_name: string;
    slogan: string;
    description: string;
};

type LogoForm = {
    variant: 'primary' | 'light' | 'dark' | 'symbol';
    file: File | null;
};

const logoVariants: { value: LogoForm['variant']; label: string }[] = [
    { value: 'primary', label: 'لوگوی اصلی' },
    { value: 'light', label: 'لوگوی زمینه روشن' },
    { value: 'dark', label: 'لوگوی زمینه تاریک' },
    { value: 'symbol', label: 'نشان فشرده' },
];

export default function EditWorkspaceBrand({
    workspace,
    organization,
    brand,
    canManage,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm<BrandForm>({
        display_name: brand.displayName ?? '',
        slogan: brand.slogan ?? '',
        description: brand.description ?? '',
    });
    const validation = useSmartFormValidation(
        form.data,
        {
            display_name: {
                label: translate(locale, 'brand.field.displayName'),
                maxLength: 150,
            },
            slogan: {
                label: translate(locale, 'brand.field.slogan'),
                maxLength: 180,
            },
            description: {
                label: translate(locale, 'brand.field.description'),
                maxLength: 1000,
            },
        },
        locale,
    );
    const logoForm = useForm<LogoForm>({
        variant: 'primary',
        file: null,
    });
    function submitBrand(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!canManage || form.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#workspace-brand-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.patch(`/workspaces/${workspace.id}/branding`, {
            preserveScroll: true,
            onSuccess: () => validation.clearErrors(),
            onError: () => {
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#workspace-brand-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    }

    function submitLogo(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || logoForm.processing) return;

        const file = logoForm.data.file;
        if (!file) {
            logoForm.setError(
                'file',
                translate(locale, 'brand.upload.required'),
            );
            window.requestAnimationFrame(() => {
                document.getElementById('logo-file')?.focus();
            });
            return;
        }

        const fileError =
            file.size > 5_242_880
                ? translate(locale, 'brand.upload.tooLarge')
                : file.type &&
                    !['image/jpeg', 'image/png', 'image/webp'].includes(
                        file.type,
                    )
                  ? translate(locale, 'brand.upload.invalidType')
                  : null;

        if (fileError) {
            logoForm.setError('file', fileError);
            window.requestAnimationFrame(() => {
                document.getElementById('logo-file')?.focus();
            });
            return;
        }

        logoForm.clearErrors('file', 'variant');
        logoForm.post(`/workspaces/${workspace.id}/branding/assets`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                logoForm.setData('file', null);
                logoForm.clearErrors();
            },
            onError: () => {
                window.requestAnimationFrame(() => {
                    document.getElementById('logo-file')?.focus();
                });
            },
        });
    }

    return (
        <>
            <Head title="هویت برند فضای کاری" />
            <main
                dir="rtl"
                className="workspace-command-page mx-auto max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>هویت برند کسب‌وکار</>}
                                    description={<>فضای کاری: {workspace.name}</>}
                                    eyebrow={<>Lenya · Powered by Lenya</>}
                                    dataTourTarget="workspace-branding-overview"
                                    actions={<>
                <div className="space-y-2">
                                        
                                        
                                        
                                        <p className="max-w-2xl text-sm leading-6 text-muted-foreground">
                                            نام نمایشی، شعار و لوگو را مدیریت کنید. اطلاعات حقوقی
                                            و تماس از پرونده رسمی سازمان خوانده می‌شود و نشان
                                            Lenya در محیط پلتفرم باقی می‌ماند.
                                        </p>
                                    </div>
                                    {canManage && (
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={`/workspaces/${workspace.id}/organization`}
                                            >
                                                <ArrowRight
                                                    className="ml-2 size-4"
                                                    aria-hidden="true"
                                                />
                                                تنظیمات سازمان
                                            </Link>
                                        </Button>
                                    )}
                </>}
                                ></PageContextHeader>

                {!canManage && (
                    <p
                        className="rounded-xl border bg-muted/40 p-4 text-sm leading-6 text-muted-foreground"
                        role="status"
                    >
                        این فضای کاری در حال حاضر فقط‌خواندنی است. پیش‌نمایش هویت
                        برند در دسترس می‌ماند، اما ویرایش و بارگذاری تا بازگشت
                        دسترسی نوشتن غیرفعال است.
                    </p>
                )}

                <OrganizationSection
                    tourTarget="workspace-branding-profile"
                    title="پروفایل برند"
                    description="این اطلاعات در فضای کاری و بخش‌های مجاز نمایش داده می‌شوند."
                >
                    <form
                        id="workspace-brand-form"
                        noValidate
                        onSubmit={submitBrand}
                    >
                        <fieldset disabled={!canManage} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="display_name">
                                        نام تجاری نمایشی
                                    </Label>
                                    <Input
                                        id="display_name"
                                        maxLength={150}
                                        value={form.data.display_name}
                                        onChange={(event) => {
                                            form.setData(
                                                'display_name',
                                                event.target.value,
                                            );
                                            form.clearErrors('display_name');
                                            validation.clearFieldError(
                                                'display_name',
                                            );
                                        }}
                                        onBlur={() =>
                                            validation.validateField(
                                                'display_name',
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.display_name ??
                                            validation.errors.display_name,
                                        )}
                                        aria-describedby={
                                            form.errors.display_name ||
                                            validation.errors.display_name
                                                ? 'display_name-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="display_name-error"
                                        role="alert"
                                        message={
                                            form.errors.display_name ??
                                            validation.errors.display_name
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        نام رسمی سازمان:{' '}
                                        {organization.name ?? 'ثبت نشده'}
                                    </p>
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="slogan">شعار برند</Label>
                                    <Input
                                        id="slogan"
                                        maxLength={180}
                                        value={form.data.slogan}
                                        onChange={(event) => {
                                            form.setData(
                                                'slogan',
                                                event.target.value,
                                            );
                                            form.clearErrors('slogan');
                                            validation.clearFieldError(
                                                'slogan',
                                            );
                                        }}
                                        onBlur={() =>
                                            validation.validateField('slogan')
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.slogan ??
                                            validation.errors.slogan,
                                        )}
                                        aria-describedby={
                                            form.errors.slogan ||
                                            validation.errors.slogan
                                                ? 'slogan-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="slogan-error"
                                        role="alert"
                                        message={
                                            form.errors.slogan ??
                                            validation.errors.slogan
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="description">
                                    معرفی کوتاه کسب‌وکار
                                </Label>
                                <textarea
                                    id="description"
                                    rows={4}
                                    maxLength={1000}
                                    value={form.data.description}
                                    onChange={(event) => {
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        );
                                        form.clearErrors('description');
                                        validation.clearFieldError(
                                            'description',
                                        );
                                    }}
                                    onBlur={() =>
                                        validation.validateField('description')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.description ??
                                        validation.errors.description,
                                    )}
                                    aria-describedby={
                                        form.errors.description ||
                                        validation.errors.description
                                            ? 'description-error'
                                            : undefined
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                />
                                <InputError
                                    id="description-error"
                                    role="alert"
                                    message={
                                        form.errors.description ??
                                        validation.errors.description
                                    }
                                />
                            </div>
                            {(Object.keys(form.errors).length > 0 ||
                                Object.keys(validation.errors).length > 0) && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {translate(
                                        locale,
                                        'forms.validation.summary',
                                    )}
                                </p>
                            )}
                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={!canManage || form.processing}
                                >
                                    <Save
                                        className="ml-2 size-4"
                                        aria-hidden="true"
                                    />
                                    {form.processing
                                        ? 'در حال ذخیره...'
                                        : 'ذخیره هویت برند'}
                                </Button>
                            </div>
                        </fieldset>
                    </form>
                </OrganizationSection>

                <OrganizationSection
                    tourTarget="workspace-branding-assets"
                    title="لوگو و نشان"
                    description="تصویرها در فضای خصوصی ذخیره و هنگام بارگذاری بازرمزگذاری می‌شوند. نسخه‌های قبلی برای حفظ تاریخچه حذف نمی‌شوند."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {logoVariants.map((variant) => {
                            const logo = brand.logos[variant.value];
                            return (
                                <div
                                    key={variant.value}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="mb-3 flex items-center justify-between gap-2">
                                        <h2 className="text-sm font-semibold">
                                            {variant.label}
                                        </h2>
                                        {logo && (
                                            <span className="text-xs text-muted-foreground">
                                                نسخه {logo.revision}
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex min-h-32 items-center justify-center rounded-lg border border-dashed bg-muted/30 p-4">
                                        {logo ? (
                                            <img
                                                src={logo.url}
                                                alt={variant.label}
                                                className="max-h-24 max-w-full object-contain"
                                            />
                                        ) : (
                                            <div className="flex flex-col items-center gap-2 text-muted-foreground">
                                                <ImagePlus
                                                    className="size-7"
                                                    aria-hidden="true"
                                                />
                                                <span className="text-xs">
                                                    هنوز تصویری ثبت نشده است
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                    {logo && (
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {logo.width} × {logo.height} ·{' '}
                                            {logo.mimeType}
                                        </p>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    <form
                        id="workspace-brand-logo-form"
                        noValidate
                        onSubmit={submitLogo}
                        className="mt-6"
                    >
                        <fieldset
                            disabled={!canManage}
                            className="grid gap-4 sm:grid-cols-[1fr_1.5fr_auto] sm:items-end"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="variant">نوع فایل</Label>
                                <select
                                    id="variant"
                                    value={logoForm.data.variant}
                                    onChange={(event) => {
                                        logoForm.setData(
                                            'variant',
                                            event.target
                                                .value as LogoForm['variant'],
                                        );
                                        logoForm.clearErrors('variant');
                                    }}
                                    required
                                    aria-invalid={Boolean(
                                        logoForm.errors.variant,
                                    )}
                                    aria-describedby={
                                        logoForm.errors.variant
                                            ? 'logo-variant-error'
                                            : undefined
                                    }
                                    className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    {logoVariants.map((variant) => (
                                        <option
                                            key={variant.value}
                                            value={variant.value}
                                        >
                                            {variant.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="logo-variant-error"
                                    role="alert"
                                    message={logoForm.errors.variant}
                                />
                            </div>
                            <div className="space-y-2">
                                <MediaDropzone
                                    id="logo-file"
                                    title="انتخاب تصویر لوگو"
                                    description="JPEG، PNG یا WebP · حداکثر ۵ مگابایت"
                                    accept="image/jpeg,image/png,image/webp"
                                    files={
                                        logoForm.data.file
                                            ? [logoForm.data.file]
                                            : []
                                    }
                                    onFilesChange={(files) => {
                                        const selectedFile = files[0] ?? null;
                                        logoForm.setData('file', selectedFile);
                                        logoForm.clearErrors('file');
                                        if (!selectedFile) return;
                                        if (selectedFile.size > 5_242_880) {
                                            logoForm.setError(
                                                'file',
                                                translate(
                                                    locale,
                                                    'brand.upload.tooLarge',
                                                ),
                                            );
                                        } else if (
                                            selectedFile.type &&
                                            ![
                                                'image/jpeg',
                                                'image/png',
                                                'image/webp',
                                            ].includes(selectedFile.type)
                                        ) {
                                            logoForm.setError(
                                                'file',
                                                translate(
                                                    locale,
                                                    'brand.upload.invalidType',
                                                ),
                                            );
                                        }
                                    }}
                                    maxFiles={1}
                                    maxFileSize={5 * 1024 * 1024}
                                    disabled={!canManage || logoForm.processing}
                                    uploading={logoForm.processing}
                                    error={logoForm.errors.file ?? null}
                                />
                                <InputError
                                    id="logo-file-error"
                                    role="alert"
                                    message={logoForm.errors.file}
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={!canManage || logoForm.processing}
                            >
                                <Upload
                                    className="ml-2 size-4"
                                    aria-hidden="true"
                                />
                                {logoForm.processing
                                    ? 'در حال بارگذاری...'
                                    : 'بارگذاری نسخه جدید'}
                            </Button>
                        </fieldset>
                    </form>
                </OrganizationSection>

                <OrganizationSection
                    title="اطلاعات رسمی سازمان"
                    description="برای جلوگیری از چندمنبعی شدن داده، اطلاعات حقوقی و تماس از پرونده اصلی سازمان خوانده می‌شود."
                >
                    <dl className="grid gap-3 sm:grid-cols-2">
                        {[
                            ['ایمیل کاری', organization.email],
                            ['تلفن', organization.phone],
                            ['وب‌سایت', organization.website],
                            ['نشانی', organization.address],
                        ].map(([label, value]) => (
                            <div key={label} className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="mt-1 text-sm break-words">
                                    {value || 'ثبت نشده'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </OrganizationSection>

                <footer className="text-center text-xs text-muted-foreground">
                    LENYA · Powered by Lenya
                </footer>
            </main>
        </>
    );
}
