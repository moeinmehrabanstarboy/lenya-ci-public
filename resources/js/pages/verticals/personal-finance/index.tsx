import { Activity, ArrowDownLeft, ArrowUpRight, CalendarClock, Plus, Wallet } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { CashflowChart, FinanceShell, MetricCard, ProgressLine, sampleTransactions, SectionCard, TypeBadge } from '@/components/verticals/personal-finance/finance-kit';

export default function PersonalFinanceDashboard() {
    return <FinanceShell title="نمای کلی مالی" subtitle="تصویری روشن از جریان پول، تعهدات و هدف‌های مالی شما." actions={<Button disabled title="ثبت تراکنش پس از اتصال هسته مالی فعال می‌شود"><Plus className="size-4" /> تراکنش جدید</Button>}>
        <section className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
            <MetricCard label="موجودی حساب‌ها" value="۸۳٬۴۵۰٬۰۰۰" hint="مجموع snapshot حساب‌های نمونه" icon={<Wallet className="size-5" />} />
            <MetricCard label="درآمد این ماه" value="۵۲٬۸۰۰٬۰۰۰" hint="۴ رویداد درآمدی نمونه" tone="positive" icon={<ArrowDownLeft className="size-5" />} />
            <MetricCard label="هزینه این ماه" value="۲۱٬۳۵۰٬۰۰۰" hint="۱۸ رویداد هزینه‌ای نمونه" tone="warning" icon={<ArrowUpRight className="size-5" />} />
            <MetricCard label="خالص جریان نقدی" value="+۳۱٬۴۵۰٬۰۰۰" hint="درآمد منهای هزینه · نمونه" icon={<Activity className="size-5" />} />
        </section>
        <section className="grid gap-4 2xl:grid-cols-[1.5fr_1fr]">
            <SectionCard title="جریان نقدی" description="مقایسه روند درآمد و هزینه در بازه نمایشی">
                <CashflowChart />
            </SectionCard>
            <SectionCard title="بودجه‌های فعال" description="نمایش مصرف نسبت به سقف بودجه نمونه">
                <div className="space-y-5">
                    {[['خوراک', '۷٬۲۰۰٬۰۰۰', 72], ['حمل‌ونقل', '۲٬۴۰۰٬۰۰۰', 48], ['تفریح', '۳٬۸۰۰٬۰۰۰', 84]].map(([name, amount, value]) => <div key={name as string} className="space-y-2"><div className="flex justify-between gap-2 text-sm"><span className="font-medium">{name}</span><span className="tabular-nums text-muted-foreground">{amount} / سقف نمونه</span></div><ProgressLine value={value as number} color={(value as number) > 80 ? 'bg-amber-500' : 'bg-primary'} /><p className="text-xs text-muted-foreground">{value}% از سقف نمایشی</p></div>)}
                </div>
            </SectionCard>
        </section>
        <section className="grid gap-4 xl:grid-cols-[1.3fr_1fr]">
            <SectionCard title="تراکنش‌های اخیر" description="آخرین رویدادهای ساختگی در دفتر شخصی">
                <div className="divide-y">{sampleTransactions.slice(0, 4).map(item => <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"><div className="min-w-0"><p className="font-medium">{item.title}</p><p className="mt-1 text-xs text-muted-foreground">{item.category} · {item.date}</p></div><div className="flex items-center gap-3"><span className="font-semibold tabular-nums">{item.amount}</span><TypeBadge type={item.type} /></div></div>)}</div>
            </SectionCard>
            <SectionCard title="رویدادهای پیش‌رو" description="تعهدات و یادآوری‌های تقویم نمونه">
                <div className="space-y-3">
                    {[['فردا', 'قبض اینترنت', '۶۵۰٬۰۰۰'], ['۰۵ آذر', 'واریز پس‌انداز ماهانه', '۲٬۰۰۰٬۰۰۰'], ['۰۸ آذر', 'دریافت درآمد دوره‌ای', '۱۲٬۰۰۰٬۰۰۰']].map(([date, title, amount]) => <div key={title} className="flex items-center gap-3 rounded-xl border p-3"><div className="rounded-lg bg-muted p-2"><CalendarClock className="size-4" /></div><div className="min-w-0 flex-1"><p className="text-sm font-medium">{title}</p><p className="text-xs text-muted-foreground">{date}</p></div><span className="text-sm tabular-nums">{amount}</span></div>)}
                </div>
                <Badge variant="outline" className="mt-4">همه تاریخ‌ها نمونه‌اند</Badge>
            </SectionCard>
        </section>
    </FinanceShell>;
}
