import { useState } from 'react';
import { Flag, Plus, Target, TrendingUp } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { FinanceShell, MetricCard, ProgressLine, SectionCard } from '@/components/verticals/personal-finance/finance-kit';

const goals = [
    { title: 'صندوق اضطراری', saved: '۲۴٬۰۰۰٬۰۰۰', target: '۴۰٬۰۰۰٬۰۰۰', progress: 60, due: 'اسفند ۱۴۰۵', note: 'اولویت بالا' },
    { title: 'خرید لپ‌تاپ', saved: '۱۸٬۵۰۰٬۰۰۰', target: '۳۵٬۰۰۰٬۰۰۰', progress: 53, due: 'اردیبهشت ۱۴۰۶', note: 'هدف میان‌مدت' },
    { title: 'سفر تابستانی', saved: '۶٬۰۰۰٬۰۰۰', target: '۲۰٬۰۰۰٬۰۰۰', progress: 30, due: 'تیر ۱۴۰۶', note: 'هدف انعطاف‌پذیر' },
];
export default function PersonalFinanceGoals() {
    const [formOpen, setFormOpen] = useState(false);
    return <FinanceShell title="اهداف پس‌انداز" subtitle="پیشرفت هدف‌های مالی را در یک نمای قابل فهم دنبال کنید." active="/personal-finance/goals" actions={<Button onClick={() => setFormOpen(v => !v)}><Plus className="size-4" /> هدف جدید</Button>}>
        <section className="grid gap-3 sm:grid-cols-3"><MetricCard label="هدف‌های فعال" value="۳" hint="هدف نمونه در حال پیگیری" icon={<Target className="size-5" />} /><MetricCard label="جمع پس‌انداز" value="۴۸٬۵۰۰٬۰۰۰" hint="مجموع مشارکت‌های نمونه" tone="positive" icon={<TrendingUp className="size-5" />} /><MetricCard label="هدف نزدیک‌تر" value="۶۰٪" hint="پیشرفت صندوق اضطراری" icon={<Flag className="size-5" />} /></section>
        {formOpen && <SectionCard title="تعریف هدف جدید — پیش‌نمایش"><div className="grid gap-3 sm:grid-cols-3"><label className="space-y-1 text-sm">نام هدف<input className="h-10 w-full rounded-md border bg-background px-3" placeholder="نام هدف" /></label><label className="space-y-1 text-sm">مبلغ هدف<input className="h-10 w-full rounded-md border bg-background px-3" inputMode="decimal" placeholder="۰" /></label><label className="space-y-1 text-sm">موعد هدف<input className="h-10 w-full rounded-md border bg-background px-3" type="date" /></label></div><p className="mt-3 text-xs text-muted-foreground">هدف جدید فقط پس از اتصال API ذخیره خواهد شد.</p></SectionCard>}
        <section className="grid gap-4 lg:grid-cols-2">{goals.map(g => <article key={g.title} className="rounded-2xl border bg-card p-5"><div className="flex items-start justify-between gap-3"><div><h2 className="font-semibold">{g.title}</h2><p className="mt-1 text-xs text-muted-foreground">{g.note} · موعد {g.due}</p></div><div className="rounded-xl bg-primary/10 p-3 text-primary"><Target className="size-5" /></div></div><div className="mt-6 flex items-end justify-between gap-2"><div><p className="text-xs text-muted-foreground">جمع‌آوری‌شده</p><p className="mt-1 text-xl font-bold tabular-nums">{g.saved}</p></div><div className="text-left"><p className="text-xs text-muted-foreground">هدف نمونه</p><p className="mt-1 font-semibold tabular-nums">{g.target}</p></div></div><div className="mt-4"><ProgressLine value={g.progress} /><div className="mt-2 flex justify-between text-xs text-muted-foreground"><span>{g.progress}% تکمیل</span><span>باقی‌مانده: محاسبه نمونه</span></div></div><Button className="mt-5 w-full" variant="outline" disabled title="ثبت مشارکت پس از اتصال هسته فعال می‌شود">افزودن پس‌انداز</Button></article>)}</section>
    </FinanceShell>;
}
