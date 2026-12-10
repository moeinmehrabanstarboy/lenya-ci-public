import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, BriefcaseBusiness, Plus, ReceiptText } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDate } from '@/lib/persian-calendar';

type Party = { id: number; name: string; type: string };
type Branch = { id: number; name: string; code: string };
type CostCenter = {
    id: number;
    code: string;
    name: string;
    branch_id: number | null;
};
type Project = {
    id: number;
    code: string;
    title: string;
    location: string | null;
    starts_on: string | null;
    ends_on: string | null;
    budget_amount: string | null;
    currency: string | null;
    status: string;
    client_name: string | null;
    contractor_name: string | null;
};
type PageProps = {
    workspace: { id: number; name: string; currency: string };
    canManage: boolean;
    canManageFinance: boolean;
    canViewFinance: boolean;
    canViewPartnerDirectory: boolean;
    projects: {
        data: Project[];
        current_page: number;
        last_page: number;
        total: number;
    };
    parties: Party[];
    branches: Branch[];
    costCenters: CostCenter[];
    flash?: { success?: string };
};
type ProjectForm = {
    code: string;
    title: string;
    branch_id: string;
    client_party_id: string;
    contractor_party_id: string;
    cost_center_id: string;
    location: string;
    starts_on: string;
    ends_on: string;
    budget_amount: string;
    currency: string;
    idempotency_key: string;
};
const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'project-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const statusLabels: Record<string, string> = {
    active: 'فعال',
    completed: 'تکمیل‌شده',
    paused: 'متوقف',
    cancelled: 'لغوشده',
};

