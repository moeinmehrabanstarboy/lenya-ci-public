import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    ArrowRight,
    BadgeCheck,
    Banknote,
    CalendarDays,
    FileText,
    LockKeyhole,
    Plus,
    Users,
} from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { formatPersianDate } from '@/lib/persian-calendar';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { Label } from '@/components/ui/label';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { formatCurrencyAmount } from '@/lib/finance';

type JsonValue = string | number | boolean | null | JsonValue[] | JsonObject;
type JsonObject = { [key: string]: JsonValue };
type Branch = { id: number; name: string };
type CostCenter = { id: number; name: string; branch_id: number | null };
type Employee = {
    id: number;
    code: string;
    name: string;
    status: string;
    branch: string | null;
    costCenter: string | null;
};
type Contract = {
    id: number;
    employeeId: number;
    employeeCode: string | null;
    employeeName: string | null;
    number: string;
    jobTitle: string;
    departmentName: string | null;
    costCenterName: string | null;
    weeklyWorkingHours: string | null;
    startsOn: string;
    endsOn: string | null;
    baseSalary: string | null;
    currency: string;
    status: string;
};
type Slip = { id: number; employeeCode: string | null; status: string };
type Period = {
    id: number;
    code: string;
    title: string;
    startsOn: string;
    endsOn: string;
    status: string;
    runsCount: number;
};
type Run = {
    id: number;
    periodCode: string | null;
    branchId: number | null;
    revision: number;
    status: string;
    currency: string;
    employeeCount: number;
    grossTotal: string | null;
    deductionTotal: string | null;
    taxTotal: string | null;
    employeeInsuranceTotal: string | null;
    netTotal: string | null;
    journalEntryId: number | null;
    taxRuleVersion: string | null;
    insuranceRuleVersion: string | null;
    slips: Slip[];
};
type RuleSet = {
    id: number;
    type: 'income_tax' | 'social_insurance';
    version: string;
    name: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    sourceAuthority: string | null;
    sourceReference: string | null;
    status: string;
    reviewedBy: string | null;
    reviewedAt: string | null;
};
type ChartAccount = {
    id: number;
    code: string;
    name: string;
    account_type: string;
    normal_side: string;
};
type Props = {
    today: string;
    workspace: { id: number; name: string; currency: string | null };
    canManage: boolean;
    canViewCompensation: boolean;
    employees: Employee[];
    contracts: Contract[];
    periods: Period[];
    runs: Run[];
    ruleSets: RuleSet[];
    branches: Branch[];
    costCenters: CostCenter[];
    chartAccounts: ChartAccount[];
};

const taxDefaults = JSON.stringify(
    {
        basis: 'year_to_date',
        exemption: '0',
        base_salary_taxable: true,
        brackets: [{ up_to: null, rate: '0' }],
    },
    null,
    2,
);
const insuranceDefaults = JSON.stringify(
    { base_salary_insurable: true, employee_rate: '0', employer_rate: '0' },
    null,
    2,
);
const formatCompensation = (amount: string | null, currency: string): string =>
    amount === null ? 'محرمانه' : formatCurrencyAmount(amount, currency);

const statusText: Record<string, string> = {
    draft: 'پیش‌نویس',
    active: 'فعال',
    calculated: 'محاسبه‌شده',
    approved: 'تأییدشده',
    posted: 'ثبت در دفترکل',
    locked: 'قفل‌شده',
    issued: 'صادرشده',
    on_leave: 'مرخصی',
    suspended: 'تعلیق',
    termination_scheduled: 'خاتمه برنامه‌ریزی‌شده',
    terminated: 'خاتمه‌یافته',
};

