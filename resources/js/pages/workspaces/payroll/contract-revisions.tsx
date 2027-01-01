import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDate } from '@/lib/persian-calendar';
import { Label } from '@/components/ui/label';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type Contract = {
    id: number;
    employeeId: number;
    employeeCode: string | null;
    employeeName: string | null;
    branchId: number | null;
    costCenterId: number | null;
    number: string;
    employmentType: string;
    jobTitle: string;
    departmentName: string | null;
    startsOn: string;
    endsOn: string | null;
    payFrequency: string;
    baseSalary: string;
    currency: string;
    weeklyWorkingHours: string | null;
};

type Revision = {
    id: number;
    employeeCode: string | null;
    employeeName: string | null;
    previousNumber: string | null;
    replacementNumber: string | null;
    previousTitle: string | null;
    replacementTitle: string | null;
    effectiveOn: string;
    reason: string;
    createdBy: string | null;
};

type Termination = {
    id: number;
    employeeCode: string | null;
    employeeName: string | null;
    contractNumber: string | null;
    jobTitle: string | null;
    employeeStatusAfter: string | null;
    lastWorkingDay: string;
    reason: string;
    createdBy: string | null;
};

type Props = {
    workspace: { id: number; name: string; currency: string | null };
    today: string;
    tomorrow: string;
    contracts: Contract[];
    revisions: Revision[];
    terminations: Termination[];
    costCenters: { id: number; name: string; branchId: number | null }[];
};

const employmentTypes = [
    ['permanent', 'دائم'],
    ['fixed_term', 'مدت‌معین'],
    ['project', 'پروژه‌ای'],
    ['hourly', 'ساعتی'],
    ['seasonal', 'فصلی'],
    ['internship', 'کارآموزی'],
] as const;

const payFrequencies = [
    ['monthly', 'ماهانه'],
    ['weekly', 'هفتگی'],
    ['daily', 'روزانه'],
    ['hourly', 'ساعتی'],
] as const;