function Field({
    label,
    value,
    onChange,
    type = 'text',
    required = false,
    min,
    step,
    readOnly = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    required?: boolean;
    min?: string;
    step?: string;
    readOnly?: boolean;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            <Input
                type={type as 'date' | 'datetime-local' | 'time'}
                required={required}
                min={min}
                step={step}
                readOnly={readOnly}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </label>
    );
}
function SelectField({
    label,
    value,
    onChange,
    options,
    required = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            <select
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <option value="">انتخاب نشده</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

export default function ProjectsIndex() {
    const props = usePage().props as unknown as PageProps;
    const { workspace } = props;
    const base = '/workspaces/' + workspace.id + '/projects';
    const form = useForm<ProjectForm>({
        code: '',
        title: '',
        branch_id: '',
        client_party_id: '',
        contractor_party_id: '',
        cost_center_id: '',
        location: '',
        starts_on: '',
        ends_on: '',
        budget_amount: '0',
        currency: workspace.currency,
        idempotency_key: key(),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset(
                    'code',
                    'title',
                    'branch_id',
                    'client_party_id',
                    'contractor_party_id',
                    'cost_center_id',
                    'location',
                    'starts_on',
                    'ends_on',
                );
                form.setData('idempotency_key', key());
            },
        });
    }

    return (
        <>
            <Head title={'پروژه و پیمانکاری · ' + workspace.name} />
            <main
                dir="rtl"
                className="workspace-command-page workspace-command-page--projects mx-auto max-w-7xl min-w-0 space-y-6 p-4 pb-12 sm:p-6 lg:p-8"
            >
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="space-y-2">
                        <Link
                            href="/dashboard"
                            className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowRight className="size-4" />
                            بازگشت به فضاهای کاری
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <BriefcaseBusiness className="size-6 text-primary" />
                            <h1 className="text-2xl font-bold tracking-tight">
                                پروژه و پیمانکاری
                            </h1>
                            <Badge
                                variant={
                                    props.canManage ? 'default' : 'secondary'
                                }
                            >
                                {props.canManage
                                    ? 'دسترسی مدیریت'
                                    : 'فقط مشاهده'}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {workspace.name} · قراردادها، مراحل اجرایی،
                            صورت‌وضعیت و سودآوری پروژه
                        </p>
                    </div>
                    {props.canViewFinance && (
                        <Button asChild variant="outline">
                            <Link href={base + '/reports/period'}>
                                <ReceiptText className="ml-2 size-4" />
                                گزارش دوره‌ای پروژه‌ها
                            </Link>
                        </Button>
                    )}
                </header>

                {props.flash?.success && (
                    <p
                        role="status"
                        className="rounded-lg border border-emerald-500/30 bg-emerald-500/5 px-4 py-3 text-sm"
                    >
                        {props.flash.success}
                    </p>
                )}

                {props.canManage && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Plus className="size-4" />
                                تعریف پروژه جدید
                            </CardTitle>
                            <CardDescription>
                                پروژه به شعبه، کارفرما، پیمانکار و مرکز هزینه
                                معتبر همین فضای کاری متصل می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {!props.canViewPartnerDirectory && (
                                <p className="mb-3 text-sm text-muted-foreground">
                                    دفتر طرف‌حساب‌ها در سطح مدیریت فضای کاری است.
                                    مدیر می‌تواند طرف‌حساب را ثبت و به پروژه متصل
                                    کند؛ ایجاد پروژه در این سطح بدون انتخاب
                                    طرف‌حساب انجام می‌شود.
                                </p>
                            )}
                            <form
                                onSubmit={submit}
                                className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                            >
                                <Field
                                    label="کد پروژه"
                                    value={form.data.code}
                                    onChange={(v) => form.setData('code', v)}
                                    required
                                />
                                <Field
                                    label="عنوان پروژه"
                                    value={form.data.title}
                                    onChange={(v) => form.setData('title', v)}
                                    required
                                />
                                <SelectField
                                    label="شعبه"
                                    required={!props.canViewPartnerDirectory}
                                    value={form.data.branch_id}
                                    onChange={(v) =>
                                        form.setData('branch_id', v)
                                    }
                                    options={props.branches.map((branch) => ({
                                        value: String(branch.id),
                                        label:
                                            branch.name + ' · ' + branch.code,
                                    }))}
                                />
                                <SelectField
                                    label="کارفرما"
                                    value={form.data.client_party_id}
                                    onChange={(v) =>
                                        form.setData('client_party_id', v)
                                    }
                                    options={props.parties
                                        .filter((party) =>
                                            ['customer', 'both'].includes(
                                                party.type,
                                            ),
                                        )
                                        .map((party) => ({
                                            value: String(party.id),
                                            label: party.name,
                                        }))}
                                />
                                <SelectField
                                    label="پیمانکار اصلی"
                                    value={form.data.contractor_party_id}
                                    onChange={(v) =>
                                        form.setData('contractor_party_id', v)
                                    }
                                    options={props.parties
                                        .filter((party) =>
                                            ['supplier', 'both'].includes(
                                                party.type,
                                            ),
                                        )
                                        .map((party) => ({
                                            value: String(party.id),
                                            label: party.name,
                                        }))}
                                />
                                <SelectField
                                    label="مرکز هزینه"
                                    value={form.data.cost_center_id}
                                    onChange={(v) =>
                                        form.setData('cost_center_id', v)
                                    }
                                    options={props.costCenters
                                        .filter(
                                            (center) =>
                                                !form.data.branch_id ||
                                                center.branch_id === null ||
                                                center.branch_id ===
                                                    Number(form.data.branch_id),
                                        )
                                        .map((center) => ({
                                            value: String(center.id),
                                            label:
                                                center.code +
                                                ' · ' +
                                                center.name,
                                        }))}
                                />
                                <Field
                                    label="محل پروژه"
                                    value={form.data.location}
                                    onChange={(v) =>
                                        form.setData('location', v)
                                    }
                                />
                                <Field
                                    label="تاریخ شروع"
                                    type="date"
                                    value={form.data.starts_on}
                                    onChange={(v) =>
                                        form.setData('starts_on', v)
                                    }
                                />
                                <Field
                                    label="تاریخ پایان"
                                    type="date"
                                    value={form.data.ends_on}
                                    onChange={(v) => form.setData('ends_on', v)}
                                />
                                {props.canManageFinance && (
                                    <Field
                                        label={
                                            'بودجه (' + workspace.currency + ')'
                                        }
                                        type="number"
                                        min="0"
                                        step="0.0001"
                                        value={form.data.budget_amount}
                                        onChange={(v) =>
                                            form.setData('budget_amount', v)
                                        }
                                        required
                                    />
                                )}
                                {!props.canManageFinance && (
                                    <p className="self-end text-xs text-muted-foreground">
                                        ثبت بودجه به مجوز مدیریت مالی نیاز دارد.
                                    </p>
                                )}
                                <InputError
                                    message={
                                        form.errors.code ||
                                        form.errors.title ||
                                        form.errors.branch_id ||
                                        form.errors.cost_center_id ||
                                        form.errors.budget_amount ||
                                        form.errors.currency ||
                                        form.errors.idempotency_key
                                    }
                                />
                                <div className="sm:col-span-2 lg:col-span-3">
                                    <Button disabled={form.processing}>
                                        {form.processing
                                            ? 'در حال ثبت…'
                                            : 'ایجاد پروژه'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>پروژه‌های ثبت‌شده</CardTitle>
                        <CardDescription>
                            نمای هر پروژه، قراردادها، پیشرفت وزنی و اسناد مالی
                            در صفحه جزئیات قرار دارد.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {props.projects.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                                پروژه‌ای ثبت نشده است.
                            </div>
                        ) : (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full min-w-[820px] text-right text-sm">
                                    <thead className="bg-muted/50">
                                        <tr>
                                            {[
                                                'کد',
                                                'عنوان پروژه',
                                                'کارفرما',
                                                'پیمانکار',
                                                'بازه زمانی',
                                                ...(props.canViewFinance
                                                    ? ['بودجه']
                                                    : []),
                                                'وضعیت',
                                                '',
                                            ].map((head) => (
                                                <th
                                                    key={head}
                                                    className="px-3 py-3 font-medium text-muted-foreground"
                                                >
                                                    {head}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {props.projects.data.map((project) => (
                                            <tr key={project.id}>
                                                <td className="px-3 py-3 font-medium">
                                                    {project.code}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {project.title}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {project.client_name ?? '—'}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {project.contractor_name ??
                                                        '—'}
                                                </td>
                                                <td className="px-3 py-3 text-xs">
                                                    {project.starts_on
                                                        ? formatPersianDate(
                                                              project.starts_on,
                                                          )
                                                        : '—'}{' '}
                                                    تا{' '}
                                                    {project.ends_on
                                                        ? formatPersianDate(
                                                              project.ends_on,
                                                          )
                                                        : '—'}
                                                </td>
                                                {props.canViewFinance && (
                                                    <td className="px-3 py-3 tabular-nums">
                                                        {project.budget_amount ??
                                                            '—'}{' '}
                                                        {project.currency ?? ''}
                                                    </td>
                                                )}
                                                <td className="px-3 py-3">
                                                    <Badge
                                                        variant={
                                                            project.status ===
                                                            'completed'
                                                                ? 'default'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {statusLabels[
                                                            project.status
                                                        ] ?? project.status}
                                                    </Badge>
                                                </td>
                                                <td className="px-3 py-3">
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                        size="sm"
                                                    >
                                                        <Link
                                                            href={
                                                                base +
                                                                '/' +
                                                                project.id
                                                            }
                                                        >
                                                            جزئیات
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <p className="mt-3 text-xs text-muted-foreground">
                            مجموع {props.projects.total.toLocaleString('fa-IR')}{' '}
                            پروژه · صفحه{' '}
                            {props.projects.current_page.toLocaleString(
                                'fa-IR',
                            )}{' '}
                            از{' '}
                            {props.projects.last_page.toLocaleString('fa-IR')}
                        </p>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
