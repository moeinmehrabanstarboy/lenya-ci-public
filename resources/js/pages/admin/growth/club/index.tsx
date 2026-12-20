import { Head, useForm } from '@inertiajs/react';
import { Award, ImagePlus, Save, ShieldCheck, Sparkles, Trophy, Users, Zap } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
type Level = { id: number; key: string; title: string; minXp: number; sortOrder: number; isActive: boolean };
type PosterTemplate = { id: number; key: string; title: string; description: string; accentColor: string; isActive: boolean; sortOrder: number; postersCount: number };
type Props = {
    levels: Level[];
    posterTemplates: PosterTemplate[];
    settings: { enabled: boolean; dailyXpCap: number; weeklyXpCap: number; flameLabEnabled: boolean; qrEnabled: boolean; posterEnabled: boolean; dailyFlameLabLimit: number };
    stats: { activeUsers30d: number; xpDistributed: number; xpToday: number; activeMissions: number; completedMissions: number };
};
const number = (value: number) => value.toLocaleString('fa-IR');
function PosterTemplateEditor({ template }: { template: PosterTemplate }) {
    const form = useForm({
        title: template.title,
        description: template.description,
        accent_color: template.accentColor,
        sort_order: String(template.sortOrder),
        is_active: template.isActive,
    });
    return <form className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2" onSubmit={(event) => {
        event.preventDefault();
        form.patch('/admin/growth/club/poster-templates/' + template.id);
    }}>
        <div className="flex items-center justify-between gap-3 sm:col-span-2">
            <div className="flex items-center gap-2"><span className="size-4 rounded-full border" style={{ backgroundColor: form.data.accent_color }} /><span className="text-xs font-semibold">{template.key} · {template.postersCount.toLocaleString('fa-IR')} طرح ذخیره‌شده</span></div>
            <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} /> فعال</label>
        </div>
        <label className="grid gap-1 text-sm">عنوان قالب
            <input value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} className="h-10 rounded-lg border bg-background px-3" />
        </label>
        <label className="grid gap-1 text-sm">رنگ تأکیدی
            <input type="color" value={form.data.accent_color} onChange={(event) => form.setData('accent_color', event.target.value)} className="h-10 w-full rounded-lg border bg-background p-1" />
        </label>
        <label className="grid gap-1 text-sm sm:col-span-2">توضیحات
            <textarea rows={2} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} className="rounded-lg border bg-background p-3" />
        </label>
        <label className="grid gap-1 text-sm">ترتیب نمایش
            <input type="number" min="0" max="1000" value={form.data.sort_order} onChange={(event) => form.setData('sort_order', event.target.value)} className="h-10 rounded-lg border bg-background px-3" />
        </label>
        <div className="flex items-end"><Button size="sm" disabled={form.processing}><Save className="ml-2 size-4" /> ذخیره قالب</Button></div>
        {Object.values(form.errors).map((error) => <p key={error} className="text-xs text-destructive sm:col-span-2">{error}</p>)}
    </form>;
}

