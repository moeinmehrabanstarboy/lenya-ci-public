import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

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

type Props = {
    workspace: { id: number; name: string };
    organization: Organization;
};

type OrganizationForm = Omit<Organization, 'id'>;

const fields: {
    name: keyof OrganizationForm;
    label: string;
    type?: string;
}[] = [
    { name: 'name', label: '\u0646\u0627\u0645 \u0633\u0627\u0632\u0645\u0627\u0646' },
    { name: 'legal_name', label: '\u0646\u0627\u0645 \u0642\u0627\u0646\u0648\u0646\u06cc' },
    { name: 'business_type', label: '\u0646\u0648\u0639 \u06a9\u0633\u0628\u200c\u0648\u06a9\u0627\u0631' },
    { name: 'registration_number', label: '\u0634\u0645\u0627\u0631\u0647 \u062b\u0628\u062a' },
    { name: 'tax_id', label: '\u0634\u0646\u0627\u0633\u0647 \u0645\u0627\u0644\u06cc\u0627\u062a\u06cc' },
    { name: 'phone', label: '\u062a\u0644\u0641\u0646' },
    { name: 'email', label: '\u0627\u06cc\u0645\u06cc\u0644', type: 'email' },
    { name: 'website', label: '\u0648\u0628\u200c\u0633\u0627\u06cc\u062a', type: 'url' },
    { name: 'country_code', label: '\u06a9\u062f \u06a9\u0634\u0648\u0631' },
    { name: 'province', label: '\u0627\u0633\u062a\u0627\u0646' },
    { name: 'city', label: '\u0634\u0647\u0631' },
    { name: 'postal_code', label: '\u06a9\u062f \u067e\u0633\u062a\u06cc' },
    { name: 'timezone', label: '\u0645\u0646\u0637\u0642\u0647 \u0632\u0645\u0627\u0646\u06cc' },
    { name: 'currency', label: '\u0648\u0627\u062d\u062f \u067e\u0648\u0644' },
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
        country_code: organization.country_code ?? 'IR',
        province: organization.province ?? '',
        city: organization.city ?? '',
        address: organization.address ?? '',
        postal_code: organization.postal_code ?? '',
        timezone: organization.timezone ?? 'Asia/Tehran',
        currency: organization.currency ?? 'IRR',
        status: organization.status ?? 'active',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(`/organizations/${organization.id}`, {
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title={'\u0648\u06cc\u0631\u0627\u06cc\u0634 \u0627\u0637\u0644\u0627\u0639\u0627\u062a \u0633\u0627\u0632\u0645\u0627\u0646'} />

            <div dir="rtl" className="mx-auto max-w-5xl space-y-6 p-4 md:p-8">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {'\u0627\u0637\u0644\u0627\u0639\u0627\u062a \u0633\u0627\u0632\u0645\u0627\u0646'}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {'\u0641\u0636\u0627\u06cc \u06a9\u0627\u0631\u06cc: '}{workspace.name}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href="/dashboard">
                            <ArrowRight className="ml-2 size-4" />
                            {'\u0628\u0627\u0632\u06af\u0634\u062a'}
                        </Link>
                    </Button>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <section className="rounded-xl border p-5">
                        <h2 className="mb-5 font-semibold">
                            {'\u0627\u0637\u0644\u0627\u0639\u0627\u062a \u0647\u0648\u06cc\u062a\u06cc \u0648 \u062a\u0645\u0627\u0633'}
                        </h2>
                        <div className="grid gap-5 sm:grid-cols-2">
                            {fields.map((field) => (
                                <div key={field.name} className="space-y-2">
                                    <Label htmlFor={field.name}>{field.label}</Label>
                                    <Input
                                        id={field.name}
                                        type={field.type ?? 'text'}
                                        value={form.data[field.name] ?? ''}
                                        onChange={(event) =>
                                            form.setData(field.name, event.target.value)
                                        }
                                    />
                                    <InputError message={form.errors[field.name]} />
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="rounded-xl border p-5">
                        <h2 className="mb-5 font-semibold">{'\u0646\u0634\u0627\u0646\u06cc'}</h2>
                        <Label htmlFor="address">{'\u0646\u0634\u0627\u0646\u06cc \u06a9\u0627\u0645\u0644'}</Label>
                        <textarea
                            id="address"
                            value={form.data.address ?? ''}
                            onChange={(event) => form.setData('address', event.target.value)}
                            className="mt-2 min-h-28 w-full rounded-md border bg-background p-3 text-sm"
                        />
                        <InputError message={form.errors.address} />
                    </section>

                    <section className="rounded-xl border p-5">
                        <h2 className="mb-5 font-semibold">{'\u0648\u0636\u0639\u06cc\u062a \u0633\u0627\u0632\u0645\u0627\u0646'}</h2>
                        <Label htmlFor="status">{'\u0648\u0636\u0639\u06cc\u062a'}</Label>
                        <select
                            id="status"
                            value={form.data.status}
                            onChange={(event) => form.setData('status', event.target.value)}
                            className="mt-2 h-10 w-full rounded-md border bg-background px-3 sm:max-w-xs"
                        >
                            <option value="active">{'\u0641\u0639\u0627\u0644'}</option>
                            <option value="inactive">{'\u063a\u06cc\u0631\u0641\u0639\u0627\u0644'}</option>
                        </select>
                        <InputError message={form.errors.status} />
                    </section>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            <Save className="ml-2 size-4" />
                            {form.processing
                                ? '\u062f\u0631 \u062d\u0627\u0644 \u0630\u062e\u06cc\u0631\u0647...'
                                : '\u0630\u062e\u06cc\u0631\u0647 \u062a\u063a\u06cc\u06cc\u0631\u0627\u062a'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
