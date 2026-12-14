import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    BriefcaseBusiness,
    Building2,
    ClipboardList,
    Landmark,
    Plus,
    ReceiptText,
    RefreshCw,
    ShieldAlert,
    Users,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
type SetupGuideKind = 'client' | 'contractor' | 'cost_center';
type ProjectForm = {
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
    onEmptyClick,
    emptyLabel = 'هنوز موردی ثبت نشده است؛ برای راهنما کلیک کنید',
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
    onEmptyClick?: () => void;
    emptyLabel?: string;
}) {
    return (
        <div className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            {options.length === 0 && onEmptyClick ? (
                <button
                    type="button"
                    aria-label={label + '؛ مشاهده راهنمای ثبت'}
                    aria-haspopup="dialog"
                    onClick={onEmptyClick}
                    className="flex h-10 w-full items-center justify-between gap-3 rounded-md border border-dashed border-primary/40 bg-primary/[0.035] px-3 text-right text-sm transition hover:border-primary hover:bg-primary/[0.07] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <span className="truncate text-muted-foreground">
                        {emptyLabel}
                    </span>
                    <span className="shrink-0 rounded-full bg-primary/10 px-2.5 py-1 text-[11px] font-semibold text-primary">
                        راهنما
                    </span>
                </button>
            ) : (
                <select
                    aria-label={label}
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
            )}
        </div>
    );
}

