import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Building2, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import type { Tenancy } from '@/types';

type BusinessForm = {
    name: string;
    organization: {
        name: string;
        legal_name: string;
        business_type: string;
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

type CreatePageProps = {
    tenancy: Tenancy;
};

export default function CreateBusinessWorkspace() {
    const { tenancy } = usePage<CreatePageProps>().props;
    const subscription = tenancy.subscription;
    const canCreateBusinessWorkspace =
        subscription?.businessWorkspace.canCreate ?? false;

    const { data, setData, post, processing, errors } = useForm<BusinessForm>({
        name: '',
        organization: {
            name: '',
            legal_name: '',
            business_type: '',
            registration_number: '',
            tax_id: '',
            email: '',
            phone: '',
            website: '',
            country_code: 'IR',
            province: '',
            city: '',
            address: '',
            postal_code: '',
            timezone: 'Asia/Tehran',
            currency: 'IRR',
        },
    });

    function updateOrganization(
        field: keyof BusinessForm['organization'],
        value: string,
    ) {
        setData('organization', {
            ...data.organization,
            [field]: value,
        });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post('/workspaces/business');
    }

    return (
        <>
            <Head title="ایجاد کسبوکار" />

            <div
                dir="rtl"
                className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-8"
            >
                <div>
                    <Button variant="ghost" asChild className="mb-4">
                        <Link href={dashboard()}>
                            <ArrowRight className="ml-2 size-4" />
                            بازگشت به داشبورد
                        </Link>
                    </Button>

                    <h1 className="text-2xl font-bold">ایجاد فضای کسبوکار</h1>

                    <p className="mt-2 text-sm text-muted-foreground">
                        اطلاعات اولیه کسبوکار خود را وارد کنید.
                    </p>
                </div>

                {canCreateBusinessWorkspace ? (
                    <form onSubmit={submit} className="space-y-6">
                    <section className="rounded-xl border bg-card p-5">
                        <div className="mb-5 flex items-center gap-3">
                            <Building2 className="size-5 text-primary" />
                            <div>
                                <h2 className="font-semibold">
                                    اطلاعات فضای کاری
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    نامی که فضای کاری با آن نمایش داده میشود
                                </p>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="workspace-name">
                                نام فضای کاری *
                            </Label>
                            <Input
                                id="workspace-name"
                                value={data.name}
                                onChange={(event) =>
                                    setData('name', event.target.value)
                                }
                                placeholder="مثلا فروشگاه مرکزی"
                                required
                            />
                            <InputError message={errors.name} />
                        </div>
                    </section>

                    <section className="space-y-5 rounded-xl border bg-card p-5">
                        <div>
                            <h2 className="font-semibold">اطلاعات سازمان</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                مشخصات عمومی و حقوقی کسبوکار
                            </p>
                        </div>

                        <div className="grid gap-5 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="organization-name">
                                    نام کسبوکار *
                                </Label>
                                <Input
                                    id="organization-name"
                                    value={data.organization.name}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={errors['organization.name']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="legal-name">نام حقوقی</Label>
                                <Input
                                    id="legal-name"
                                    value={data.organization.legal_name}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'legal_name',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.legal_name']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="business-type">
                                    نوع فعالیت
                                </Label>
                                <Input
                                    id="business-type"
                                    value={data.organization.business_type}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'business_type',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="مثلا فروشگاه رستوران هتل"
                                />
                                <InputError
                                    message={
                                        errors['organization.business_type']
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="registration-number">
                                    شماره ثبت
                                </Label>
                                <Input
                                    id="registration-number"
                                    value={
                                        data.organization.registration_number
                                    }
                                    onChange={(event) =>
                                        updateOrganization(
                                            'registration_number',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        errors[
                                            'organization.registration_number'
                                        ]
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="tax-id">شناسه مالیاتی</Label>
                                <Input
                                    id="tax-id"
                                    value={data.organization.tax_id}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'tax_id',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.tax_id']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="organization-phone">تلفن</Label>
                                <Input
                                    id="organization-phone"
                                    value={data.organization.phone}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'phone',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.phone']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="organization-email">
                                    ایمیل
                                </Label>
                                <Input
                                    id="organization-email"
                                    type="email"
                                    value={data.organization.email}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.email']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="website">وبسایت</Label>
                                <Input
                                    id="website"
                                    value={data.organization.website}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'website',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="https://example.com"
                                />
                                <InputError
                                    message={errors['organization.website']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="province">استان</Label>
                                <Input
                                    id="province"
                                    value={data.organization.province}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'province',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.province']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="city">شهر</Label>
                                <Input
                                    id="city"
                                    value={data.organization.city}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'city',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.city']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="postal-code">کد پستی</Label>
                                <Input
                                    id="postal-code"
                                    value={data.organization.postal_code}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'postal_code',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['organization.postal_code']}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="country-code">کد کشور</Label>
                                <Input
                                    id="country-code"
                                    value={data.organization.country_code}
                                    onChange={(event) =>
                                        updateOrganization(
                                            'country_code',
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                    maxLength={2}
                                />
                                <InputError
                                    message={
                                        errors['organization.country_code']
                                    }
                                />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="address">آدرس</Label>
                            <textarea
                                id="address"
                                rows={3}
                                value={data.organization.address}
                                onChange={(event) =>
                                    updateOrganization(
                                        'address',
                                        event.target.value,
                                    )
                                }
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:border-ring"
                            />
                            <InputError
                                message={errors['organization.address']}
                            />
                        </div>
                    </section>

                    <div className="flex justify-end gap-3">
                        <Button type="button" variant="outline" asChild>
                            <Link href={dashboard()}>انصراف</Link>
                        </Button>

                        <Button type="submit" disabled={processing}>
                            <Save className="ml-2 size-4" />
                            {processing ? 'در حال ذخیره...' : 'ایجاد کسبوکار'}
                        </Button>
                    </div>
                    </form>
                ) : (
                    <section className="space-y-4 rounded-xl border bg-card p-6">
                        <div>
                            <h2 className="font-semibold">
                                ایجاد فضای کسب‌وکار فعلاً در دسترس نیست
                            </h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                ظرفیت پلن فعلی ممکن است تکمیل شده باشد یا اشتراک
                                این فضای حساب فعال نباشد. برای مشاهده امکانات و
                                مقایسه سطح‌های اشتراک، صفحه پلن‌ها را بررسی کنید.
                            </p>
                            {subscription && (
                                <p className="mt-2 text-sm">
                                    پلن فعلی: {subscription.plan.name}
                                </p>
                            )}
                        </div>
                        <Button asChild>
                            <Link href="/plans">مشاهده و مقایسه پلن‌ها</Link>
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}
