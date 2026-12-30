import { Head, Link, router } from '@inertiajs/react';

type Scenario = { industry: string; title: string; description: string };
type DemoResult = {
    id: number;
    scenario: string;
    title: string;
    summary: Record<string, string | number>;
    details: Record<string, unknown>[];
    recommendation: string;
};
type Session = {
    id: number;
    scenario: string;
    industry: string | null;
    status: string;
    created_at: string | null;
};
type Props = {
    scenarios: Record<string, Scenario>;
    sessions: Session[];
    result: DemoResult | null;
    notice?: string | null;
};

export default function GrowthDemos({
    scenarios,
    sessions,
    result,
    notice,
}: Props) {
    function run(scenario: string) {
        router.post(
            '/admin/growth/demos/' + scenario + '/run',
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="مرکز تجربه Agent | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--demos space-y-7 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-4"
                    data-lenya-tour-target="admin-growth-demos-overview"
                >
                    <div>
                        <p className="text-sm font-bold text-emerald-700 dark:text-emerald-300">
                            LENYA GROWTH / SANDBOX
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            مرکز تجربه Agent
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            سناریوهای مستقل با داده کاملاً مصنوعی؛ بدون اتصال به
                            عملیات مشتری.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                <div className="rounded-xl border border-emerald-500/20 bg-emerald-500/[.04] p-4 text-sm leading-7">
                    <strong>محیط ایزوله:</strong> خروجی‌ها فقط از داده‌های نمونه
                    تولید می‌شوند. هیچ خرید، سفارش، رزرو، تراکنش یا تغییر واقعی
                    اجرا نمی‌شود.
                </div>
                {notice && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="rounded-xl border border-amber-500/25 bg-amber-500/[.05] p-4 text-sm leading-7"
                    >
                        {notice}
                    </div>
                )}
                <section
                    className="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
                    data-lenya-tour-target="admin-growth-demos-scenarios"
                >
                    {Object.entries(scenarios).map(([key, scenario]) => (
                        <article
                            key={key}
                            className="rounded-2xl border bg-card p-5 transition hover:-translate-y-1 hover:shadow-lg"
                        >
                            <p className="text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                {scenario.industry}
                            </p>
                            <h2 className="mt-2 text-xl font-black">
                                {scenario.title}
                            </h2>
                            <p className="mt-3 min-h-14 text-sm leading-7 text-muted-foreground">
                                {scenario.description}
                            </p>
                            <button
                                onClick={() => run(key)}
                                className="mt-5 w-full rounded-lg bg-primary px-4 py-3 text-sm font-bold text-primary-foreground"
                            >
                                اجرای سناریوی نمونه
                            </button>
                        </article>
                    ))}
                </section>
                {result && (
                    <section className="space-y-5 rounded-2xl border border-emerald-500/30 bg-card p-5 sm:p-7">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p className="text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                    SANDBOX RUN #{result.id}
                                </p>
                                <h2 className="mt-2 text-2xl font-black">
                                    {result.title}
                                </h2>
                            </div>
                            <span className="rounded-full bg-emerald-500/10 px-3 py-1 text-xs text-emerald-800 dark:text-emerald-300">
                                تکمیل‌شده · داده مصنوعی
                            </span>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {Object.entries(result.summary).map(
                                ([label, value]) => (
                                    <div
                                        key={label}
                                        className="rounded-xl bg-muted/50 p-4"
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {label}
                                        </p>
                                        <p className="mt-2 text-xl font-black tabular-nums">
                                            {typeof value === 'number'
                                                ? value.toLocaleString('fa-IR')
                                                : value}
                                        </p>
                                    </div>
                                ),
                            )}
                        </div>
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[500px] text-right text-sm">
                                <thead className="bg-muted/50">
                                    <tr>
                                        {Object.keys(
                                            result.details[0] ?? {},
                                        ).map((key) => (
                                            <th key={key} className="p-3">
                                                {key}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {result.details.map((item, index) => (
                                        <tr key={index} className="border-t">
                                            {Object.values(item).map(
                                                (value, i) => (
                                                    <td key={i} className="p-3">
                                                        {String(value)}
                                                    </td>
                                                ),
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="rounded-xl border border-emerald-500/20 bg-emerald-500/[.04] p-4">
                            <p className="text-xs font-bold text-emerald-700">
                                پیشنهاد برای بررسی مدیر
                            </p>
                            <p className="mt-2 text-sm leading-8">
                                {result.recommendation}
                            </p>
                        </div>
                    </section>
                )}
                <section
                    className="rounded-2xl border bg-card p-5"
                    data-lenya-tour-target="admin-growth-demos-history"
                >
                    <h2 className="font-black">تاریخچه اجراهای Sandbox</h2>
                    <div className="mt-4 divide-y">
                        {sessions.map((session) => (
                            <div
                                key={session.id}
                                className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                            >
                                <div>
                                    <p className="font-semibold">
                                        {scenarios[session.scenario]?.title ??
                                            session.scenario}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {session.industry ?? 'بدون صنعت'} ·{' '}
                                        {session.created_at
                                            ? new Date(
                                                  session.created_at,
                                              ).toLocaleString('fa-IR')
                                            : '—'}
                                    </p>
                                </div>
                                <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                    {session.status}
                                </span>
                            </div>
                        ))}
                        {sessions.length === 0 && (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                هنوز سناریویی اجرا نشده است.
                            </p>
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
