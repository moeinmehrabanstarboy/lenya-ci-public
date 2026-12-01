import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OrganizationSection from '@/components/workspaces/core/OrganizationSection';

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
    status: string;
};

type Props = { workspace: { id: number; name: string }; organization: Organization };
type OrganizationForm = Omit<Organization, 'id'>;

const fields: { name: keyof OrganizationForm; label: string; type?: string; group: 'identity' | 'contact' | 'address' | 'locale' }[] = [
    { name: 'name', label: 'نام سازمان', group: 'identity' },
    { name: 'legal_name', label: 'نام حقوقی', group: 'identity' },
    { name: 'business_type', label: 'نوع فعالیت', group: 'identity' },
    { name: 'registration_number', label: 'شماره ثبت', group: 'identity' },
    { name: 'tax_id', label: 'شناسه مالیاتی', group: 'identity' },
    { name: 'phone', label: 'تلفن', group: 'contact' },
    { name: 'email', label: 'ایمیل', type: 'email', group: 'contact' },
    { name: 'website', label: 'وب‌سایت', type: 'url', group: 'contact' },
    { name: 'country_code', label: 'کد کشور (دو حرفی)', group: 'address' },
    { name: 'province', label: 'استان / ایالت', group: 'address' },
    { name: 'city', label: 'شهر', group: 'address' },
    { name: 'postal_code', label: 'کد پستی', group: 'address' },
    { name: 'timezone', label: 'منطقه زمانی', group: 'locale' },
    { name: 'currency', label: 'واحد پول (سه حرفی)', group: 'locale' },
];

export default function EditOrganization({ workspace, organization }: Props) {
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
        status: organization.status ?? 'active',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        if (form.data.status !== organization.status) {
            const confirmation = form.data.status === 'inactive'
                ? 'سازمان «' + organization.name + '» غیرفعال شود؟ ممکن است عملیات جدید سازمان و شعب آن محدود شود.'
                : 'سازمان «' + organization.name + '» دوباره فعال شود؟';

            if (!window.confirm(confirmation)) return;
        }

        form.put('/organizations/' + organization.id, { preserveScroll: true });
    }

    function renderFields(group: 'identity' | 'contact' | 'address' | 'locale') {
        return fields.filter((field) => field.group === group).map((field) => (
            <div key={field.name} className="space-y-2">
                <Label htmlFor={field.name}>{field.label}</Label>
                <Input
                    id={field.name}
                    type={field.type ?? 'text'}
                    value={form.data[field.name] ?? ''}
                    onChange={(event) => form.setData(field.name, event.target.value)}
                    aria-invalid={Boolean(form.errors[field.name])}
                />
                <InputError message={form.errors[field.name]} />
            </div>
        ));
    }

    return (
        <>
            <Head title="تنظیمات سازمان" />
            <main dir="rtl" className="mx-auto max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">تنظیمات سازمان</h1>
                        <p className="mt-1 text-sm text-muted-foreground">فضای کاری: {workspace.name}</p>
                        <p className="mt-2 text-sm leading-6 text-muted-foreground">اطلاعات هویتی، تماس، نشانی و تنظیمات محلی سازمان را مدیریت کنید.</p>
                    </div>
                    <Button variant="outline" asChild><Link href="/dashboard"><ArrowRight aria-hidden="true" className="ml-2 size-4" />بازگشت</Link></Button>
                </header>

                <form onSubmit={submit} className="space-y-5">
                    <OrganizationSection title="اطلاعات هویتی و حقوقی" description="اطلاعات رسمی سازمان؛ فقط فیلدهای موجود در قرارداد فعلی ارسال می‌شوند.">
                        <div className="grid gap-4 sm:grid-cols-2">{renderFields('identity')}</div>
                    </OrganizationSection>

                    <OrganizationSection title="راه‌های تماس" description="اطلاعات ارتباطی سازمان.">
                        <div className="grid gap-4 sm:grid-cols-2">{renderFields('contact')}</div>
                    </OrganizationSection>

                    <OrganizationSection title="نشانی" description="نشانی محل فعالیت سازمان.">
                        <div className="grid gap-4 sm:grid-cols-2">{renderFields('address')}</div>
                        <div className="space-y-2">
                            <Label htmlFor="address">نشانی کامل</Label>
                            <textarea id="address" rows={4} value={form.data.address ?? ''}
                                onChange={(event) => form.setData('address', event.target.value)}
                                aria-invalid={Boolean(form.errors.address)}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            <InputError message={form.errors.address} />
                        </div>
                    </OrganizationSection>

                    <OrganizationSection title="تنظیمات محلی" description="منطقه زمانی و واحد پول ذخیره‌شده برای این سازمان؛ بدون حدس‌زدن مقدار جدید.">
                        <div className="grid gap-4 sm:grid-cols-2">{renderFields('locale')}</div>
                    </OrganizationSection>

                    <OrganizationSection title="وضعیت سازمان" description="تغییر وضعیت با همان فیلد فعلی Backend انجام می‌شود.">
                        <div className="max-w-sm space-y-2">
                            <Label htmlFor="status">وضعیت</Label>
                            <select id="status" value={form.data.status}
                                onChange={(event) => {
                                    const nextStatus = event.target.value;
                                    if (
                                        form.data.status === 'active'
                                        && nextStatus === 'inactive'
                                        && !window.confirm('با غیرفعال‌کردن سازمان «' + organization.name + '»، وضعیت آن تغییر می‌کند. این تصمیم را تأیید می‌کنید؟')
                                    ) {
                                        return;
                                    }
                                    form.setData('status', nextStatus);
                                }}
                                aria-invalid={Boolean(form.errors.status)}
                                className="h-10 w-full rounded-md border bg-background px-3">
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                            </select>
                            <InputError message={form.errors.status} />
                        </div>
                    </OrganizationSection>

                    <OrganizationSection title="خلاصه پیش از ذخیره" description="نمایی از مقادیر فعلی فرم برای بازبینی نهایی.">
                        <dl className="grid gap-3 sm:grid-cols-2">
                            {[
                                ['نام سازمان', form.data.name],
                                ['نام حقوقی', form.data.legal_name],
                                ['نوع فعالیت', form.data.business_type],
                                ['ایمیل', form.data.email],
                                ['تلفن', form.data.phone],
                                ['شهر', form.data.city],
                                ['منطقه زمانی', form.data.timezone],
                                ['واحد پول', form.data.currency],
                                ['وضعیت', form.data.status === 'active' ? 'فعال' : 'غیرفعال'],
                            ].map(([label, value]) => (
                                <div key={label} className="rounded-lg bg-muted/50 p-3">
                                    <dt className="text-xs text-muted-foreground">{label}</dt>
                                    <dd className="mt-1 break-words text-sm font-medium">{value || 'وارد نشده'}</dd>
                                </div>
                            ))}
                        </dl>
                    </OrganizationSection>

                    {Object.keys(form.errors).length > 0 && (
                        <p role="alert" className="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
                            برخی اطلاعات نیاز به اصلاح دارند. خطا زیر فیلد مربوط نمایش داده شده است.
                        </p>
                    )}
                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            <Save aria-hidden="true" className="ml-2 size-4" />
                            {form.processing ? 'در حال ذخیره...' : 'ذخیره تغییرات'}
                        </Button>
                    </div>
                </form>
            </main>
        </>
    );
}
