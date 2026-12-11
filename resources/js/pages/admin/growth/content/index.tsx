import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';

type Section = { eyebrow?: string; title?: string; body?: string; items?: { title: string; body: string }[] };
type LandingPage = { id: number; slug: string; title: string; meta_title: string | null; meta_description: string | null; sections: Section[]; status: string; published_at: string | null; industry: string | null; versions_count: number };
type ContentVersion = { id: number; version_number: number; snapshot: { title: string; status: string; sections?: Section[]; meta_title?: string | null }; editor: string | null; change_note: string | null; created_at: string | null };
type Props = { pages: { data: LandingPage[]; total: number } };

export default function GrowthContent({ pages }: Props) {
    const [selected, setSelected] = useState<LandingPage | null>(null);
    const [sectionsJson, setSectionsJson] = useState('');
    const [jsonError, setJsonError] = useState('');
    const [versionHistory, setVersionHistory] = useState<ContentVersion[] | null>(null);
    const [versionHistoryPage, setVersionHistoryPage] = useState<number | null>(null);
    const [versionError, setVersionError] = useState('');
    const form = useForm({ title: '', meta_title: '', meta_description: '', sections: [] as Section[], status: 'draft' });

    async function showVersions(page: LandingPage) {
        setVersionHistoryPage(page.id);
        setVersionHistory([]);
        setVersionError('');
        try {
            const response = await fetch('/admin/growth/content/' + page.id + '/versions', { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('history_unavailable');
            const data = await response.json() as { versions: ContentVersion[] };
            setVersionHistory(data.versions);
        } catch {
            setVersionHistory(null);
            setVersionError('دریافت تاریخچه نسخه‌ها ناموفق بود.');
        }
    }

    function edit(page: LandingPage) {
        setSelected(page);
        form.setData({ title: page.title, meta_title: page.meta_title ?? '', meta_description: page.meta_description ?? '', sections: page.sections, status: page.status });
        setSectionsJson(JSON.stringify(page.sections, null, 2));
        setJsonError('');
        form.clearErrors();
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        if (!selected) return;
        try {
            const sections = JSON.parse(sectionsJson) as Section[];
            if (!Array.isArray(sections)) throw new Error('ساختار باید آرایه JSON باشد.');
            form.setData('sections', sections);
            setJsonError('');
            form.patch('/admin/growth/content/' + selected.id, { preserveScroll: true, onSuccess: () => setSelected(null) });
        } catch {
            setJsonError('ساختار محتوا معتبر نیست؛ آرایه JSON را بررسی کنید.');
        }
    }

    return (
        <AppLayout breadcrumbs={[
            { title: 'رشد لنیا', href: '/admin/growth' },
            { title: 'مدیریت محتوا', href: '/admin/growth/content' },
        ]}>
            <Head title="مدیریت محتوای بازاریابی | Lenya Growth" />
            <main dir="rtl" className="space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-sm font-bold text-emerald-600">LENYA GROWTH / CONTENT STUDIO</p><h1 className="mt-2 text-3xl font-black">استودیوی محتوای بازاریابی</h1><p className="mt-2 text-sm text-muted-foreground">ویرایش عنوان، SEO، بخش‌های صفحه و پیش‌نمایش پیش از انتشار.</p></div><Link href="/admin/growth" className="rounded-lg border px-4 py-2 text-sm">بازگشت به داشبورد</Link></header>
                <section className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{pages.data.map((page) => <article key={page.id} className="rounded-2xl border bg-card p-5"><div className="flex items-center justify-between gap-3"><span className="text-xs font-bold text-emerald-600">{page.industry ?? 'بدون صنعت'}</span><span className="rounded-full bg-muted px-3 py-1 text-xs">{page.status === 'published' ? 'منتشرشده' : 'پیش‌نویس'}</span></div><h2 className="mt-3 text-lg font-black">{page.title}</h2><p className="mt-2 text-xs text-muted-foreground" dir="ltr">/solutions/{page.slug}</p><p className="mt-3 line-clamp-2 text-sm leading-7 text-muted-foreground">{page.meta_description}</p><p className="mt-3 text-xs text-muted-foreground">{page.versions_count.toLocaleString('fa-IR')} نسخه ذخیره‌شده</p><div className="mt-5 flex flex-wrap gap-2"><button onClick={() => edit(page)} className="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground">ویرایش محتوا</button><button onClick={() => showVersions(page)} className="rounded-lg border px-3 py-2 text-sm">تاریخچه</button><a href={'/admin/growth/content/' + page.id + '/preview'} target="_blank" rel="noreferrer" className="rounded-lg border px-3 py-2 text-sm">پیش‌نمایش</a></div></article>)}</section>
                {versionHistory !== null && <section className="rounded-2xl border bg-card p-5"><div className="flex items-center justify-between"><h2 className="font-black">تاریخچه نسخه‌های محتوا</h2><button type="button" onClick={() => { setVersionHistory(null); setVersionHistoryPage(null); }} className="text-sm text-muted-foreground">بستن</button></div>{versionError && <p role="alert" className="mt-3 text-sm text-rose-600">{versionError}</p>}<div className="mt-4 space-y-2">{versionHistory.map((version) => <article key={version.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"><div><div className="flex flex-wrap justify-between gap-2"><strong>نسخه {version.version_number.toLocaleString('fa-IR')} — {version.snapshot.title}</strong><span className="text-xs text-muted-foreground">{version.created_at ? new Date(version.created_at).toLocaleString('fa-IR') : ''}</span></div><p className="mt-1 text-xs text-muted-foreground">ویرایشگر: {version.editor ?? 'کاربر حذف‌شده'} · {version.change_note ?? 'بدون توضیح'}</p></div><button type="button" onClick={() => { if (versionHistoryPage !== null && window.confirm('این نسخه به‌صورت پیش‌نویس بازیابی می‌شود و انتشار عمومی نخواهد شد. ادامه می‌دهید؟')) router.post('/admin/growth/content/' + versionHistoryPage + '/versions/' + version.id + '/restore', {}, { preserveScroll: true, onSuccess: () => { setVersionHistory(null); setVersionHistoryPage(null); } }); }} className="rounded-lg border px-3 py-2 text-xs font-bold">بازیابی به‌صورت پیش‌نویس</button></article>)}{versionHistory.length === 0 && !versionError && <p className="text-sm text-muted-foreground">نسخه‌ای برای این صفحه ثبت نشده است.</p>}</div></section>}
                {selected && <form onSubmit={submit} className="space-y-4 rounded-2xl border bg-card p-5 sm:p-7"><div className="flex items-center justify-between"><div><p className="text-xs font-bold text-emerald-600">{selected.industry}</p><h2 className="mt-1 text-xl font-black">ویرایش صفحه: {selected.title}</h2></div><button type="button" onClick={() => setSelected(null)} className="text-sm text-muted-foreground">بستن</button></div><div className="grid gap-4 md:grid-cols-2"><label className="grid gap-1 text-sm">عنوان صفحه<input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label><label className="grid gap-1 text-sm">وضعیت انتشار<select value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} className="h-10 rounded-lg border bg-background px-3"><option value="draft">پیش‌نویس</option><option value="published">انتشار عمومی</option></select></label><label className="grid gap-1 text-sm">Meta Title<input value={form.data.meta_title} onChange={(e) => form.setData('meta_title', e.target.value)} maxLength={180} className="h-10 rounded-lg border bg-background px-3" /></label><label className="grid gap-1 text-sm">Meta Description<textarea rows={2} value={form.data.meta_description} onChange={(e) => form.setData('meta_description', e.target.value)} maxLength={320} className="rounded-lg border bg-background p-3" /></label></div><label className="grid gap-2 text-sm">ساختار بخش‌های صفحه (JSON)<textarea dir="ltr" spellCheck={false} rows={22} value={sectionsJson} onChange={(e) => setSectionsJson(e.target.value)} className="rounded-xl border bg-slate-950 p-4 font-mono text-xs leading-6 text-emerald-100" /><span className="text-xs text-muted-foreground">هر بخش می‌تواند eyebrow، title، body و items شامل title و body داشته باشد.</span></label>{jsonError && <p role="alert" className="text-sm text-rose-600">{jsonError}</p>}{Object.values(form.errors).length > 0 && <p className="text-sm text-rose-600">{Object.values(form.errors).join(' · ')}</p>}<button disabled={form.processing} className="rounded-lg bg-primary px-6 py-3 font-bold text-primary-foreground">{form.processing ? 'در حال ذخیره…' : 'ذخیره و انتشار'}</button></form>}
            </main>
        </AppLayout>
    );
}
