import { Head, useForm } from '@inertiajs/react';
import { Award, Save, ShieldCheck, Sparkles, Trophy, Users, Zap } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
type Level = { id: number; key: string; title: string; minXp: number; sortOrder: number; isActive: boolean };
type Props = {
    levels: Level[];
    settings: { enabled: boolean; dailyXpCap: number; weeklyXpCap: number };
    stats: { activeUsers30d: number; xpDistributed: number; xpToday: number; activeMissions: number; completedMissions: number };
};
const number = (value: number) => value.toLocaleString('fa-IR');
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
export default function LenyaClubAdmin({ levels, settings, stats }: Props) {
    const settingForm = useForm({ enabled: settings.enabled, daily_xp_cap: String(settings.dailyXpCap), weekly_xp_cap: String(settings.weeklyXpCap) });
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
                        <label className="block space-y-1 text-sm"><span>سقف XP روزانه هر کاربر</span><input type="number" min="0" max="1000000" className="h-10 w-full rounded-lg border bg-background px-3" value={settingForm.data.daily_xp_cap} onChange={(event) => settingForm.setData('daily_xp_cap', event.target.value)} /></label>
                        <label className="block space-y-1 text-sm"><span>سقف XP هفتگی هر کاربر</span><input type="number" min="0" max="5000000" className="h-10 w-full rounded-lg border bg-background px-3" value={settingForm.data.weekly_xp_cap} onChange={(event) => settingForm.setData('weekly_xp_cap', event.target.value)} /></label>
                        <p className="text-xs leading-6 text-muted-foreground">XP ثبت‌شده در دفترکل تغییرناپذیر است. تغییر سقف‌ها فقط روی پاداش‌های بعدی اثر می‌گذارد و XP موجود را دست‌کاری نمی‌کند.</p>
                        <Button disabled={settingForm.processing}><Save className="ml-2 size-4" /> ذخیره تنظیمات</Button>
                        {Object.values(settingForm.errors).map((error) => <p key={error} className="text-xs text-destructive">{error}</p>)}
                    </form>
                </CardContent></Card>
            </section>
        </main>
    </>;
}
