import { Head, Link, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { ArrowRight, BarChart3, CalendarRange } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDate } from '@/lib/persian-calendar';

type Row = {
    project_id: number;
    code: string;
    title: string;
    currency: string;
    income: string;
    expenses: string;
    profit: string;
};
type Props = {
    workspaceId: number;
    filters: { starts_on: string; ends_on: string };
    rows: Row[];
};

export default function ProjectPeriodReport() {
    const props = usePage().props as unknown as Props;
    const base = '/workspaces/' + props.workspaceId + '/projects';
    const form = useForm({
        starts_on: props.filters.starts_on,
        ends_on: props.filters.ends_on,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.get(base + '/reports/period', {
            preserveState: true,
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title="گزارش دوره‌ای پروژه‌ها" />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--projects mx-auto max-w-7xl min-w-0 space-y-6 p-4 pb-12 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>گزارش دوره‌ای پروژه‌ها</>}
                    description={
                        <>
                            درآمد، هزینه و سود یا زیان پروژه‌ها بر اساس تخصیص
                            اسناد دفترکل مشترک در بازه انتخابی
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={base}
                                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight className="size-4" />
                                بازگشت به پروژه‌ها
                            </Link>
                        </>
                    }
                >
                    <div className="space-y-2">
                        <div className="flex items-center gap-2">
                            <BarChart3 className="size-6 text-primary" />
                        </div>
                    </div>
                </PageContextHeader>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <CalendarRange className="size-4" />
                            فیلتر دوره گزارش
                        </CardTitle>
                        <CardDescription>
                            فقط اسناد دفترکل ثبت‌شده در دوره انتخابی محاسبه
                            می‌شوند؛ اصلاح‌ها با تخصیص معکوس در نتیجه منعکس خواهند
                            شد.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={submit}
                            className="grid gap-3 sm:grid-cols-3"
                        >
                            <label className="grid gap-1.5 text-sm">
                                <span className="font-medium">از تاریخ</span>
                                <PersianDateInput
                                    type="date"
                                    required
                                    value={form.data.starts_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'starts_on',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="grid gap-1.5 text-sm">
                                <span className="font-medium">تا تاریخ</span>
                                <PersianDateInput
                                    type="date"
                                    required
                                    value={form.data.ends_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'ends_on',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <div className="flex items-end">
                                <Button disabled={form.processing}>
                                    {form.processing
                                        ? 'در حال تهیه گزارش…'
                                        : 'نمایش گزارش'}
                                </Button>
                            </div>
                            <InputError
                                message={
                                    form.errors.starts_on || form.errors.ends_on
                                }
                            />
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>خلاصه عملکرد مالی پروژه‌ها</CardTitle>
                        <CardDescription>
                            {formatPersianDate(props.filters.starts_on)} تا{' '}
                            {formatPersianDate(props.filters.ends_on)}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {props.rows.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                                در این بازه، سند مالی تخصیص‌یافته‌ای برای نمایش
                                وجود ندارد.
                            </p>
                        ) : (
                            <div
                                role="region"
                                aria-label="گزارش مالی پروژه‌ها؛ پیمایش افقی"
                                tabIndex={0}
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full min-w-[780px] text-right text-sm">
                                    <thead className="bg-muted/50">
                                        <tr>
                                            {[
                                                'کد پروژه',
                                                'عنوان پروژه',
                                                'درآمد',
                                                'هزینه',
                                                'سود / زیان',
                                                'ارز',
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
                                        {props.rows.map((row) => (
                                            <tr key={row.project_id}>
                                                <td className="px-3 py-3 font-medium">
                                                    {row.code}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {row.title}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {row.income}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {row.expenses}
                                                </td>
                                                <td className="px-3 py-3 font-semibold tabular-nums">
                                                    {row.profit}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {row.currency}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
