import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Industry = {
    id: number;
    slug: string;
    name: string;
    name_fa: string;
    description: string | null;
    audience: string[];
    pain_points: string[];
    value_proposition: string[];
    capabilities: string[];
    agent_scenarios: string[];
    status: string;
    leads_count: number;
    campaigns_count: number;
    landing_pages_count: number;
};
type Props = { industries: { data: Industry[]; total: number } };

export default function GrowthIndustries({ industries }: Props) {
    const [selected, setSelected] = useState<Industry | null>(null);
    const form = useForm({
        name_fa: '',
        description: '',
        audience: [] as string[],
        pain_points: [] as string[],
        value_proposition: [] as string[],
        capabilities: [] as string[],
        agent_scenarios: [] as string[],
        status: 'active',
    });

    function edit(industry: Industry) {
        setSelected(industry);
        form.setData({
            name_fa: industry.name_fa,
            description: industry.description ?? '',
            audience: industry.audience,
            pain_points: industry.pain_points,
            value_proposition: industry.value_proposition,
            capabilities: industry.capabilities,
            agent_scenarios: industry.agent_scenarios,
            status: industry.status,
        });
        form.clearErrors();
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        if (!selected) return;
        form.patch('/admin/growth/industries/' + selected.id, {
            preserveScroll: true,
            onSuccess: () => setSelected(null),
        });
    }

    const listFields = [
        ['audience', 'مخاطب هدف'],
        ['pain_points', 'مسائل و چالش‌ها'],
        ['value_proposition', 'ارزش پیشنهادی'],
        ['capabilities', 'قابلیت‌های Lenya'],
        ['agent_scenarios', 'سناریوهای Agent'],
    ] as const;

    return (
        <>
            <Head title="مدیریت صنایع | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--industries space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-4"
                    data-lenya-tour-target="admin-growth-industries-overview"
                >
                    <div>
                        <p className="text-sm font-bold text-emerald-700 dark:text-emerald-300">
                            LENYA GROWTH / INDUSTRIES
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            بازارها و صنایع هدف
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            برای هر صنعت، مخاطب، چالش‌ها، ارزش پیشنهادی و
                            سناریوهای Agent را مستقل مدیریت کنید.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                <section
                    className="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
                    data-lenya-tour-target="admin-growth-industries-list"
                >
                    {industries.data.map((industry) => (
                        <article
                            key={industry.id}
                            className="rounded-2xl border bg-card p-5 transition hover:-translate-y-1 hover:shadow-lg"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="text-xs font-bold tracking-wider text-emerald-700 dark:text-emerald-300 uppercase">
                                        {industry.slug}
                                    </p>
                                    <h2 className="mt-2 text-xl font-black">
                                        {industry.name_fa}
                                    </h2>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {industry.name}
                                    </p>
                                </div>
                                <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                    {industry.status === 'active'
                                        ? 'فعال'
                                        : industry.status}
                                </span>
                            </div>
                            <p className="mt-4 line-clamp-3 text-sm leading-7 text-muted-foreground">
                                {industry.description}
                            </p>
                            <div className="mt-5 grid grid-cols-3 gap-2 text-center">
                                <div className="rounded-xl bg-muted/50 p-2">
                                    <p className="text-lg font-black">
                                        {industry.leads_count}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        سرنخ
                                    </p>
                                </div>
                                <div className="rounded-xl bg-muted/50 p-2">
                                    <p className="text-lg font-black">
                                        {industry.campaigns_count}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        کمپین
                                    </p>
                                </div>
                                <div className="rounded-xl bg-muted/50 p-2">
                                    <p className="text-lg font-black">
                                        {industry.landing_pages_count}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        صفحه فروش
                                    </p>
                                </div>
                            </div>
                            <button
                                data-lenya-tour-target="admin-growth-industries-edit"
                                onClick={() => edit(industry)}
                                className="mt-5 w-full rounded-lg border px-4 py-2 text-sm font-bold hover:bg-muted"
                            >
                                ویرایش محتوای صنعت
                            </button>
                        </article>
                    ))}
                </section>
                {selected && (
                    <form
                        onSubmit={submit}
                        className="space-y-4 rounded-2xl border bg-card p-5 sm:p-7"
                    >
                        <div className="flex items-center justify-between">
                            <h2 className="text-xl font-black">
                                ویرایش {selected.name_fa}
                            </h2>
                            <button
                                type="button"
                                onClick={() => setSelected(null)}
                                className="text-sm text-muted-foreground"
                            >
                                بستن
                            </button>
                        </div>
                        <div className="grid gap-4 md:grid-cols-2">
                            <label className="grid gap-1 text-sm">
                                نام فارسی
                                <input
                                    value={form.data.name_fa}
                                    onChange={(e) =>
                                        form.setData('name_fa', e.target.value)
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                وضعیت
                                <select
                                    value={form.data.status}
                                    onChange={(e) =>
                                        form.setData('status', e.target.value)
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                >
                                    <option value="active">فعال</option>
                                    <option value="draft">پیش‌نویس</option>
                                    <option value="archived">بایگانی</option>
                                </select>
                            </label>
                        </div>
                        <label className="grid gap-1 text-sm">
                            توضیحات
                            <textarea
                                rows={3}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                                className="rounded-lg border bg-background p-3"
                            />
                        </label>
                        <div className="grid gap-4 md:grid-cols-2">
                            {listFields.map(([key, label]) => (
                                <label key={key} className="grid gap-1 text-sm">
                                    {label}
                                    <textarea
                                        rows={5}
                                        value={form.data[key].join('\n')}
                                        onChange={(e) =>
                                            form.setData(
                                                key,
                                                e.target.value
                                                    .split('\n')
                                                    .map((item) => item.trim())
                                                    .filter(Boolean),
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3"
                                    />
                                    <span className="text-xs text-muted-foreground">
                                        هر مورد را در یک خط وارد کنید.
                                    </span>
                                </label>
                            ))}
                        </div>
                        {Object.values(form.errors).length > 0 && (
                            <p className="text-sm text-rose-600">
                                {Object.values(form.errors).join(' · ')}
                            </p>
                        )}
                        <button
                            disabled={form.processing}
                            className="rounded-lg bg-primary px-6 py-3 font-bold text-primary-foreground"
                        >
                            ذخیره تغییرات
                        </button>
                    </form>
                )}
            </div>
        </>
    );
}
