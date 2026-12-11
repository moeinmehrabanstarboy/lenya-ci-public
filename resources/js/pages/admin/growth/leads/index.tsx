import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';

type Lead = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    company: string | null;
    stage: string;
    status: string;
    score: number;
    source: string;
    next_follow_up_at: string | null;
    industry: string | null;
    campaign: string | null;
    assignee: string | null;
    created_at: string | null;
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type Props = {
    leads: { data: Lead[]; links: PaginationLink[]; current_page: number; last_page: number; total: number };
    filters: { q?: string; stage?: string; industry_id?: number };
    stages: string[];
};
const stageLabels: Record<string, string> = {
    new: 'جدید', contacted: 'تماس‌گرفته‌شده', qualified: 'واجد شرایط',
    demo: 'دمو', trial: 'آزمایشی', negotiation: 'مذاکره', won: 'موفق', lost: 'از دست‌رفته',
};

export default function GrowthLeads({ leads, filters, stages }: Props) {
    const [query, setQuery] = useState(filters.q ?? '');
    const [stage, setStage] = useState(filters.stage ?? '');

    function search() {
        router.get('/admin/growth/leads', { q: query || undefined, stage: stage || undefined }, { preserveState: true, preserveScroll: true });
    }

    function moveLead(lead: Lead, nextStage: string) {
        const lostReason = nextStage === 'lost' ? window.prompt('دلیل از دست رفتن این سرنخ را ثبت کنید:') : null;
        if (nextStage === 'lost' && !lostReason?.trim()) return;
        router.patch('/admin/growth/leads/' + lead.id + '/stage', {
            stage: nextStage,
            lost_reason: lostReason || undefined,
        }, { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={[
            { title: 'رشد لنیا', href: '/admin/growth' },
            { title: 'مدیریت سرنخ‌ها', href: '/admin/growth/leads' },
        ]}>
            <Head title="مدیریت سرنخ‌ها | Lenya Growth" />
            <main dir="rtl" className="space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div><p className="text-sm font-bold text-emerald-600">LENYA GROWTH / CRM</p><h1 className="mt-2 text-3xl font-black">مدیریت سرنخ‌ها</h1><p className="mt-2 text-sm text-muted-foreground">اطلاعات تماس، منبع جذب و مرحله فروش را در یک نمای امن مدیریت کنید.</p></div>
                    <Link href="/admin/growth" className="rounded-lg border px-4 py-2 text-sm font-semibold">بازگشت به داشبورد</Link>
                </header>
                <section className="flex flex-col gap-3 rounded-2xl border bg-card p-4 sm:flex-row">
                    <input value={query} onChange={(event) => setQuery(event.target.value)} onKeyDown={(event) => event.key === 'Enter' && search()} placeholder="جست‌وجوی نام، شرکت، ایمیل یا تلفن" className="h-11 flex-1 rounded-lg border bg-background px-3 text-sm" />
                    <select value={stage} onChange={(event) => setStage(event.target.value)} className="h-11 rounded-lg border bg-background px-3 text-sm"><option value="">همه مراحل</option>{stages.map((value) => <option key={value} value={value}>{stageLabels[value] ?? value}</option>)}</select>
                    <button onClick={search} className="rounded-lg bg-primary px-6 py-2 text-sm font-bold text-primary-foreground">جست‌وجو</button>
                </section>
                <section className="overflow-hidden rounded-2xl border bg-card">
                    <div className="flex items-center justify-between border-b p-4"><h2 className="font-bold">فهرست سرنخ‌ها</h2><span className="text-sm text-muted-foreground">{leads.total.toLocaleString('fa-IR')} سرنخ</span></div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-right text-sm">
                            <thead className="bg-muted/40 text-muted-foreground"><tr><th className="p-4">مخاطب</th><th className="p-4">صنعت / کمپین</th><th className="p-4">منبع</th><th className="p-4">امتیاز</th><th className="p-4">مرحله فروش</th><th className="p-4">پیگیری</th></tr></thead>
                            <tbody>{leads.data.map((lead) => <tr key={lead.id} className="border-t align-top hover:bg-muted/20"><td className="p-4"><p className="font-bold">{lead.name}</p>{lead.company && <p className="mt-1 text-xs text-muted-foreground">{lead.company}</p>}{lead.email && <p className="mt-1 text-xs text-muted-foreground" dir="ltr">{lead.email}</p>}{lead.phone && <p className="mt-1 text-xs text-muted-foreground" dir="ltr">{lead.phone}</p>}</td><td className="p-4"><p>{lead.industry ?? '—'}</p><p className="mt-1 text-xs text-muted-foreground">{lead.campaign ?? 'بدون کمپین'}</p></td><td className="p-4">{lead.source}</td><td className="p-4 tabular-nums">{lead.score.toLocaleString('fa-IR')}</td><td className="p-4"><select aria-label={'مرحله فروش ' + lead.name} value={lead.stage} onChange={(event) => moveLead(lead, event.target.value)} className="h-9 rounded-lg border bg-background px-2">{stages.map((value) => <option key={value} value={value}>{stageLabels[value] ?? value}</option>)}</select></td><td className="p-4 text-xs text-muted-foreground">{lead.next_follow_up_at ? new Date(lead.next_follow_up_at).toLocaleDateString('fa-IR') : 'تنظیم نشده'}</td></tr>)}</tbody>
                        </table>
                        {leads.data.length === 0 && <p className="py-14 text-center text-sm text-muted-foreground">هنوز سرنخی ثبت نشده است.</p>}
                    </div>
                    <nav aria-label="صفحه‌بندی سرنخ‌ها" className="flex flex-wrap justify-center gap-2 border-t p-4">{leads.links.map((link, index) => link.url ? <button key={index} onClick={() => router.visit(link.url!)} aria-current={link.active ? 'page' : undefined} className={'rounded-lg border px-3 py-2 text-xs ' + (link.active ? 'bg-primary text-primary-foreground' : '')} dangerouslySetInnerHTML={{ __html: link.label }} /> : <span key={index} className="rounded-lg border px-3 py-2 text-xs opacity-40" dangerouslySetInnerHTML={{ __html: link.label }} />)}</nav>
                </section>
            </main>
        </AppLayout>
    );
}
