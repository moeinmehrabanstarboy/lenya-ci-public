import { Head, Link, usePage } from '@inertiajs/react';

type AgingBucket = {
    direction: 'incoming' | 'outgoing';
    currency: string;
    status: 'registered' | 'deposited' | 'issued' | 'returned';
    bucket: 'overdue' | 'due_today' | 'due_7_days' | 'due_30_days' | 'later';
    count: number;
    amount: string;
};

type WeightedMaturity = {
    direction: 'incoming' | 'outgoing';
    currency: string;
    count: number;
    amount: string;
    weightedDayOffset: number;
    weightedDate: string;
};

type Props = {
    workspace: { id: number; name: string };
    asOf: string;
    dayCountBasis: 'calendar_days';
    roundingPolicy: 'half_up_to_whole_day';
    excludedStatuses: string[];
    buckets: AgingBucket[];
    weightedMaturities: WeightedMaturity[];
};

const statusLabels: Record<AgingBucket['status'], string> = {
    registered: 'ثبت‌شده',
    deposited: 'واگذار به بانک',
    issued: 'صادرشده',
    returned: 'برگشتی و تعیین‌تکلیف‌نشده',
};

const labels: Record<AgingBucket['bucket'], string> = {
    overdue: 'سررسید گذشته',
    due_today: 'سررسید امروز',
    due_7_days: 'تا ۷ روز آینده',
    due_30_days: 'تا ۳۰ روز آینده',
    later: 'بیش از ۳۰ روز',
};

export default function ChequeAgingPage() {
    const props = usePage().props as unknown as Props;
    const groups = props.buckets.reduce<Record<string, AgingBucket[]>>(
        (result, item) => {
            const key =
                item.direction + ':' + item.currency + ':' + item.status;
            (result[key] ??= []).push(item);
            return result;
        },
        {},
    );

    return (
        <>
            <Head title={'گزارش سررسید چک‌ها ـ ' + props.workspace.name} />
            <main dir="rtl" className="mx-auto max-w-6xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/cheques'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به دفتر چک‌ها
                    </Link>
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/cheques/aging/export'}
                        className="inline-flex rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                    >
                        دریافت گزارش CSV
                    </Link>
                    <h1 className="text-2xl font-bold">
                        گزارش سررسید و مطالبات چک
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        مبنای گزارش: {props.asOf} · مبالغ هر ارز جداگانه محاسبه
                        شده‌اند.
                    </p>
                </header>
                <section className="space-y-3 rounded-xl border p-4">
                    <div className="space-y-1">
                        <h2 className="text-lg font-semibold">
                            راس‌گیری وزنی سررسید چک‌های باز
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            مبنا: روز تقویمی از {props.asOf} · گردکردن فاصله
                            روزها: نیم به بالا · چک‌های تسویه‌شده، برگشتی و باطل‌شده
                            در راس‌گیری منظور نمی‌شوند. هر جهت و ارز مستقل محاسبه
                            می‌شود و تبدیل ارزی انجام نمی‌گیرد.
                        </p>
                    </div>
                    {props.weightedMaturities.length === 0 ? (
                        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                            چک بازِ واجد شرایطی برای راس‌گیری وجود ندارد.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[42rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-3">جهت</th>
                                        <th className="p-3">ارز</th>
                                        <th className="p-3">تعداد</th>
                                        <th className="p-3">مبلغ مبنا</th>
                                        <th className="p-3">تاریخ راس</th>
                                        <th className="p-3">فاصله از مبنا</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.weightedMaturities.map((item) => (
                                        <tr
                                            key={
                                                item.direction +
                                                ':' +
                                                item.currency
                                            }
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3">
                                                {item.direction === 'incoming'
                                                    ? 'دریافتی'
                                                    : 'صادره'}
                                            </td>
                                            <td className="p-3">
                                                {item.currency}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.count}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.amount}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.weightedDate}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {item.weightedDayOffset > 0
                                                    ? '+'
                                                    : ''}
                                                {item.weightedDayOffset} روز
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
                {Object.entries(groups).length === 0 ? (
                    <div className="rounded-xl border p-8 text-center text-muted-foreground">
                        چک باز و مشمول گزارش سررسید وجود ندارد.
                    </div>
                ) : (
                    Object.entries(groups).map(([key, rows]) => (
                        <section
                            key={key}
                            className="space-y-3 rounded-xl border p-4"
                        >
                            <h2 className="font-semibold">
                                {rows[0].direction === 'incoming'
                                    ? 'چک‌های دریافتی'
                                    : 'چک‌های صادره'}{' '}
                                · {rows[0].currency} ·{' '}
                                {statusLabels[rows[0].status]}
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[32rem] text-sm">
                                    <thead>
                                        <tr className="border-b text-right">
                                            <th className="p-3">بازه سررسید</th>
                                            <th className="p-3">تعداد</th>
                                            <th className="p-3">مبلغ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((row) => (
                                            <tr
                                                key={row.bucket}
                                                className="border-b last:border-0"
                                            >
                                                <td className="p-3">
                                                    {labels[row.bucket]}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.count}
                                                </td>
                                                <td className="p-3 tabular-nums">
                                                    {row.amount} {row.currency}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    ))
                )}
            </main>
        </>
    );
}