export default function ProjectsIndex() {
    const props = usePage().props as unknown as PageProps;
    const { workspace } = props;
    const base = '/workspaces/' + workspace.id + '/projects';
    const form = useForm<ProjectForm>({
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
    const [setupDialog, setSetupDialog] = useState<SetupGuideKind | null>(null);
    const [refreshingReferences, setRefreshingReferences] = useState(false);
    const [refreshFeedback, setRefreshFeedback] = useState('');

    const clientOptions = props.parties
        .filter((party) => ['customer', 'both'].includes(party.type))
        .map((party) => ({ value: String(party.id), label: party.name }));
    const contractorOptions = props.parties
        .filter((party) => ['supplier', 'both'].includes(party.type))
        .map((party) => ({ value: String(party.id), label: party.name }));
    const visibleCostCenters = props.costCenters.filter(
        (center) =>
            !form.data.branch_id ||
            center.branch_id === null ||
            center.branch_id === Number(form.data.branch_id),
    );
    const hasReferenceOptions = (
        kind: SetupGuideKind,
        currentProps: PageProps,
    ): boolean => {
        if (kind === 'client') {
            return currentProps.parties.some((party) =>
                ['customer', 'both'].includes(party.type),
            );
        }
        if (kind === 'contractor') {
            return currentProps.parties.some((party) =>
                ['supplier', 'both'].includes(party.type),
            );
        }
        return currentProps.costCenters.some(
            (center) =>
                !form.data.branch_id ||
                center.branch_id === null ||
                center.branch_id === Number(form.data.branch_id),
        );
    };

    function refreshProjectReferences() {
        if (!setupDialog || refreshingReferences) return;
        setRefreshingReferences(true);
        setRefreshFeedback('');
        router.reload({
            only: ['parties', 'costCenters'],
            preserveScroll: true,
            onSuccess: (page) => {
                const latestProps = page.props as unknown as PageProps;
                if (hasReferenceOptions(setupDialog, latestProps)) {
                    setSetupDialog(null);
                    setRefreshFeedback('');
                } else {
                    setRefreshFeedback(
                        'هنوز گزینه فعالی برای این فیلد پیدا نشد. ثبت اطلاعات را در برگه مقصد کامل کنید و دوباره فهرست را بررسی کنید.',
                    );
                }
            },
            onFinish: () => setRefreshingReferences(false),
        });
    }

    const setupGuide = setupDialog
        ? {
              client: {
                  title: 'ثبت کارفرما',
                  destination: 'دفتر طرف‌حساب‌های فضای کاری',
                  href: '/workspaces/' + workspace.id + '/operations/parties',
                  action: 'باز کردن دفتر طرف‌حساب‌ها',
                  intro: 'کارفرما باید به‌عنوان یک طرف تجاری در همین فضای کاری ثبت شده باشد.',
                  create: 'در فرم «ثبت طرف تجاری»، نوع «مشتری» یا «هر دو» را انتخاب و اطلاعات کارفرما را ذخیره کنید.',
                  permission: !props.canViewPartnerDirectory
                      ? 'فهرست طرف‌حساب‌ها در سطح کل فضای کاری است و برای نقش فعلی قابل مشاهده نیست. از مالک یا مدیر فضای کاری بخواهید کارفرما را ثبت کند یا دسترسی مناسب را فراهم کند.'
                      : '',
              },
              contractor: {
                  title: 'ثبت پیمانکار اصلی',
                  destination: 'دفتر طرف‌حساب‌های فضای کاری',
                  href: '/workspaces/' + workspace.id + '/operations/parties',
                  action: 'باز کردن دفتر طرف‌حساب‌ها',
                  intro: 'پیمانکار اصلی باید به‌عنوان تأمین‌کننده یا طرف تجاری دو‌نقشی ثبت شده باشد.',
                  create: 'در فرم «ثبت طرف تجاری»، نوع «تأمین‌کننده» یا «هر دو» را انتخاب و اطلاعات پیمانکار را ذخیره کنید.',
                  permission: !props.canViewPartnerDirectory
                      ? 'فهرست طرف‌حساب‌ها در سطح کل فضای کاری است و برای نقش فعلی قابل مشاهده نیست. از مالک یا مدیر فضای کاری بخواهید پیمانکار را ثبت کند یا دسترسی مناسب را فراهم کند.'
                      : '',
              },
              cost_center: {
                  title: 'ثبت مرکز هزینه',
                  destination: 'دفترکل و مراکز هزینه',
                  href: '/workspaces/' + workspace.id + '/ledger#cost-centers',
                  action: 'رفتن به بخش مراکز هزینه',
                  intro: 'مرکز هزینه باید در همین فضای کاری فعال باشد و با شعبه انتخاب‌شده در پروژه سازگار باشد.',
                  create: 'نام مرکز هزینه را ثبت کنید و در صورت شعبه‌ای بودن، همان شعبه پروژه را انتخاب کنید. کد مرکز هزینه به‌صورت خودکار ساخته می‌شود.',
                  permission:
                      !props.canManageFinance || !props.canViewFinance
                          ? 'برای ورود به دفترکل و ثبت مرکز هزینه، مجوز مشاهده و مدیریت مالی لازم است. از مالک یا مدیر مالی فضای کاری بخواهید این مرکز را ثبت کند یا مجوزهای لازم را بدهد.'
                          : '',
              },
          }[setupDialog]
        : null;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset(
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
                                <p className="text-xs text-muted-foreground">
                                    شناسه پروژه پس از ثبت به‌صورت خودکار تولید
                                    می‌شود.
                                </p>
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
                                    options={clientOptions}
                                    emptyLabel="کارفرمایی ثبت نشده · مشاهده راهنمای ایجاد"
                                    onEmptyClick={() =>
                                        setSetupDialog('client')
                                    }
                                />
                                <SelectField
                                    label="پیمانکار اصلی"
                                    value={form.data.contractor_party_id}
                                    onChange={(v) =>
                                        form.setData('contractor_party_id', v)
                                    }
                                    options={contractorOptions}
                                    emptyLabel="پیمانکار اصلی ثبت نشده · مشاهده راهنمای ایجاد"
                                    onEmptyClick={() =>
                                        setSetupDialog('contractor')
                                    }
                                />
                                <SelectField
                                    label="مرکز هزینه"
                                    value={form.data.cost_center_id}
                                    onChange={(v) =>
                                        form.setData('cost_center_id', v)
                                    }
                                    options={visibleCostCenters.map(
                                        (center) => ({
                                            value: String(center.id),
                                            label:
                                                center.code +
                                                ' · ' +
                                                center.name,
                                        }),
                                    )}
                                    emptyLabel="مرکز هزینه قابل انتخابی نیست · مشاهده راهنمای ایجاد"
                                    onEmptyClick={() =>
                                        setSetupDialog('cost_center')
                                    }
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

                <Dialog
                    open={setupDialog !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setSetupDialog(null);
                            setRefreshFeedback('');
                        }
                    }}
                >
                    {setupDialog && setupGuide && (
                        <DialogContent className="max-h-[92vh] overflow-y-auto p-0 sm:max-w-2xl">
                            <div className="relative overflow-hidden border-b bg-gradient-to-l from-primary/10 via-background to-indigo-500/[0.06]">
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute -top-16 -left-12 size-48 rounded-full bg-primary/10 blur-3xl"
                                />
                                <div className="relative p-6 sm:p-8">
                                    <div className="flex items-center gap-3">
                                        <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl border border-primary/15 bg-background/80 text-primary shadow-sm">
                                            {setupDialog === 'cost_center' ? (
                                                <Landmark className="size-6" />
                                            ) : (
                                                <Users className="size-6" />
                                            )}
                                        </div>
                                        <div className="space-y-1">
                                            <p className="text-xs font-semibold tracking-wide text-primary">
                                                راهنمای تکمیل اطلاعات پروژه
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {workspace.name}
                                            </p>
                                        </div>
                                    </div>
                                    <DialogHeader className="mt-5 gap-3 text-right">
                                        <DialogTitle className="text-xl leading-8 font-bold sm:text-2xl">
                                            برای انتخاب {setupGuide.title}،
                                            ابتدا آن را ثبت کنید
                                        </DialogTitle>
                                        <DialogDescription className="text-sm leading-7">
                                            {setupGuide.intro}
                                        </DialogDescription>
                                    </DialogHeader>
                                </div>
                            </div>

                            <div className="space-y-5 p-6 sm:p-8">
                                {setupGuide.permission ? (
                                    <div
                                        role="alert"
                                        className="flex gap-3 rounded-xl border border-amber-500/30 bg-amber-500/[0.07] p-4 text-sm leading-7"
                                    >
                                        <ShieldAlert className="mt-1 size-5 shrink-0 text-amber-600" />
                                        <p>{setupGuide.permission}</p>
                                    </div>
                                ) : (
                                    <>
                                        <div className="rounded-xl border bg-muted/25 p-4 sm:p-5">
                                            <div className="mb-4 flex items-center gap-2 font-semibold">
                                                <ClipboardList className="size-4 text-primary" />
                                                <span>مراحل انجام کار</span>
                                            </div>
                                            <ol className="space-y-4">
                                                <li className="flex gap-3">
                                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        ۱
                                                    </span>
                                                    <div className="space-y-1">
                                                        <p className="text-sm font-semibold">
                                                            ورود به بخش مربوط
                                                        </p>
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            {
                                                                setupGuide.destination
                                                            }{' '}
                                                            را در برگه جدید باز
                                                            کنید.
                                                        </p>
                                                    </div>
                                                </li>
                                                <li className="flex gap-3">
                                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        ۲
                                                    </span>
                                                    <div className="space-y-1">
                                                        <p className="text-sm font-semibold">
                                                            ثبت اطلاعات
                                                        </p>
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            {setupGuide.create}
                                                        </p>
                                                    </div>
                                                </li>
                                                <li className="flex gap-3">
                                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        ۳
                                                    </span>
                                                    <div className="space-y-1">
                                                        <p className="text-sm font-semibold">
                                                            بازگشت به فرم پروژه
                                                        </p>
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            برگه پروژه باز
                                                            می‌ماند؛ پس از ثبت،
                                                            به همین‌جا برگردید و
                                                            فهرست را تازه‌سازی
                                                            کنید تا گزینه جدید
                                                            قابل انتخاب شود.
                                                        </p>
                                                    </div>
                                                </li>
                                            </ol>
                                        </div>
                                        <div className="flex items-start gap-3 rounded-xl border border-primary/15 bg-primary/[0.04] p-4 text-sm leading-6 text-muted-foreground">
                                            <Building2 className="mt-0.5 size-5 shrink-0 text-primary" />
                                            <p>
                                                اطلاعات فقط در محدوده همین فضای
                                                کاری ثبت و نمایش داده می‌شود.
                                                برای حفظ اطلاعاتی که در فرم پروژه
                                                وارد کرده‌اید، بخش ثبت در برگه
                                                جداگانه باز می‌شود.
                                            </p>
                                        </div>
                                    </>
                                )}

                                {refreshFeedback && (
                                    <p
                                        role="status"
                                        aria-live="polite"
                                        className="rounded-lg border border-amber-500/25 bg-amber-500/[0.06] px-4 py-3 text-sm leading-6"
                                    >
                                        {refreshFeedback}
                                    </p>
                                )}

                                <div className="flex flex-col-reverse gap-3 border-t pt-5 sm:flex-row sm:items-center sm:justify-between">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => {
                                            setSetupDialog(null);
                                            setRefreshFeedback('');
                                        }}
                                    >
                                        بازگشت به فرم پروژه
                                    </Button>
                                    {setupGuide.permission ? null : (
                                        <div className="flex flex-col gap-2 sm:flex-row">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={refreshingReferences}
                                                onClick={
                                                    refreshProjectReferences
                                                }
                                            >
                                                <RefreshCw
                                                    className={
                                                        refreshingReferences
                                                            ? 'ml-2 size-4 animate-spin'
                                                            : 'ml-2 size-4'
                                                    }
                                                />
                                                {refreshingReferences
                                                    ? 'در حال بررسی…'
                                                    : 'به‌روزرسانی فهرست'}
                                            </Button>
                                            <Button asChild>
                                                <a
                                                    href={setupGuide.href}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {setupGuide.action}
                                                    <ArrowUpRight className="mr-2 size-4" />
                                                </a>
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </DialogContent>
                    )}
                </Dialog>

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