export default function PayrollContractRevisionsPage(props: Props) {
    const today = props.today;
    const tomorrow = props.tomorrow;
    const [selectedContractId, setSelectedContractId] = useState(
        props.contracts[0]?.id.toString() ?? '',
    );

    const form = useForm<{
        effective_on: string;
        reason: string;
        contract_number: string;
        employment_type: string;
        job_title: string;
        department_name: string;
        ends_on: string;
        pay_frequency: string;
        base_salary: string;
        currency: string;
        weekly_working_hours: string;
        cost_center_id: string;
        contract?: string;
    }>({
        effective_on: tomorrow,
        reason: '',
        contract_number: '',
        employment_type: 'permanent',
        job_title: '',
        department_name: '',
        ends_on: '',
        pay_frequency: 'monthly',
        base_salary: '',
        currency: props.workspace.currency ?? 'IRR',
        weekly_working_hours: '',
        cost_center_id: '',
    });

    const terminationForm = useForm<{
        last_working_day: string;
        reason: string;
        contract?: string;
    }>({
        last_working_day: today,
        reason: '',
    });

    const selectedContract = props.contracts.find(
        (contract) => contract.id.toString() === selectedContractId,
    );

    useEffect(() => {
        if (
            !props.contracts.some(
                (contract) => contract.id.toString() === selectedContractId,
            ) &&
            props.contracts[0]
        ) {
            setSelectedContractId(props.contracts[0].id.toString());
        }
    }, [props.contracts, selectedContractId]);

    useEffect(() => {
        if (!selectedContract) {
            return;
        }

        form.setData((current) => ({
            ...current,
            contract_number: '',
            employment_type: selectedContract.employmentType,
            job_title: selectedContract.jobTitle,
            department_name: selectedContract.departmentName ?? '',
            ends_on: selectedContract.endsOn ?? '',
            pay_frequency: selectedContract.payFrequency,
            base_salary: selectedContract.baseSalary,
            currency: selectedContract.currency,
            weekly_working_hours: selectedContract.weeklyWorkingHours ?? '',
            cost_center_id: selectedContract.costCenterId?.toString() ?? '',
        }));
    }, [selectedContractId]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!selectedContract) {
            return;
        }

        form.post(
            '/workspaces/' +
                props.workspace.id +
                '/payroll/contracts/' +
                selectedContract.id +
                '/revise',
            {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset('reason', 'contract_number');
                    setSelectedContractId('');
                },
            },
        );
    };

    const submitTermination = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!selectedContract) {
            return;
        }

        terminationForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/payroll/contracts/' +
                selectedContract.id +
                '/terminate',
            {
                preserveScroll: true,
                onSuccess: () => {
                    terminationForm.reset('reason');
                    setSelectedContractId('');
                },
            },
        );
    };

    return (
        <>
            <Head title={'اصلاح قراردادها ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--payroll mx-auto max-w-6xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>اصلاح و تمدید قرارداد</>}
                    description={
                        <>
                            {props.workspace.name} · ثبت نسخه جدید قرارداد بدون
                            بازنویسی نسخه قبلی
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/payroll'
                                }
                                className="text-sm text-muted-foreground hover:underline"
                            >
                                بازگشت به حقوق و دستمزد
                            </Link>
                        </>
                    }
                ></PageContextHeader>

                <section className="rounded-xl border p-4 text-sm leading-7">
                    <h2 className="font-semibold">قاعده ثبت اصلاحیه</h2>
                    <p className="text-muted-foreground">
                        اصلاحیه فقط از تاریخ آینده اعمال می‌شود. قرارداد قبلی تا
                        روز قبل از تاریخ اثر معتبر می‌ماند؛ قرارداد جایگزین با
                        شماره جدید ساخته و فعال می‌شود. اصلاحات معوق و دوره‌های
                        حقوق نهایی‌شده در این فرم تغییر نمی‌کنند و باید در چرخه
                        مستقل اصلاح حقوق معوق رسیدگی شوند.
                    </p>
                </section>

                {props.contracts.length === 0 ? (
                    <div className="rounded-xl border p-8 text-center">
                        <p className="font-medium">
                            قرارداد فعال و قابل اصلاحی پیدا نشد.
                        </p>
                        <p className="mt-2 text-sm text-muted-foreground">
                            ابتدا یک قرارداد را در صفحه حقوق و دستمزد فعال کنید.
                        </p>
                    </div>
                ) : (
                    <BusinessTaskSection
                        className="payroll-contract-revision-card"
                        title="ثبت اصلاحیه قرارداد"
                        description="اصلاحیه فقط از تاریخ آینده اعمال می‌شود و نسخه قبلی قرارداد حفظ خواهد شد."
                    >
                        <form onSubmit={submit} className="space-y-5">
                            <div className="space-y-2">
                                <Label htmlFor="previous-contract">
                                    قرارداد مبنا
                                </Label>
                                <select
                                    id="previous-contract"
                                    value={selectedContractId}
                                    onChange={(event) => {
                                        setSelectedContractId(
                                            event.target.value,
                                        );
                                        form.clearErrors();
                                    }}
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    {props.contracts.map((contract) => (
                                        <option
                                            key={contract.id}
                                            value={contract.id}
                                        >
                                            {contract.employeeName} ·{' '}
                                            {contract.employeeCode} ·{' '}
                                            {contract.number}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {selectedContract ? (
                                <div className="grid gap-3 rounded-lg bg-muted/40 p-3 text-sm sm:grid-cols-3">
                                    <p>
                                        شروع فعلی:{' '}
                                        <strong>
                                            {formatPersianDate(
                                                selectedContract.startsOn,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        پایان فعلی:{' '}
                                        <strong>
                                            {selectedContract.endsOn
                                                ? formatPersianDate(
                                                      selectedContract.endsOn,
                                                  )
                                                : 'بدون پایان'}
                                        </strong>
                                    </p>
                                    <p>
                                        حقوق فعلی:{' '}
                                        <strong>
                                            {selectedContract.baseSalary}{' '}
                                            {selectedContract.currency}
                                        </strong>
                                    </p>
                                </div>
                            ) : null}

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="effective_on">
                                        تاریخ اثر اصلاحیه
                                    </Label>
                                    <PersianDateInput
                                        id="effective_on"
                                        type="date"
                                        min={tomorrow}
                                        required
                                        value={form.data.effective_on}
                                        onChange={(event) =>
                                            form.setData(
                                                'effective_on',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.effective_on}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="contract_number">
                                        شماره قرارداد جدید
                                    </Label>
                                    <Input
                                        id="contract_number"
                                        required
                                        maxLength={64}
                                        value={form.data.contract_number}
                                        onChange={(event) =>
                                            form.setData(
                                                'contract_number',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="مثلاً HR-1406-002"
                                    />
                                    <InputError
                                        message={form.errors.contract_number}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="employment_type">
                                        نوع استخدام
                                    </Label>
                                    <select
                                        id="employment_type"
                                        value={form.data.employment_type}
                                        onChange={(event) =>
                                            form.setData(
                                                'employment_type',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    >
                                        {employmentTypes.map(
                                            ([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                    <InputError
                                        message={form.errors.employment_type}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="job_title">
                                        عنوان شغلی
                                    </Label>
                                    <Input
                                        id="job_title"
                                        required
                                        maxLength={140}
                                        value={form.data.job_title}
                                        onChange={(event) =>
                                            form.setData(
                                                'job_title',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.job_title}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="department_name">
                                        واحد سازمانی
                                    </Label>
                                    <Input
                                        id="department_name"
                                        maxLength={140}
                                        value={form.data.department_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'department_name',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.department_name}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="ends_on">
                                        پایان قرارداد جدید
                                    </Label>
                                    <PersianDateInput
                                        id="ends_on"
                                        type="date"
                                        min={form.data.effective_on}
                                        value={form.data.ends_on}
                                        onChange={(event) =>
                                            form.setData(
                                                'ends_on',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.ends_on} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="pay_frequency">
                                        دوره پرداخت
                                    </Label>
                                    <select
                                        id="pay_frequency"
                                        value={form.data.pay_frequency}
                                        onChange={(event) =>
                                            form.setData(
                                                'pay_frequency',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    >
                                        {payFrequencies.map(
                                            ([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                    <InputError
                                        message={form.errors.pay_frequency}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="base_salary">
                                        حقوق پایه جدید
                                    </Label>
                                    <Input
                                        id="base_salary"
                                        inputMode="decimal"
                                        required
                                        value={form.data.base_salary}
                                        onChange={(event) =>
                                            form.setData(
                                                'base_salary',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.base_salary}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="currency">
                                        ارز قرارداد
                                    </Label>
                                    <Input
                                        id="currency"
                                        required
                                        minLength={3}
                                        maxLength={3}
                                        value={form.data.currency}
                                        onChange={(event) =>
                                            form.setData(
                                                'currency',
                                                event.target.value.toUpperCase(),
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.currency}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="weekly_working_hours">
                                        ساعات کار هفتگی
                                    </Label>
                                    <Input
                                        id="weekly_working_hours"
                                        type="number"
                                        min="0.01"
                                        max="168"
                                        step="0.01"
                                        value={form.data.weekly_working_hours}
                                        onChange={(event) =>
                                            form.setData(
                                                'weekly_working_hours',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            form.errors.weekly_working_hours
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="cost_center_id">
                                        مرکز هزینه قرارداد جدید
                                    </Label>
                                    <select
                                        id="cost_center_id"
                                        value={form.data.cost_center_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'cost_center_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">
                                            استفاده از مرکز هزینه پرسنل
                                        </option>
                                        {props.costCenters
                                            .filter(
                                                (center) =>
                                                    center.branchId === null ||
                                                    center.branchId ===
                                                        selectedContract?.branchId,
                                            )
                                            .map((center) => (
                                                <option
                                                    key={center.id}
                                                    value={center.id}
                                                >
                                                    {center.name}
                                                    {center.branchId === null
                                                        ? ' · عمومی'
                                                        : ''}
                                                </option>
                                            ))}
                                    </select>
                                    <InputError
                                        message={form.errors.cost_center_id}
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        انتخاب مرکز هزینه باید با شعبه قرارداد
                                        مبنا سازگار باشد.
                                    </p>
                                </div>
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="reason">دلیل اصلاحیه</Label>
                                <textarea
                                    id="reason"
                                    required
                                    maxLength={500}
                                    rows={3}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="علت تغییر شرایط، حقوق یا سمت را ثبت کنید."
                                    className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                />
                                <InputError message={form.errors.reason} />
                            </div>

                            <InputError message={form.errors.contract} />
                            <Button
                                type="submit"
                                disabled={form.processing || !selectedContract}
                            >
                                {form.processing
                                    ? 'در حال ثبت اصلاحیه…'
                                    : 'ثبت و فعال‌سازی قرارداد جدید'}
                            </Button>
                        </form>
                    </BusinessTaskSection>
                )}

                <BusinessTaskSection
                    className="payroll-contract-termination-card"
                    title="خاتمه همکاری و قرارداد"
                    description="آخرین روز همکاری را ثبت کنید؛ سوابق قبلی و دوره‌های حقوق نهایی‌شده حفظ می‌شوند."
                >
                    <div className="space-y-1"></div>
                    {props.contracts.length === 0 ? (
                        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                            قرارداد فعال و خاتمه‌نیافته‌ای برای انتخاب وجود ندارد.
                        </p>
                    ) : (
                        <form
                            onSubmit={submitTermination}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            <div className="space-y-2 md:col-span-2">
                                <Label htmlFor="termination-contract">
                                    قرارداد موردنظر
                                </Label>
                                <select
                                    id="termination-contract"
                                    value={selectedContractId}
                                    onChange={(event) => {
                                        setSelectedContractId(
                                            event.target.value,
                                        );
                                        terminationForm.clearErrors();
                                    }}
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    {props.contracts.map((contract) => (
                                        <option
                                            key={contract.id}
                                            value={contract.id}
                                        >
                                            {contract.employeeName} ·{' '}
                                            {contract.employeeCode} ·{' '}
                                            {contract.number}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="last_working_day">
                                    آخرین روز همکاری
                                </Label>
                                <PersianDateInput
                                    id="last_working_day"
                                    type="date"
                                    min={today}
                                    max={selectedContract?.endsOn ?? undefined}
                                    required
                                    value={
                                        terminationForm.data.last_working_day
                                    }
                                    onChange={(event) =>
                                        terminationForm.setData(
                                            'last_working_day',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        terminationForm.errors.last_working_day
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="termination-reason">
                                    دلیل خاتمه
                                </Label>
                                <textarea
                                    id="termination-reason"
                                    required
                                    minLength={5}
                                    maxLength={500}
                                    rows={2}
                                    value={terminationForm.data.reason}
                                    onChange={(event) =>
                                        terminationForm.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="دلیل خاتمه قرارداد را ثبت کنید."
                                    className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                />
                                <InputError
                                    message={terminationForm.errors.reason}
                                />
                            </div>
                            <InputError
                                message={terminationForm.errors.contract}
                            />
                            <div className="md:col-span-2">
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={
                                        terminationForm.processing ||
                                        !selectedContract
                                    }
                                >
                                    {terminationForm.processing
                                        ? 'در حال ثبت خاتمه…'
                                        : 'ثبت خاتمه قرارداد'}
                                </Button>
                            </div>
                        </form>
                    )}
                </BusinessTaskSection>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        تاریخچه اصلاحات قرارداد
                    </h2>
                    {props.revisions.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            هنوز اصلاحیه‌ای ثبت نشده است.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="جدول سوابق قرارداد حقوقی؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto rounded-xl border"
                        >
                            <table className="w-full min-w-[48rem] text-sm">
                                <thead className="bg-muted/50 text-right">
                                    <tr>
                                        <th className="p-3">پرسنل</th>
                                        <th className="p-3">نسخه قبلی</th>
                                        <th className="p-3">نسخه جدید</th>
                                        <th className="p-3">تاریخ اثر</th>
                                        <th className="p-3">دلیل</th>
                                        <th className="p-3">ثبت‌کننده</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.revisions.map((revision) => (
                                        <tr
                                            key={revision.id}
                                            className="border-t align-top"
                                        >
                                            <td className="p-3">
                                                {revision.employeeName}
                                                <span className="block text-xs text-muted-foreground">
                                                    {revision.employeeCode}
                                                </span>
                                            </td>
                                            <td className="p-3">
                                                {revision.previousNumber}
                                                <span className="block text-xs text-muted-foreground">
                                                    {revision.previousTitle}
                                                </span>
                                            </td>
                                            <td className="p-3">
                                                {revision.replacementNumber}
                                                <span className="block text-xs text-muted-foreground">
                                                    {revision.replacementTitle}
                                                </span>
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {revision.effectiveOn}
                                            </td>
                                            <td className="max-w-xs p-3 whitespace-normal">
                                                {revision.reason}
                                            </td>
                                            <td className="p-3">
                                                {revision.createdBy ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        تاریخچه خاتمه قراردادها
                    </h2>
                    {props.terminations.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            هنوز خاتمه قراردادی ثبت نشده است.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="جدول سوابق قرارداد حقوقی 2؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto rounded-xl border"
                        >
                            <table className="w-full min-w-[42rem] text-sm">
                                <thead className="bg-muted/50 text-right">
                                    <tr>
                                        <th className="p-3">پرسنل</th>
                                        <th className="p-3">قرارداد</th>
                                        <th className="p-3">
                                            آخرین روز همکاری
                                        </th>
                                        <th className="p-3">وضعیت پرسنل</th>
                                        <th className="p-3">دلیل</th>
                                        <th className="p-3">ثبت‌کننده</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.terminations.map((termination) => (
                                        <tr
                                            key={termination.id}
                                            className="border-t align-top"
                                        >
                                            <td className="p-3">
                                                {termination.employeeName}
                                                <span className="block text-xs text-muted-foreground">
                                                    {termination.employeeCode}
                                                </span>
                                            </td>
                                            <td className="p-3">
                                                {termination.contractNumber}
                                                <span className="block text-xs text-muted-foreground">
                                                    {termination.jobTitle}
                                                </span>
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {termination.lastWorkingDay}
                                            </td>
                                            <td className="p-3">
                                                {termination.employeeStatusAfter ===
                                                'terminated'
                                                    ? 'خاتمه‌یافته'
                                                    : 'دارای قرارداد دیگر'}
                                            </td>
                                            <td className="max-w-xs p-3 whitespace-normal">
                                                {termination.reason}
                                            </td>
                                            <td className="p-3">
                                                {termination.createdBy ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
