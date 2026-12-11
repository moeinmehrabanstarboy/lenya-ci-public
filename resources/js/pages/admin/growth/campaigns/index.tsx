import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';

type Campaign = {
    id: number; name: string; slug: string; industry: string | null; channel: string;
    objective: string; status: string; budget_minor: number | null; currency: string;
    leads_count: number; events_count: number; conversions_count: number;
    starts_at: string | null; ends_at: string | null;
};
type Industry = { id: number; name_fa: string };
type Props = { campaigns: { data: Campaign[]; total: number }; industries: Industry[] };

const statuses: Record<string, string> = { draft: 'پیش‌نویس', active: 'فعال', paused: 'متوقف', completed: 'پایان‌یافته', archived: 'بایگانی' };

export default function GrowthCampaigns({ campaigns, industries }: Props) {
    const form = useForm({
        name: '', industry_id: '', objective: 'lead_generation', channel: 'website',
        budget_minor: '', currency: 'IRR', starts_at: '', ends_at: '',
        utm_source: '', utm_medium: '', utm_campaign: '',
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post('/admin/growth/campaigns', { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return (
        <AppLayout breadcrumbs={[
            { title: 'رشد لنیا', href: '/admin/growth' },
            { title: 'کمپین‌ها', href: '/admin/growth/campaigns' },
        ]}>
            <Head title="مدیریت کمپین‌ها | Lenya Growth" />
            <main dir="rtl" className="space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-sm font-bold text-emerald-600">LENYA GROWTH / CAMPAIGNS</p><h1 className="mt-2 text-3xl font-black">مدیریت کمپین‌ها</h1><p className="mt-2 text-sm text-muted-foreground">ساخت کمپین، ثبت UTM و پایش عملکرد واقعی کانال‌ها.</p></div><Link href="/admin/growth" className="rounded-lg border px-4 py-2 text-sm">بازگشت به داشبورد</Link></header>
                <form onSubmit={submit} className="grid gap-4 rounded-2xl border bg-card p-5 md:grid-cols-2 xl:grid-cols-4">
                    <div className="md:col-span-2"><h2 className="font-bold">ایجاد کمپین جدید</h2><p className="mt-1 text-xs text-muted-foreground">کمپین ابتدا به‌صورت پیش‌نویس ذخیره می‌شود.</p></div>
                    <label className="grid gap-1 text-sm">نام کمپین<input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">صنعت<select value={form.data.industry_id} onChange={(e) => form.setData('industry_id', e.target.value)} className="h-10 rounded-lg border bg-background px-3"><option value="">عمومی</option>{industries.map((industry) => <option key={industry.id} value={industry.id}>{industry.name_fa}</option>)}</select></label>
                    <label className="grid gap-1 text-sm">هدف<input required value={form.data.objective} onChange={(e) => form.setData('objective', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">کانال<input required value={form.data.channel} onChange={(e) => form.setData('channel', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">بودجه (واحد خرد پول)<input type="number" min="0" value={form.data.budget_minor} onChange={(e) => form.setData('budget_minor', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">واحد پول<input maxLength={3} value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value.toUpperCase())} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">شروع<input type="date" value={form.data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">پایان<input type="date" value={form.data.ends_at} onChange={(e) => form.setData('ends_at', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">UTM Source<input value={form.data.utm_source} onChange={(e) => form.setData('utm_source', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">UTM Medium<input value={form.data.utm_medium} onChange={(e) => form.setData('utm_medium', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <label className="grid gap-1 text-sm">UTM Campaign<input value={form.data.utm_campaign} onChange={(e) => form.setData('utm_campaign', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                    <div className="flex items-end"><button disabled={form.processing} className="h-10 w-full rounded-lg bg-primary px-5 font-bold text-primary-foreground disabled:opacity-50">{form.processing ? 'در حال ثبت…' : 'ایجاد پیش‌نویس'}</button></div>
                    {Object.values(form.errors).length > 0 && <p className="text-sm text-rose-600 md:col-span-2 xl:col-span-4">{Object.values(form.errors).join(' · ')}</p>}
                </form>
                <section className="overflow-hidden rounded-2xl border bg-card">
                    <div className="border-b p-4"><h2 className="font-bold">کمپین‌های ثبت‌شده <span className="text-muted-foreground">({campaigns.total.toLocaleString('fa-IR')})</span></h2></div>
                    <div className="overflow-x-auto"><table className="w-full min-w-[850px] text-right text-sm"><thead className="bg-muted/40 text-muted-foreground"><tr><th className="p-4">نام کمپین</th><th className="p-4">صنعت</th><th className="p-4">کانال</th><th className="p-4">بازدید رویدادی</th><th className="p-4">سرنخ</th><th className="p-4">تبدیل</th><th className="p-4">وضعیت</th></tr></thead><tbody>{campaigns.data.map((campaign) => <tr key={campaign.id} className="border-t"><td className="p-4 font-bold">{campaign.name}<p className="mt-1 text-xs font-normal text-muted-foreground">{campaign.slug}</p></td><td className="p-4">{campaign.industry ?? 'عمومی'}</td><td className="p-4">{campaign.channel}</td><td className="p-4 tabular-nums">{campaign.events_count.toLocaleString('fa-IR')}</td><td className="p-4 tabular-nums">{campaign.leads_count.toLocaleString('fa-IR')}</td><td className="p-4 tabular-nums">{campaign.conversions_count.toLocaleString('fa-IR')}</td><td className="p-4"><select aria-label={'وضعیت کمپین ' + campaign.name} value={campaign.status} onChange={(e) => router.patch('/admin/growth/campaigns/' + campaign.id + '/status', { status: e.target.value }, { preserveScroll: true })} className="h-9 rounded-lg border bg-background px-2">{Object.entries(statuses).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></td></tr>)}</tbody></table>{campaigns.data.length === 0 && <p className="py-12 text-center text-sm text-muted-foreground">هنوز کمپینی ساخته نشده است.</p>}</div>
                </section>
            </main>
        </AppLayout>
    );
}