function LevelEditor({ level }: { level: Level }) {
    const form = useForm({ title: level.title, min_xp: String(level.minXp), sort_order: String(level.sortOrder), is_active: level.isActive });
    return <form className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_140px_110px_auto] sm:items-end" onSubmit={(event) => { event.preventDefault(); form.patch('/admin/growth/club/levels/' + level.id); }}>
        <label className="space-y-1 text-sm"><span>عنوان سطح</span><input className="h-10 w-full rounded-lg border bg-background px-3" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} /></label>
        <label className="space-y-1 text-sm"><span>حداقل XP</span><input type="number" min="0" className="h-10 w-full rounded-lg border bg-background px-3" value={form.data.min_xp} onChange={(event) => form.setData('min_xp', event.target.value)} /></label>
        <label className="flex h-10 items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} disabled={level.minXp === 0} onChange={(event) => form.setData('is_active', event.target.checked)} /> فعال</label>
        <Button size="sm" disabled={form.processing}><Save className="ml-2 size-4" /> ذخیره</Button>
        {Object.values(form.errors).map((error) => <p key={error} className="text-xs text-destructive sm:col-span-4">{error}</p>)}
    </form>;
}
export default function LenyaClubAdmin({ levels, posterTemplates, settings, stats }: Props) {
    const settingForm = useForm({ enabled: settings.enabled, daily_xp_cap: String(settings.dailyXpCap), weekly_xp_cap: String(settings.weeklyXpCap), flame_lab_enabled: settings.flameLabEnabled, qr_enabled: settings.qrEnabled, poster_enabled: settings.posterEnabled, daily_flame_lab_limit: String(settings.dailyFlameLabLimit) });
    const newTemplate = useForm({ key: '', title: '', description: '', accent_color: '#8B5CF6' });
    const newLevel = useForm({ key: '', title: '', min_xp: '' });
    return <>
        <Head title="مدیریت Lenya Club" />
        <main dir="rtl" className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
            <header><p className="text-sm font-bold text-primary">مدیریت پلتفرم لنیا</p><h1 className="mt-1 text-3xl font-black">مرکز مدیریت Lenya Club</h1><p className="mt-2 text-sm text-muted-foreground">تنظیم سطح‌ها، سقف XP و مشاهده شاخص‌های تجمیعی باشگاه.</p></header>
            <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                {[
                    { label: 'کاربران فعال ۳۰ روزه', value: stats.activeUsers30d, icon: <Users /> },
                    { label: 'XP توزیع‌شده', value: stats.xpDistributed, icon: <Zap /> },
                    { label: 'XP امروز', value: stats.xpToday, icon: <Sparkles /> },
                    { label: 'مأموریت فعال', value: stats.activeMissions, icon: <Trophy /> },
                    { label: 'مأموریت تکمیل‌شده', value: stats.completedMissions, icon: <Award /> },
                ].map((item) => <Card key={item.label}><CardContent className="flex items-center gap-3 p-4"><span className="rounded-xl bg-primary/10 p-3 text-primary">{item.icon}</span><div><p className="text-xs text-muted-foreground">{item.label}</p><p className="text-2xl font-black tabular-nums">{number(item.value)}</p></div></CardContent></Card>)}
            </section>
            <section className="grid gap-6 xl:grid-cols-[1.2fr_1fr]">
                <Card><CardHeader><CardTitle className="flex items-center gap-2"><Trophy className="size-5 text-primary" /> مدیریت سطح‌ها</CardTitle></CardHeader><CardContent className="space-y-3">
                    {levels.map((level) => <LevelEditor key={level.id} level={level} />)}
                    <form className="grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-3" onSubmit={(event) => { event.preventDefault(); newLevel.post('/admin/growth/club/levels', { onSuccess: () => newLevel.reset() }); }}>
                        <label className="space-y-1 text-sm"><span>شناسه انگلیسی</span><input required pattern="[a-z][a-z0-9_]*" className="h-10 w-full rounded-lg border bg-background px-3" placeholder="innovator" value={newLevel.data.key} onChange={(event) => newLevel.setData('key', event.target.value)} /></label>
                        <label className="space-y-1 text-sm"><span>عنوان فارسی</span><input required className="h-10 w-full rounded-lg border bg-background px-3" value={newLevel.data.title} onChange={(event) => newLevel.setData('title', event.target.value)} /></label>
                        <label className="space-y-1 text-sm"><span>XP لازم</span><input required type="number" min="0" className="h-10 w-full rounded-lg border bg-background px-3" value={newLevel.data.min_xp} onChange={(event) => newLevel.setData('min_xp', event.target.value)} /></label>
                        <div className="sm:col-span-3"><Button size="sm" disabled={newLevel.processing}>افزودن سطح</Button></div>
                        {Object.values(newLevel.errors).map((error) => <p key={error} className="text-xs text-destructive sm:col-span-3">{error}</p>)}
                    </form>
                </CardContent></Card>
                <Card><CardHeader><CardTitle className="flex items-center gap-2"><ShieldCheck className="size-5 text-primary" /> تنظیمات و کنترل مصرف</CardTitle></CardHeader><CardContent>
                    <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); settingForm.patch('/admin/growth/club/settings'); }}>
                        <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={settingForm.data.enabled} onChange={(event) => settingForm.setData('enabled', event.target.checked)} /> فعال‌بودن Lenya Club برای کاربران</label>
                        <div className="rounded-xl border p-3">
                            <p className="mb-3 text-sm font-bold">دسترسی ابزارهای شخصی</p>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={settingForm.data.flame_lab_enabled} onChange={(event) => settingForm.setData('flame_lab_enabled', event.target.checked)} /> آزمایشگاه شعله</label>
                                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={settingForm.data.qr_enabled} onChange={(event) => settingForm.setData('qr_enabled', event.target.checked)} /> سازنده QR</label>
                                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={settingForm.data.poster_enabled} onChange={(event) => settingForm.setData('poster_enabled', event.target.checked)} /> استودیوی پوستر</label>
                            </div>
                        </div>
                        <label className="block space-y-1 text-sm"><span>سقف درخواست روزانه آزمایشگاه شعله برای هر کاربر</span><input type="number" min="0" max="500" className="h-10 w-full rounded-lg border bg-background px-3" value={settingForm.data.daily_flame_lab_limit} onChange={(event) => settingForm.setData('daily_flame_lab_limit', event.target.value)} /></label>
                        <label className="block space-y-1 text-sm"><span>سقف XP روزانه هر کاربر</span><input type="number" min="0" max="1000000" className="h-10 w-full rounded-lg border bg-background px-3" value={settingForm.data.daily_xp_cap} onChange={(event) => settingForm.setData('daily_xp_cap', event.target.value)} /></label>
                        <label className="block space-y-1 text-sm"><span>سقف XP هفتگی هر کاربر</span><input type="number" min="0" max="5000000" className="h-10 w-full rounded-lg border bg-background px-3" value={settingForm.data.weekly_xp_cap} onChange={(event) => settingForm.setData('weekly_xp_cap', event.target.value)} /></label>
                        <p className="text-xs leading-6 text-muted-foreground">XP ثبت‌شده در دفترکل تغییرناپذیر است. تغییر سقف‌ها فقط روی پاداش‌های بعدی اثر می‌گذارد و XP موجود را دست‌کاری نمی‌کند.</p>
                        <Button disabled={settingForm.processing}><Save className="ml-2 size-4" /> ذخیره تنظیمات</Button>
                        {Object.values(settingForm.errors).map((error) => <p key={error} className="text-xs text-destructive">{error}</p>)}
                    </form>
                </CardContent></Card>
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><ImagePlus className="size-5 text-primary" /> کتابخانه قالب‌های پوستر</CardTitle></CardHeader>
                    <CardContent className="space-y-3">
                        {posterTemplates.map((template) => <PosterTemplateEditor key={template.id} template={template} />)}
                        <form className="grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-2" onSubmit={(event) => {
                            event.preventDefault();
                            newTemplate.post('/admin/growth/club/poster-templates', { onSuccess: () => newTemplate.reset() });
                        }}>
                            <p className="text-sm font-bold sm:col-span-2">افزودن قالب جدید</p>
                            <label className="grid gap-1 text-sm">کلید انگلیسی
                                <input required pattern="[a-z][a-z0-9_-]*" value={newTemplate.data.key} onChange={(event) => newTemplate.setData('key', event.target.value)} className="h-10 rounded-lg border bg-background px-3" placeholder="seasonal" />
                            </label>
                            <label className="grid gap-1 text-sm">عنوان
                                <input required value={newTemplate.data.title} onChange={(event) => newTemplate.setData('title', event.target.value)} className="h-10 rounded-lg border bg-background px-3" />
                            </label>
                            <label className="grid gap-1 text-sm">رنگ تأکیدی
                                <input type="color" value={newTemplate.data.accent_color} onChange={(event) => newTemplate.setData('accent_color', event.target.value)} className="h-10 w-full rounded-lg border bg-background p-1" />
                            </label>
                            <label className="grid gap-1 text-sm">توضیحات
                                <textarea required rows={2} value={newTemplate.data.description} onChange={(event) => newTemplate.setData('description', event.target.value)} className="rounded-lg border bg-background p-3" />
                            </label>
                            <div className="sm:col-span-2"><Button size="sm" disabled={newTemplate.processing}>افزودن قالب</Button></div>
                            {Object.values(newTemplate.errors).map((error) => <p key={error} className="text-xs text-destructive sm:col-span-2">{error}</p>)}
                        </form>
                    </CardContent>
                </Card>
            </section>
        </main>
    </>;
}
