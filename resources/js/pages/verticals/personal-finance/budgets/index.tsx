import { useState } from 'react';
import { AlertTriangle, Plus, SlidersHorizontal } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { FinanceShell, MetricCard, ProgressLine, SectionCard } from '@/components/verticals/personal-finance/finance-kit';

const budgets = [
    { name: 'خوراک و خرید روزانه', period: 'ماهانه', spent: '۷٬۲۰۰٬۰۰۰', limit: '۱۰٬۰۰۰٬۰۰۰', progress: 72 },
    { name: 'حمل‌ونقل', period: 'ماهانه', spent: '۲٬۴۰۰٬۰۰۰', limit: '۵٬۰۰۰٬۰۰۰', progress: 48 },
    { name: 'تفریح و سرگرمی', period: 'ماهانه', spent: '۳٬۸۰۰٬۰۰۰', limit: '۴٬۵۰۰٬۰۰۰', progress: 84 },
    { name: 'قبوض و خدمات', period: 'ماهانه', spent: '۱٬۱۰۰٬۰۰۰', limit: '۳٬۰۰۰٬۰۰۰', progress: 37 },
];
export default function PersonalFinanceBudgets() {
    const [period, setPeriod] = useState('ماه جاری');
    const [formOpen, setFormOpen] = useState(false);
    return <FinanceShell title="بودجه‌بندی" subtitle="برای دسته‌های مهم سقف تعیین کنید و روند مصرف را ببینید." active="/personal-finance/budgets" actions={<Button onClick={() => setFormOpen(v => !v)}><Plus className="size-4" /> بودجه جدید</Button>}>
        <section className="grid gap-3 sm:grid-cols-3"><MetricCard label="سقف کل بودجه" value="۲۲٬۵۰۰٬۰۰۰" hint="مجموع سقف‌های نمونه" icon={<SlidersHorizontal className="size-5" />} /><MetricCard label="مصرف‌شده" value="۱۴٬۵۰۰٬۰۰۰" hint="۶۴٪ از سقف نمونه" tone="warning" icon={<AlertTriangle className="size-5" />} /><MetricCard label="باقی‌مانده" value="۸٬۰۰۰٬۰۰۰" hint="مقدار محاسبه‌شده در داده نمونه" tone="positive" icon={<SlidersHorizontal className="size-5" />} /></section>
        {formOpen && <SectionCard title="ساخت بودجه — فرم نمایشی"><div className="grid gap-3 sm:grid-cols-3"><label className="space-y-1 text-sm">عنوان دسته<input className="h-10 w-full rounded-md border bg-background px-3" placeholder="مثلاً آموزش" /></label><label className="space-y-1 text-sm">سقف بودجه<input className="h-10 w-full rounded-md border bg-background px-3" placeholder="۰" inputMode="decimal" /></label><label className="space-y-1 text-sm">دوره<select className="h-10 w-full rounded-md border bg-background px-3"><option>ماهانه</option><option>هفتگی</option><option>سالانه</option></select></label></div><p className="mt-3 text-xs text-muted-foreground">ذخیره بودجه تا اتصال هسته مالی غیرفعال است.</p></SectionCard>}
        <SectionCard title="بودجه‌های دسته‌ای" description="نوار پیشرفت همراه با مقدار و سقف برای مقایسه سریع" action={<select aria-label="بازه بودجه" value={period} onChange={e => setPeriod(e.target.value)} className="h-9 rounded-md border bg-background px-3 text-sm"><option>ماه جاری</option><option>ماه قبل</option><option>فصل جاری</option></select>}>
            <div className="space-y-5">{budgets.map(b => <article key={b.name} className="space-y-2 rounded-xl border p-4"><div className="flex flex-wrap items-center justify-between gap-2"><div><h3 className="font-semibold">{b.name}</h3><p className="mt-1 text-xs text-muted-foreground">{b.period} · {period} · نمونه</p></div><span className="text-sm font-semibold tabular-nums">{b.progress}%</span></div><ProgressLine value={b.progress} color={b.progress >= 80 ? 'bg-amber-500' : 'bg-primary'} /><div className="flex justify-between gap-2 text-xs text-muted-foreground"><span>مصرف: {b.spent}</span><span>سقف: {b.limit}</span></div></article>)}</div>
        </SectionCard>
    </FinanceShell>;
}