export default function WorkspacePayrollIndex(props: Props) {
    const { workspace, canManage } = props;
    const today = props.today;
    const [tab, setTab] = useState<'people' | 'periods' | 'rules'>('people');
    const [message, setMessage] = useState('');
    const [calcJson, setCalcJson] = useState('[]');
    const [deductionJson, setDeductionJson] = useState('{}');
    const [posting, setPosting] = useState({
        payroll_expense: '',
        employer_insurance_expense: '',
        net_payable: '',
        income_tax_payable: '',
        employee_insurance_payable: '',
        employer_insurance_payable: '',
    });

    const employeeForm = useForm({
        full_name: '',
        national_id: '',
        mobile_phone: '',
        work_email: '',
        birth_date: '',
        hired_at: today,
        branch_id: '',
        cost_center_id: '',
    });
    const contractForm = useForm({
        employee_id: '',
        employment_type: 'permanent',
        job_title: 'همکار',
        department_name: '',
        starts_on: today,
        ends_on: '',
        pay_frequency: 'monthly',
        base_salary: '',
        weekly_working_hours: '',
        branch_id: '',
        cost_center_id: '',
    });
    const periodForm = useForm({
        period_code: '',
        title: '',
        starts_on: today,
        ends_on: today,
        payable_on: '',
        pay_frequency: 'monthly',
    });
    const runForm = useForm({
        period_id: '',
        branch_id: '',
        currency: workspace.currency ?? 'IRR',
        idempotency_key: '',
    });
    const ruleForm = useForm({
        rule_type: 'income_tax',
        version: '',
        name: '',
        effective_from: today,
        effective_to: '',
        source_authority: '',
        source_reference: '',
        source_document_date: '',
        source_url: '',
        rules_json: taxDefaults,
    });

    const submitPost = (path: string, data: Record<string, JsonValue> = {}) => {
        setMessage('');
        router.post('/workspaces/' + workspace.id + '/payroll/' + path, data, {
            preserveScroll: true,
            onSuccess: () => setMessage('عملیات با موفقیت انجام شد.'),
            onError: () =>
                setMessage('عملیات انجام نشد؛ خطاهای فرم را بررسی کنید.'),
        });
    };

    const submitRules = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        let rules: JsonObject;
        try {
            const parsedRules: unknown = JSON.parse(ruleForm.data.rules_json);
            if (
                !parsedRules ||
                typeof parsedRules !== 'object' ||
                Array.isArray(parsedRules)
            )
                throw new Error('Invalid rules');
            rules = parsedRules as JsonObject;
        } catch {
            setMessage('ساختار قواعد باید JSON معتبر باشد.');
            return;
        }
        router.post(
            '/workspaces/' + workspace.id + '/payroll/rule-sets',
            {
                rule_type: ruleForm.data.rule_type,
                version: ruleForm.data.version,
                name: ruleForm.data.name,
                effective_from: ruleForm.data.effective_from,
                effective_to: ruleForm.data.effective_to || null,
                source_authority: ruleForm.data.source_authority || null,
                source_reference: ruleForm.data.source_reference || null,
                source_document_date:
                    ruleForm.data.source_document_date || null,
                source_url: ruleForm.data.source_url || null,
                rules,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    ruleForm.reset(
                        'version',
                        'name',
                        'source_authority',
                        'source_reference',
                        'source_document_date',
                        'source_url',
                    );
                    setMessage('پیش‌نویس قواعد ذخیره شد.');
                },
                onError: () =>
                    setMessage('ذخیره قواعد انجام نشد؛ ورودی‌ها را بررسی کنید.'),
            },
        );
    };

    const calculate = (run: Run) => {
        let employeeInputs: JsonValue[];
        try {
            const parsedInputs: unknown = JSON.parse(calcJson);
            if (!Array.isArray(parsedInputs)) throw new Error('Expected array');
            employeeInputs = parsedInputs as JsonValue[];
        } catch {
            setMessage('ورودی متغیر باید آرایه JSON معتبر باشد.');
            return;
        }
        submitPost('runs/' + run.id + '/calculate', {
            employee_inputs: employeeInputs,
        });
    };

    const postLedger = (run: Run) => {
        let deductionAccounts: JsonObject;
        try {
            const parsedAccounts: unknown = JSON.parse(deductionJson);
            if (
                !parsedAccounts ||
                typeof parsedAccounts !== 'object' ||
                Array.isArray(parsedAccounts)
            )
                throw new Error('Expected object');
            deductionAccounts = parsedAccounts as JsonObject;
        } catch {
            setMessage('نگاشت کسورات باید شیء JSON معتبر باشد.');
            return;
        }
        if (Object.values(posting).some((value) => value === '')) {
            setMessage('تمام حساب‌های دفترکل را انتخاب کنید.');
            return;
        }
        const chartAccounts = Object.fromEntries(
            Object.entries(posting).map(([key, value]) => [key, Number(value)]),
        );
        submitPost('runs/' + run.id + '/post-ledger', {
            chart_accounts: {
                ...chartAccounts,
                deduction_accounts: deductionAccounts,
            },
        });
    };

    const expenseAccounts = props.chartAccounts.filter(
        (item) =>
            item.account_type === 'expense' && item.normal_side === 'debit',
    );
    const liabilityAccounts = props.chartAccounts.filter(
        (item) =>
            item.account_type === 'liability' && item.normal_side === 'credit',
    );

    return (
        <>
            <Head title={'حقوق و دستمزد ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--payroll mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>حقوق و دستمزد</>}
                    description={
                        <>
                            {workspace.name} · پرسنل، قرارداد، قواعد و فیش حقوقی
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={'/workspaces/' + workspace.id + '/ledger'}
                                className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight className="size-4" /> بازگشت به
                                دفترکل
                            </Link>
                        </>
                    }
                    dataTourTarget="payroll-overview"
                    actions={
                        <>
                            <div className="flex flex-wrap items-center gap-2">
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/payroll/components'
                                    }
                                    className="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                                >
                                    کاتالوگ مولفه‌های حقوق
                                </Link>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/payroll/time-entries'
                                    }
                                    className="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                                >
                                    کارکرد و مرخصی
                                </Link>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/payroll/contract-revisions'
                                    }
                                    className="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                                >
                                    اصلاحیه قراردادها
                                </Link>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/payroll/corrections'
                                    }
                                    className="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                                >
                                    اصلاح حقوق دوره‌های نهایی‌شده
                                </Link>
                                <div className="rounded-lg border px-4 py-2 text-sm">
                                    واحد پول سازمان:{' '}
                                    <strong>
                                        {workspace.currency ?? 'تنظیم‌نشده'}
                                    </strong>
                                </div>
                            </div>
                        </>
                    }
                />

                {message ? (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {message}
                    </p>
                ) : null}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Users className="size-4" />
                            پرسنل
                        </div>
                        <p className="mt-2 text-2xl font-bold">
                            {props.employees.length}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <CalendarDays className="size-4" />
                            دوره‌ها
                        </div>
                        <p className="mt-2 text-2xl font-bold">
                            {props.periods.length}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <FileText className="size-4" />
                            اجراها
                        </div>
                        <p className="mt-2 text-2xl font-bold">
                            {props.runs.length}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <BadgeCheck className="size-4" />
                            قواعد فعال
                        </div>
                        <p className="mt-2 text-2xl font-bold">
                            {
                                props.ruleSets.filter(
                                    (item) => item.status === 'active',
                                ).length
                            }
                        </p>
                    </article>
                </section>

                <nav
                    className="flex flex-wrap gap-2 border-b pb-3"
                    aria-label="بخش‌های حقوق و دستمزد"
                >
                    {(
                        [
                            ['people', 'پرسنل و قراردادها'],
                            ['periods', 'دوره‌ها و اجراها'],
                            ['rules', 'قواعد قانونی'],
                        ] as const
                    ).map(([key, label]) => (
                        <button
                            key={key}
                            id={'payroll-section-toggle-' + key}
                            data-lenya-tour-target={'payroll-' + key}
                            type="button"
                            aria-pressed={tab === key}
                            onClick={() => setTab(key)}
                            className={
                                'rounded-lg px-4 py-2 text-sm font-medium ' +
                                (tab === key
                                    ? 'bg-primary text-primary-foreground'
                                    : 'border hover:bg-accent')
                            }
                        >
                            {label}
                        </button>
                    ))}
                </nav>

                {tab === 'people' ? (
                    <section
                        id="payroll-section-people"
                        aria-labelledby="payroll-section-toggle-people"
                        className="grid gap-6 xl:grid-cols-[minmax(350px,.9fr)_minmax(0,1.1fr)]"
                    >
                        <div className="order-2 space-y-4 xl:order-2">
                            <h2
                                id="payroll-employee-list-title"
                                className="text-lg font-semibold"
                            >
                                فهرست پرسنل
                            </h2>
                            {props.employees.length === 0 ? (
                                <div className="rounded-xl border p-8 text-center text-sm text-muted-foreground">
                                    هنوز پرسنلی ثبت نشده است.
                                </div>
                            ) : (
                                <div
                                    role="region"
                                    aria-labelledby="payroll-employee-list-title"
                                    tabIndex={0}
                                    className="overflow-x-auto rounded-xl border focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    <table className="w-full min-w-[600px] text-sm">
                                        <thead className="bg-muted/50 text-right">
                                            <tr>
                                                <th className="p-3">کد</th>
                                                <th className="p-3">نام</th>
                                                <th className="p-3">شعبه</th>
                                                <th className="p-3">
                                                    مرکز هزینه
                                                </th>
                                                <th className="p-3">وضعیت</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {props.employees.map((employee) => (
                                                <tr
                                                    key={employee.id}
                                                    className="border-t"
                                                >
                                                    <td className="p-3">
                                                        {employee.code}
                                                    </td>
                                                    <td className="p-3">
                                                        {employee.name}
                                                    </td>
                                                    <td className="p-3">
                                                        {employee.branch ?? '—'}
                                                    </td>
                                                    <td className="p-3">
                                                        {employee.costCenter ??
                                                            '—'}
                                                    </td>
                                                    <td className="p-3">
                                                        {statusText[
                                                            employee.status
                                                        ] ?? employee.status}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <h2 className="pt-4 text-lg font-semibold">
                                قراردادها
                            </h2>
                            {props.contracts.length === 0 ? (
                                <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                                    قراردادی ثبت نشده است.
                                </p>
                            ) : (
                                props.contracts.map((contract) => (
                                    <article
                                        key={contract.id}
                                        className="flex flex-col gap-2 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div>
                                            <p className="font-semibold">
                                                {contract.employeeName} ·{' '}
                                                {contract.jobTitle}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {contract.number} ·{' '}
                                                {contract.employeeCode} ·{' '}
                                                {formatPersianDate(
                                                    contract.startsOn,
                                                )}{' '}
                                                تا{' '}
                                                {contract.endsOn
                                                    ? formatPersianDate(
                                                          contract.endsOn,
                                                      )
                                                    : 'بدون پایان'}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {contract.departmentName ??
                                                    'بدون واحد سازمانی'}
                                                {' · '}
                                                {contract.costCenterName ??
                                                    'مرکز هزینه پرسنل'}
                                                {contract.weeklyWorkingHours !==
                                                null
                                                    ? ' · ' +
                                                      contract.weeklyWorkingHours +
                                                      ' ساعت در هفته'
                                                    : ''}
                                            </p>
                                            <p className="mt-1 text-sm">
                                                {formatCompensation(
                                                    contract.baseSalary,
                                                    contract.currency,
                                                )}{' '}
                                                ·{' '}
                                                {statusText[contract.status] ??
                                                    contract.status}
                                            </p>
                                        </div>
                                        {canManage &&
                                        contract.status === 'draft' ? (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    submitPost(
                                                        'contracts/' +
                                                            contract.id +
                                                            '/activate',
                                                    )
                                                }
                                            >
                                                فعال‌سازی قرارداد
                                            </Button>
                                        ) : null}
                                    </article>
                                ))
                            )}
                        </div>

                        {canManage ? (
                            <div className="order-1 space-y-5 xl:order-1">
                                <BusinessTaskSection
                                    className="payroll-employee-create-card"
                                    title="ثبت پرسنل"
                                    description="نام پرسنل را وارد کنید؛ اطلاعات تکمیلی در صورت نیاز در دسترس است."
                                >
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            employeeForm.post(
                                                '/workspaces/' +
                                                    workspace.id +
                                                    '/payroll/employees',
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        employeeForm.reset(),
                                                },
                                            );
                                        }}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-employee-full-name">
                                                نام و نام خانوادگی
                                            </Label>
                                            <Input
                                                id="payroll-employee-full-name"
                                                required
                                                value={
                                                    employeeForm.data.full_name
                                                }
                                                onChange={(event) =>
                                                    employeeForm.setData(
                                                        'full_name',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    employeeForm.errors
                                                        .full_name
                                                }
                                            />
                                        </div>
                                        {!props.costCenters.some(
                                            (item) => item.branch_id === null,
                                        ) ? (
                                            <div className="rounded-lg border border-dashed bg-muted/30 p-3 text-sm">
                                                <p className="text-muted-foreground">
                                                    مرکز هزینه پیش‌فرضی برای این
                                                    فضای کاری تعریف نشده است.
                                                    برای اینکه بتوانید مرکز
                                                    هزینه مشترک را به پرسنل
                                                    اختصاص دهید، ابتدا آن را در
                                                    بخش مراکز هزینه ایجاد کنید.
                                                </p>
                                                <Link
                                                    href={
                                                        '/workspaces/' +
                                                        workspace.id +
                                                        '/ledger?return=payroll#cost-centers'
                                                    }
                                                    className="mt-2 inline-flex min-h-10 items-center gap-2 font-medium text-primary hover:underline"
                                                >
                                                    مدیریت و ایجاد مرکز هزینه
                                                    <ArrowRight className="size-4" />
                                                </Link>
                                            </div>
                                        ) : null}
                                        <details className="rounded-xl border p-3">
                                            <summary className="cursor-pointer text-sm font-medium">
                                                اطلاعات تکمیلی پرسنل (اختیاری)
                                            </summary>
                                            <div className="mt-4 space-y-4">
                                                <div className="space-y-2">
                                                    <Label htmlFor="employee-national-id">
                                                        کد ملی / شناسه هویتی
                                                    </Label>
                                                    <Input
                                                        id="employee-national-id"
                                                        maxLength={64}
                                                        autoComplete="off"
                                                        dir="ltr"
                                                        value={
                                                            employeeForm.data
                                                                .national_id
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'national_id',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            employeeForm.errors
                                                                .national_id
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="employee-mobile-phone">
                                                        شماره تلفن همراه
                                                    </Label>
                                                    <Input
                                                        id="employee-mobile-phone"
                                                        type="tel"
                                                        maxLength={64}
                                                        autoComplete="tel"
                                                        dir="ltr"
                                                        value={
                                                            employeeForm.data
                                                                .mobile_phone
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'mobile_phone',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            employeeForm.errors
                                                                .mobile_phone
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="employee-work-email">
                                                        ایمیل کاری
                                                    </Label>
                                                    <Input
                                                        id="employee-work-email"
                                                        type="email"
                                                        maxLength={180}
                                                        autoComplete="work email"
                                                        dir="ltr"
                                                        value={
                                                            employeeForm.data
                                                                .work_email
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'work_email',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            employeeForm.errors
                                                                .work_email
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="employee-birth-date">
                                                        تاریخ تولد
                                                    </Label>
                                                    <PersianDateInput
                                                        id="employee-birth-date"
                                                        type="date"
                                                        max={
                                                            employeeForm.data
                                                                .hired_at
                                                        }
                                                        value={
                                                            employeeForm.data
                                                                .birth_date
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'birth_date',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            employeeForm.errors
                                                                .birth_date
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="payroll-employee-hired-at">
                                                        تاریخ استخدام
                                                    </Label>
                                                    <PersianDateInput
                                                        id="payroll-employee-hired-at"
                                                        type="date"
                                                        required
                                                        value={
                                                            employeeForm.data
                                                                .hired_at
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'hired_at',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="payroll-employee-branch">
                                                        شعبه
                                                    </Label>
                                                    <select
                                                        id="payroll-employee-branch"
                                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                        value={
                                                            employeeForm.data
                                                                .branch_id
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'branch_id',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            کل فضای کاری
                                                        </option>
                                                        {props.branches.map(
                                                            (item) => (
                                                                <option
                                                                    key={
                                                                        item.id
                                                                    }
                                                                    value={
                                                                        item.id
                                                                    }
                                                                >
                                                                    {item.name}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="payroll-employee-cost-center">
                                                        مرکز هزینه
                                                    </Label>
                                                    <select
                                                        id="payroll-employee-cost-center"
                                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                        value={
                                                            employeeForm.data
                                                                .cost_center_id
                                                        }
                                                        onChange={(event) =>
                                                            employeeForm.setData(
                                                                'cost_center_id',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            انتخاب‌نشده
                                                        </option>
                                                        {props.costCenters.map(
                                                            (item) => (
                                                                <option
                                                                    key={
                                                                        item.id
                                                                    }
                                                                    value={
                                                                        item.id
                                                                    }
                                                                >
                                                                    {item.name}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </div>
                                            </div>
                                        </details>
                                        <Button
                                            type="submit"
                                            disabled={employeeForm.processing}
                                        >
                                            <Plus className="ms-2 size-4" />
                                            ثبت پرسنل
                                        </Button>
                                    </form>
                                </BusinessTaskSection>
                                <BusinessTaskSection
                                    className="payroll-contract-create-card"
                                    title="ثبت قرارداد کاری"
                                    description="فقط پرسنل، نوع همکاری، مبنای پرداخت و مبلغ را مشخص کنید؛ شماره قرارداد و ارز به‌صورت خودکار ثبت می‌شوند."
                                >
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            contractForm.post(
                                                '/workspaces/' +
                                                    workspace.id +
                                                    '/payroll/contracts',
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        contractForm.reset(
                                                            'job_title',
                                                            'department_name',
                                                            'base_salary',
                                                            'weekly_working_hours',
                                                            'cost_center_id',
                                                        ),
                                                },
                                            );
                                        }}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-contract-employee">
                                                پرسنل
                                            </Label>
                                            <select
                                                id="payroll-contract-employee"
                                                required
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    contractForm.data
                                                        .employee_id
                                                }
                                                onChange={(event) =>
                                                    contractForm.setData(
                                                        'employee_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    انتخاب پرسنل
                                                </option>
                                                {props.employees.map((item) => (
                                                    <option
                                                        key={item.id}
                                                        value={item.id}
                                                    >
                                                        {item.code} ·{' '}
                                                        {item.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={
                                                    contractForm.errors
                                                        .employee_id
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-contract-employment-type">
                                                نوع همکاری
                                            </Label>
                                            <select
                                                id="payroll-contract-employment-type"
                                                required
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    contractForm.data
                                                        .employment_type
                                                }
                                                onChange={(event) =>
                                                    contractForm.setData(
                                                        'employment_type',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="permanent">
                                                    تمام‌وقت دائمی
                                                </option>
                                                <option value="part_time">
                                                    پاره‌وقت
                                                </option>
                                                <option value="fixed_term">
                                                    مدت‌معین
                                                </option>
                                                <option value="project">
                                                    پروژه‌ای
                                                </option>
                                                <option value="hourly">
                                                    ساعتی
                                                </option>
                                                <option value="seasonal">
                                                    فصلی
                                                </option>
                                                <option value="internship">
                                                    کارآموزی
                                                </option>
                                            </select>
                                            <InputError
                                                message={
                                                    contractForm.errors
                                                        .employment_type
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-contract-pay-frequency">
                                                دوره پرداخت قرارداد
                                            </Label>
                                            <select
                                                id="payroll-contract-pay-frequency"
                                                required
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    contractForm.data
                                                        .pay_frequency
                                                }
                                                onChange={(event) =>
                                                    contractForm.setData(
                                                        'pay_frequency',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="monthly">
                                                    ماهانه
                                                </option>
                                                <option value="weekly">
                                                    هفتگی
                                                </option>
                                                <option value="daily">
                                                    روزانه
                                                </option>
                                                <option value="hourly">
                                                    ساعتی
                                                </option>
                                            </select>
                                            <InputError
                                                message={
                                                    contractForm.errors
                                                        .pay_frequency
                                                }
                                            />
                                            <p className="text-xs leading-5 text-muted-foreground">
                                                {contractForm.data
                                                    .pay_frequency === 'hourly'
                                                    ? 'مبلغ پایه نرخ هر ساعت است و از دقایق حضور تأییدشده محاسبه می‌شود.'
                                                    : contractForm.data
                                                            .pay_frequency ===
                                                        'daily'
                                                      ? 'نرخ روز ثبت می‌شود، اما محاسبه تا تأیید حداقل زمان روز کاری و ضابطه نیم‌روز/کسرکار متوقف است؛ یک دقیقه حضور، روز کامل محسوب نمی‌شود.'
                                                      : contractForm.data
                                                              .pay_frequency ===
                                                          'weekly'
                                                        ? 'مبلغ پایه برای یک دوره کامل هفت‌روزه است و برای دوره ناقص تسهیم نمی‌شود.'
                                                        : 'مبلغ پایه برای یک دوره ماهانه ثبت می‌شود.'}{' '}
                                                محاسبه مرخصی و اضافه‌کاری تا
                                                تأیید سیاست معتبر قانونی و
                                                قراردادی، به‌صورت خودکار اعمال
                                                نمی‌شود.
                                            </p>
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-contract-base-salary">
                                                {contractForm.data
                                                    .pay_frequency === 'hourly'
                                                    ? 'نرخ هر ساعت'
                                                    : contractForm.data
                                                            .pay_frequency ===
                                                        'daily'
                                                      ? 'نرخ هر روز'
                                                      : contractForm.data
                                                              .pay_frequency ===
                                                          'weekly'
                                                        ? 'نرخ یک دوره هفتگی'
                                                        : 'حقوق پایه ماهانه'}
                                            </Label>
                                            <Input
                                                id="payroll-contract-base-salary"
                                                required
                                                inputMode="decimal"
                                                value={
                                                    contractForm.data
                                                        .base_salary
                                                }
                                                onChange={(event) =>
                                                    contractForm.setData(
                                                        'base_salary',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    contractForm.errors
                                                        .base_salary
                                                }
                                            />
                                        </div>
                                        <details className="rounded-xl border p-3">
                                            <summary className="cursor-pointer text-sm font-medium">
                                                اطلاعات تکمیلی قرارداد (اختیاری)
                                            </summary>
                                            <div className="mt-4 space-y-4">
                                                <div className="space-y-2">
                                                    <Label htmlFor="payroll-contract-job-title">
                                                        عنوان شغلی
                                                    </Label>
                                                    <Input
                                                        id="payroll-contract-job-title"

                                                        value={
                                                            contractForm.data
                                                                .job_title
                                                        }
                                                        onChange={(event) =>
                                                            contractForm.setData(
                                                                'job_title',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="payroll-contract-department">
                                                        دپارتمان
                                                    </Label>
                                                    <Input
                                                        id="payroll-contract-department"
                                                        value={
                                                            contractForm.data
                                                                .department_name
                                                        }
                                                        onChange={(event) =>
                                                            contractForm.setData(
                                                                'department_name',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            contractForm.errors
                                                                .department_name
                                                        }
                                                    />
                                                </div>
                                                <div className="grid grid-cols-2 gap-3">
                                                    <div className="space-y-2">
                                                        <Label htmlFor="payroll-contract-starts-on">
                                                            شروع
                                                        </Label>
                                                        <PersianDateInput
                                                            id="payroll-contract-starts-on"
                                                            type="date"
                                                            required
                                                            value={
                                                                contractForm
                                                                    .data
                                                                    .starts_on
                                                            }
                                                            onChange={(event) =>
                                                                contractForm.setData(
                                                                    'starts_on',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="space-y-2">
                                                        <Label htmlFor="payroll-contract-ends-on">
                                                            پایان
                                                        </Label>
                                                        <PersianDateInput
                                                            id="payroll-contract-ends-on"
                                                            type="date"
                                                            value={
                                                                contractForm
                                                                    .data
                                                                    .ends_on
                                                            }
                                                            onChange={(event) =>
                                                                contractForm.setData(
                                                                    'ends_on',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                </div>
                                                <div className="grid gap-3 md:grid-cols-2">
                                                    <div className="space-y-2">
                                                        <Label htmlFor="payroll-contract-cost-center">
                                                            مرکز هزینه قرارداد
                                                        </Label>
                                                        <select
                                                            id="payroll-contract-cost-center"
                                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                            value={
                                                                contractForm
                                                                    .data
                                                                    .cost_center_id
                                                            }
                                                            onChange={(event) =>
                                                                contractForm.setData(
                                                                    'cost_center_id',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        >
                                                            <option value="">
                                                                استفاده از مرکز
                                                                هزینه پرسنل
                                                            </option>
                                                            {props.costCenters.map(
                                                                (item) => (
                                                                    <option
                                                                        key={
                                                                            item.id
                                                                        }
                                                                        value={
                                                                            item.id
                                                                        }
                                                                    >
                                                                        {
                                                                            item.name
                                                                        }
                                                                        {item.branch_id ===
                                                                        null
                                                                            ? ' · عمومی'
                                                                            : ''}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                        <InputError
                                                            message={
                                                                contractForm
                                                                    .errors
                                                                    .cost_center_id
                                                            }
                                                        />
                                                    </div>
                                                    <div className="space-y-2">
                                                        <Label htmlFor="payroll-contract-weekly-hours">
                                                            ساعات کاری هفتگی
                                                            (اختیاری)
                                                        </Label>
                                                        <Input
                                                            id="payroll-contract-weekly-hours"
                                                            type="number"
                                                            inputMode="decimal"
                                                            min="0.01"
                                                            max="168"
                                                            step="0.01"
                                                            value={
                                                                contractForm
                                                                    .data
                                                                    .weekly_working_hours
                                                            }
                                                            onChange={(event) =>
                                                                contractForm.setData(
                                                                    'weekly_working_hours',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                        <InputError
                                                            message={
                                                                contractForm
                                                                    .errors
                                                                    .weekly_working_hours
                                                            }
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        </details>
                                        <Button
                                            type="submit"
                                            disabled={contractForm.processing}
                                        >
                                            ثبت قرارداد
                                        </Button>
                                    </form>
                                </BusinessTaskSection>
                            </div>
                        ) : null}
                    </section>
                ) : null}

                {tab === 'periods' ? (
                    <section
                        id="payroll-section-periods"
                        aria-labelledby="payroll-section-toggle-periods"
                        className="space-y-6"
                    >
                        {canManage ? (
                            <div className="grid gap-6 xl:grid-cols-2">
                                <BusinessTaskSection
                                    className="payroll-period-create-card"
                                    title="تعریف دوره حقوق"
                                    description="بازه محاسبه و تاریخ پرداخت دوره حقوق را مشخص کنید."
                                >
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            periodForm.post(
                                                '/workspaces/' +
                                                    workspace.id +
                                                    '/payroll/periods',
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        periodForm.reset(
                                                            'period_code',
                                                            'title',
                                                        ),
                                                },
                                            );
                                        }}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-period-code">
                                                کد دوره
                                            </Label>
                                            <Input
                                                id="payroll-period-code"
                                                required
                                                value={
                                                    periodForm.data.period_code
                                                }
                                                onChange={(event) =>
                                                    periodForm.setData(
                                                        'period_code',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    periodForm.errors
                                                        .period_code
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-period-title">
                                                عنوان
                                            </Label>
                                            <Input
                                                id="payroll-period-title"
                                                required
                                                value={periodForm.data.title}
                                                onChange={(event) =>
                                                    periodForm.setData(
                                                        'title',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-period-pay-frequency">
                                                دوره پرداخت
                                            </Label>
                                            <select
                                                id="payroll-period-pay-frequency"
                                                required
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    periodForm.data
                                                        .pay_frequency
                                                }
                                                onChange={(event) =>
                                                    periodForm.setData(
                                                        'pay_frequency',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="monthly">
                                                    ماهانه
                                                </option>
                                                <option value="weekly">
                                                    هفتگی
                                                </option>
                                                <option value="daily">
                                                    روزانه
                                                </option>
                                                <option value="hourly">
                                                    ساعتی
                                                </option>
                                            </select>
                                            <InputError
                                                message={
                                                    periodForm.errors
                                                        .pay_frequency
                                                }
                                            />
                                            {periodForm.data.pay_frequency ===
                                            'weekly' ? (
                                                <p className="text-xs leading-5 text-muted-foreground">
                                                    دوره هفتگی باید دقیقاً هفت
                                                    روز تقویمی باشد. محاسبه دوره
                                                    ناقص یا اعمال مرخصی و
                                                    اضافه‌کاری تا تعیین سیاست
                                                    معتبر غیرفعال است.
                                                </p>
                                            ) : periodForm.data
                                                  .pay_frequency === 'daily' ? (
                                                <p className="text-xs leading-5 text-muted-foreground">
                                                    محاسبه روزانه بر اساس تعداد
                                                    روزهای حضور تأییدشده انجام
                                                    می‌شود؛ مرخصی و اضافه‌کاری تا
                                                    تعیین سیاست معتبر باعث توقف
                                                    اجرا می‌شود.
                                                </p>
                                            ) : periodForm.data
                                                  .pay_frequency ===
                                              'hourly' ? (
                                                <p className="text-xs leading-5 text-muted-foreground">
                                                    دوره ساعتی از مجموع دقایق
                                                    حضور تأییدشده استفاده می‌کند؛
                                                    مرخصی و اضافه‌کاری تا تعیین
                                                    سیاست معتبر باعث توقف اجرا
                                                    می‌شود.
                                                </p>
                                            ) : null}
                                        </div>
                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="space-y-2">
                                                <Label htmlFor="payroll-period-starts-on">
                                                    از
                                                </Label>
                                                <PersianDateInput
                                                    id="payroll-period-starts-on"
                                                    type="date"
                                                    required
                                                    value={
                                                        periodForm.data
                                                            .starts_on
                                                    }
                                                    onChange={(event) =>
                                                        periodForm.setData(
                                                            'starts_on',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-2">
                                                <Label htmlFor="payroll-period-ends-on">
                                                    تا
                                                </Label>
                                                <PersianDateInput
                                                    id="payroll-period-ends-on"
                                                    type="date"
                                                    required
                                                    value={
                                                        periodForm.data.ends_on
                                                    }
                                                    onChange={(event) =>
                                                        periodForm.setData(
                                                            'ends_on',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-period-payable-on">
                                                تاریخ پرداخت
                                            </Label>
                                            <PersianDateInput
                                                id="payroll-period-payable-on"
                                                type="date"
                                                value={
                                                    periodForm.data.payable_on
                                                }
                                                onChange={(event) =>
                                                    periodForm.setData(
                                                        'payable_on',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={periodForm.processing}
                                        >
                                            ساخت دوره
                                        </Button>
                                    </form>
                                </BusinessTaskSection>
                                <BusinessTaskSection
                                    className="payroll-run-create-card"
                                    title="ایجاد اجرای حقوق"
                                    description="برای دوره پیش‌نویس انتخاب‌شده اجرای محاسبه حقوق را بسازید."
                                >
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            runForm.post(
                                                '/workspaces/' +
                                                    workspace.id +
                                                    '/payroll/runs',
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        runForm.reset(
                                                            'idempotency_key',
                                                        ),
                                                },
                                            );
                                        }}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-run-period">
                                                دوره
                                            </Label>
                                            <select
                                                id="payroll-run-period"
                                                required
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={runForm.data.period_id}
                                                onChange={(event) =>
                                                    runForm.setData(
                                                        'period_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    انتخاب دوره
                                                </option>
                                                {props.periods
                                                    .filter(
                                                        (item) =>
                                                            item.status ===
                                                            'draft',
                                                    )
                                                    .map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.code} ·{' '}
                                                            {item.title}
                                                        </option>
                                                    ))}
                                            </select>
                                            <InputError
                                                message={
                                                    runForm.errors.period_id
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-run-branch">
                                                شعبه
                                            </Label>
                                            <select
                                                id="payroll-run-branch"
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={runForm.data.branch_id}
                                                onChange={(event) =>
                                                    runForm.setData(
                                                        'branch_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    کل فضای کاری
                                                </option>
                                                {props.branches.map((item) => (
                                                    <option
                                                        key={item.id}
                                                        value={item.id}
                                                    >
                                                        {item.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-run-currency">
                                                ارز
                                            </Label>
                                            <Input
                                                id="payroll-run-currency"
                                                required
                                                maxLength={3}
                                                value={runForm.data.currency}
                                                onChange={(event) =>
                                                    runForm.setData(
                                                        'currency',
                                                        event.target.value.toUpperCase(),
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-run-idempotency-key">
                                                کلید یکتای اجرا
                                            </Label>
                                            <Input
                                                id="payroll-run-idempotency-key"
                                                required
                                                minLength={8}
                                                value={
                                                    runForm.data.idempotency_key
                                                }
                                                onChange={(event) =>
                                                    runForm.setData(
                                                        'idempotency_key',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={runForm.processing}
                                        >
                                            ایجاد اجرا
                                        </Button>
                                    </form>
                                </BusinessTaskSection>
                            </div>
                        ) : null}

                        <div className="space-y-3">
                            <h2 className="font-semibold">دوره‌ها</h2>
                            {props.periods.length === 0 ? (
                                <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                                    هنوز دوره‌ای ایجاد نشده است.
                                </p>
                            ) : (
                                props.periods.map((period) => (
                                    <article
                                        key={period.id}
                                        className="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div>
                                            <p className="font-semibold">
                                                {period.title} · {period.code}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {formatPersianDate(
                                                    period.startsOn,
                                                )}{' '}
                                                تا{' '}
                                                {formatPersianDate(
                                                    period.endsOn,
                                                )}{' '}
                                                · اجراها: {period.runsCount} ·{' '}
                                                {statusText[period.status] ??
                                                    period.status}
                                            </p>
                                        </div>
                                        {canManage &&
                                        period.status === 'draft' &&
                                        period.runsCount > 0 ? (
                                            <Button
                                                variant="outline"
                                                type="button"
                                                onClick={() =>
                                                    submitPost(
                                                        'periods/' +
                                                            period.id +
                                                            '/lock',
                                                    )
                                                }
                                            >
                                                <LockKeyhole className="ms-2 size-4" />
                                                قفل دوره
                                            </Button>
                                        ) : null}
                                    </article>
                                ))
                            )}
                        </div>

                        <div className="space-y-3">
                            <h2 className="font-semibold">اجراهای حقوق</h2>
                            {props.runs.length === 0 ? (
                                <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                                    اجرایی برای محاسبه وجود ندارد.
                                </p>
                            ) : (
                                props.runs.map((run) => (
                                    <article
                                        key={run.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                                            <div>
                                                <p className="font-semibold">
                                                    {run.periodCode} · نسخه{' '}
                                                    {run.revision}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {run.employeeCount} پرسنل ·{' '}
                                                    {statusText[run.status] ??
                                                        run.status}{' '}
                                                    · شعبه{' '}
                                                    {run.branchId ??
                                                        'کل فضای کاری'}
                                                </p>
                                            </div>
                                            <strong>
                                                {formatCompensation(
                                                    run.netTotal,
                                                    run.currency,
                                                )}
                                            </strong>
                                        </div>
                                        <div className="grid gap-2 text-xs sm:grid-cols-3">
                                            <p>
                                                ناخالص:{' '}
                                                {formatCompensation(
                                                    run.grossTotal,
                                                    run.currency,
                                                )}
                                            </p>
                                            <p>
                                                مالیات:{' '}
                                                {formatCompensation(
                                                    run.taxTotal,
                                                    run.currency,
                                                )}
                                            </p>
                                            <p>
                                                بیمه کارمند:{' '}
                                                {formatCompensation(
                                                    run.employeeInsuranceTotal,
                                                    run.currency,
                                                )}
                                            </p>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            قواعد مالیات:{' '}
                                            {run.taxRuleVersion ?? '—'} · قواعد
                                            بیمه:{' '}
                                            {run.insuranceRuleVersion ?? '—'} ·
                                            سند دفترکل:{' '}
                                            {run.journalEntryId ?? 'ثبت‌نشده'}
                                        </p>
                                        {canManage ? (
                                            <div className="flex flex-wrap gap-2">
                                                {run.status === 'draft' ? (
                                                    <Button
                                                        size="sm"
                                                        type="button"
                                                        onClick={() =>
                                                            calculate(run)
                                                        }
                                                    >
                                                        محاسبه و ساخت فیش
                                                    </Button>
                                                ) : null}
                                                {run.status === 'calculated' ? (
                                                    <Button
                                                        size="sm"
                                                        type="button"
                                                        onClick={() =>
                                                            submitPost(
                                                                'runs/' +
                                                                    run.id +
                                                                    '/approve',
                                                            )
                                                        }
                                                    >
                                                        تأیید اجرا
                                                    </Button>
                                                ) : null}
                                                {run.status === 'approved' ? (
                                                    <Button
                                                        size="sm"
                                                        type="button"
                                                        onClick={() =>
                                                            postLedger(run)
                                                        }
                                                    >
                                                        <Banknote className="ms-2 size-4" />
                                                        ثبت در دفترکل
                                                    </Button>
                                                ) : null}
                                            </div>
                                        ) : null}
                                        {run.slips.length > 0 ? (
                                            <div className="flex flex-wrap gap-2 border-t pt-3">
                                                {run.slips.map((slip) => (
                                                    <Link
                                                        key={slip.id}
                                                        href={
                                                            '/workspaces/' +
                                                            workspace.id +
                                                            '/payroll/slips/' +
                                                            slip.id
                                                        }
                                                        className="rounded-md border px-3 py-1.5 text-xs hover:bg-accent"
                                                    >
                                                        {slip.employeeCode} ·
                                                        فیش حقوقی
                                                    </Link>
                                                ))}
                                            </div>
                                        ) : null}
                                    </article>
                                ))
                            )}
                        </div>

                        {canManage ? (
                            <section className="space-y-3 rounded-xl border p-5">
                                <h2 className="font-semibold">
                                    ورودی متغیر محاسبه
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    آرایه employee_inputs را با employee_id و
                                    کدهای ثبت‌شده در کاتالوگ مولفه‌های حقوق وارد
                                    کنید. مبلغ می‌تواند از مبلغ پیش‌فرض مولفه
                                    استفاده کند؛ شمول مالیات و بیمه فقط از
                                    تنظیمات کاتالوگ خوانده می‌شود و مقادیر ارسالی
                                    مرورگر معتبر نیستند. در مبنای year_to_date،
                                    taxable_income_ytd باید درآمد مشمول مالیات
                                    تجمعی تا پایان همین دوره (با احتساب این
                                    دوره) و tax_paid_ytd مالیات کسرشده در
                                    دوره‌های قبلی همان سال باشد؛ صفر را نیز صریح
                                    وارد کنید. بدون هر دو مقدار محاسبه متوقف
                                    می‌شود. محاسبه خودکار کارکرد و مرخصی هنوز
                                    فعال نیست.
                                </p>
                                <textarea
                                    dir="ltr"
                                    rows={6}
                                    className="w-full rounded-md border bg-background p-3 font-mono text-xs"
                                    value={calcJson}
                                    onChange={(event) =>
                                        setCalcJson(event.target.value)
                                    }
                                />
                            </section>
                        ) : null}

                        {canManage ? (
                            <section className="space-y-3 rounded-xl border p-5">
                                <h2 className="font-semibold">
                                    نگاشت حساب‌های ثبت سند
                                </h2>
                                {(
                                    [
                                        [
                                            'payroll_expense',
                                            'هزینه حقوق',
                                            expenseAccounts,
                                        ],
                                        [
                                            'employer_insurance_expense',
                                            'هزینه بیمه کارفرما',
                                            expenseAccounts,
                                        ],
                                        [
                                            'net_payable',
                                            'حقوق پرداختنی',
                                            liabilityAccounts,
                                        ],
                                        [
                                            'income_tax_payable',
                                            'مالیات حقوق پرداختنی',
                                            liabilityAccounts,
                                        ],
                                        [
                                            'employee_insurance_payable',
                                            'بیمه سهم کارمند پرداختنی',
                                            liabilityAccounts,
                                        ],
                                        [
                                            'employer_insurance_payable',
                                            'بیمه سهم کارفرما پرداختنی',
                                            liabilityAccounts,
                                        ],
                                    ] as const
                                ).map(([field, label, accounts]) => (
                                    <div
                                        key={field}
                                        className="grid gap-2 sm:grid-cols-[220px_1fr] sm:items-center"
                                    >
                                        <Label
                                            htmlFor={
                                                'payroll-posting-account-' +
                                                field
                                            }
                                        >
                                            {label}
                                        </Label>
                                        <select
                                            id={
                                                'payroll-posting-account-' +
                                                field
                                            }
                                            className="h-11 rounded-md border bg-background px-3 text-sm"
                                            value={posting[field]}
                                            onChange={(event) =>
                                                setPosting((current) => ({
                                                    ...current,
                                                    [field]: event.target.value,
                                                }))
                                            }
                                        >
                                            <option value="">
                                                انتخاب حساب
                                            </option>
                                            {accounts.map((account) => (
                                                <option
                                                    key={account.id}
                                                    value={account.id}
                                                >
                                                    {account.code} ·{' '}
                                                    {account.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                ))}
                                <div className="space-y-2">
                                    <Label htmlFor="payroll-posting-deductions-json">
                                        نگاشت کسورات (کد قلم ← شناسه حساب)، JSON
                                    </Label>
                                    <textarea
                                        id="payroll-posting-deductions-json"
                                        dir="ltr"
                                        rows={3}
                                        className="w-full rounded-md border bg-background p-3 font-mono text-xs"
                                        value={deductionJson}
                                        onChange={(event) =>
                                            setDeductionJson(event.target.value)
                                        }
                                    />
                                </div>
                            </section>
                        ) : null}
                    </section>
                ) : null}

                {tab === 'rules' ? (
                    <section
                        id="payroll-section-rules"
                        aria-labelledby="payroll-section-toggle-rules"
                        className="grid gap-6 xl:grid-cols-2"
                    >
                        <div className="space-y-3">
                            <h2 className="text-lg font-semibold">
                                نسخه‌های قواعد قانونی
                            </h2>
                            <p className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm text-muted-foreground">
                                هر نسخه ابتدا پیش‌نویس است. سازنده نمی‌تواند نسخه
                                خود را فعال کند؛ فعال‌سازی فقط توسط کاربر مستقل
                                دارای مجوز مدیریت حقوق و دستمزد و پس از بررسی
                                متن سند رسمی و بازه اعتبار آن انجام می‌شود.
                                نرخ‌های نمونه یا صفر به‌معنای قاعده قانونی
                                تأییدشده نیستند.
                            </p>
                            {props.ruleSets.length === 0 ? (
                                <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                                    قاعده‌ای ثبت نشده است؛ بدون قواعد فعال،
                                    محاسبه متوقف می‌ماند.
                                </p>
                            ) : (
                                props.ruleSets.map((rule) => (
                                    <article
                                        key={rule.id}
                                        className="space-y-2 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <strong>
                                                {rule.name} · {rule.version}
                                            </strong>
                                            <span className="rounded-full border px-3 py-1 text-xs">
                                                {statusText[rule.status] ??
                                                    rule.status}
                                            </span>
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {rule.type === 'income_tax'
                                                ? 'مالیات حقوق'
                                                : 'بیمه تأمین اجتماعی'}{' '}
                                            · {rule.effectiveFrom} تا{' '}
                                            {rule.effectiveTo ?? 'نامحدود'}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            مرجع:{' '}
                                            {rule.sourceAuthority ?? 'ثبت‌نشده'}{' '}
                                            · سند:{' '}
                                            {rule.sourceReference ?? 'ثبت‌نشده'}
                                        </p>
                                        {rule.status === 'active' ? (
                                            <p className="text-xs text-muted-foreground">
                                                تأییدکننده:{' '}
                                                {rule.reviewedBy ?? 'ثبت‌نشده'}
                                                {' · '}
                                                زمان تأیید:{' '}
                                                {rule.reviewedAt
                                                    ? formatPersianDateTime(
                                                          rule.reviewedAt,
                                                      )
                                                    : 'ثبت‌نشده'}
                                            </p>
                                        ) : null}
                                        {canManage &&
                                        rule.status === 'draft' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                type="button"
                                                onClick={() =>
                                                    submitPost(
                                                        'rule-sets/' +
                                                            rule.id +
                                                            '/activate',
                                                    )
                                                }
                                            >
                                                فعال‌سازی پس از بازبینی سند
                                            </Button>
                                        ) : null}
                                    </article>
                                ))
                            )}
                        </div>
                        {canManage ? (
                            <BusinessTaskSection
                                className="payroll-rules-create-card"
                                title="ثبت نسخه جدید قواعد"
                                description="قواعد مالیات یا بیمه را ابتدا به‌صورت پیش‌نویس ثبت کنید تا بازبینی شود."
                            >
                                <form
                                    onSubmit={submitRules}
                                    className="space-y-4"
                                >
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-type">
                                            نوع
                                        </Label>
                                        <select
                                            id="payroll-rule-type"
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                            value={ruleForm.data.rule_type}
                                            onChange={(event) => {
                                                const type = event.target.value;
                                                ruleForm.setData(
                                                    'rule_type',
                                                    type,
                                                );
                                                ruleForm.setData(
                                                    'rules_json',
                                                    type === 'income_tax'
                                                        ? taxDefaults
                                                        : insuranceDefaults,
                                                );
                                            }}
                                        >
                                            <option value="income_tax">
                                                مالیات حقوق
                                            </option>
                                            <option value="social_insurance">
                                                بیمه تأمین اجتماعی
                                            </option>
                                        </select>
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-version">
                                            نسخه
                                        </Label>
                                        <Input
                                            id="payroll-rule-version"
                                            required
                                            value={ruleForm.data.version}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'version',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={ruleForm.errors.version}
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-name">
                                            عنوان
                                        </Label>
                                        <Input
                                            id="payroll-rule-name"
                                            required
                                            value={ruleForm.data.name}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-rule-effective-from">
                                                شروع اعتبار
                                            </Label>
                                            <PersianDateInput
                                                id="payroll-rule-effective-from"
                                                type="date"
                                                required
                                                value={
                                                    ruleForm.data.effective_from
                                                }
                                                onChange={(event) =>
                                                    ruleForm.setData(
                                                        'effective_from',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="payroll-rule-effective-to">
                                                پایان اعتبار
                                            </Label>
                                            <PersianDateInput
                                                id="payroll-rule-effective-to"
                                                type="date"
                                                value={
                                                    ruleForm.data.effective_to
                                                }
                                                onChange={(event) =>
                                                    ruleForm.setData(
                                                        'effective_to',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-source-authority">
                                            مرجع صادرکننده
                                        </Label>
                                        <Input
                                            id="payroll-rule-source-authority"
                                            value={
                                                ruleForm.data.source_authority
                                            }
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'source_authority',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-source-reference">
                                            شناسه سند
                                        </Label>
                                        <Input
                                            id="payroll-rule-source-reference"
                                            value={
                                                ruleForm.data.source_reference
                                            }
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'source_reference',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-source-document-date">
                                            تاریخ سند
                                        </Label>
                                        <PersianDateInput
                                            id="payroll-rule-source-document-date"
                                            type="date"
                                            value={
                                                ruleForm.data
                                                    .source_document_date
                                            }
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'source_document_date',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-source-url">
                                            نشانی رسمی
                                        </Label>
                                        <Input
                                            id="payroll-rule-source-url"
                                            type="url"
                                            value={ruleForm.data.source_url}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'source_url',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="payroll-rule-rules-json">
                                            قواعد (JSON)
                                        </Label>
                                        <textarea
                                            id="payroll-rule-rules-json"
                                            dir="ltr"
                                            rows={10}
                                            className="w-full rounded-md border bg-background p-3 font-mono text-xs"
                                            value={ruleForm.data.rules_json}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'rules_json',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        نرخ‌های نمونه صفرند؛ فعال‌سازی نیازمند
                                        بررسی سند رسمی است.
                                    </p>
                                    <Button
                                        type="submit"
                                        disabled={ruleForm.processing}
                                    >
                                        ذخیره پیش‌نویس
                                    </Button>
                                </form>
                            </BusinessTaskSection>
                        ) : null}
                    </section>
                ) : null}

                <footer className="flex flex-wrap gap-3 border-t pt-4 text-sm">
                    <Link
                        href={'/workspaces/' + workspace.id + '/ledger'}
                        className="inline-flex items-center gap-2 text-primary hover:underline"
                    >
                        <FileText className="size-4" />
                        دفترکل مشترک
                    </Link>
                    <Link
                        href={
                            '/workspaces/' + workspace.id + '/payroll/reports'
                        }
                        className="text-primary hover:underline"
                    >
                        گزارش حقوق و دستمزد
                    </Link>
                    <Link
                        href={
                            '/workspaces/' + workspace.id + '/financial-reports'
                        }
                        className="text-primary hover:underline"
                    >
                        گزارش مالی
                    </Link>
                </footer>
            </div>
        </>
    );
}
