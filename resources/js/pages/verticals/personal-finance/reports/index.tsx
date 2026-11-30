import { useState } from 'react';
import { ArrowDownLeft, ArrowUpRight, ChartNoAxesCombined, Download, PieChart } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { FinanceShell, MetricCard, CashflowChart, SectionCard, ProgressLine, DisabledAction } from '@/components/verticals/personal-finance/finance-kit';

const categories = [['خوراک و خرید روزانه', '۷٬۲۰۰٬۰۰۰', 34], ['حمل‌ونقل', '۲٬۴۰۰٬۰۰۰', 18], ['قبوض و خدمات', '۱٬۸۰۰٬۰۰۰', 13], ['تفریح و سرگرمی', '۳٬۸۰۰٬۰۰۰', 22], ['سایر', '۲٬۱۵۰٬۰۰۰', 13]] as const;
export default function PersonalFinanceReports() {
    const [range, setRange] = useState('ماه جاری');
    return <FinanceShell title="گزارش‌ها و تحلیل" subtitle="الگوی ورود و خروج پول را در یک بازه قابل مقایسه بررسی کنید." active="/personal-finance/reports" actions={<DisabledAction><Download className="size-4" /> خروجی گزارش</DisabledAction>}>
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3"><div><p className="text-sm font-medium">بازه گزارش</p><p className="text-xs text-muted-foreground">فقط برای داده‌های نمونه</p></div><select value={range} onChange={e => setRange(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>ماه جاری</option><option>ماه قبل</option><option>سه ماه اخیر</option><option>سال جاری</option></select></div>
        <section className="grid gap-3 sm:grid-cols-3"><MetricCard label="درآمد کل" value="۵۲٬۸۰۰٬۰۰۰" hint={range + ' · نمونه'} tone="positive" icon={<ArrowDownLeft className="size-5" />} /><MetricCard label="هزینه کل" value="۲۱٬۳۵۰٬۰۰۰" hint={range + ' · نمونه'} tone="warning" icon={<ArrowUpRight className="size-5" />} /><MetricCard label="نرخ پس‌انداز" value="۵۹٫۶٪" hint="شاخص محاسبه‌شده از داده نمونه" icon={<ChartNoAxesCombined className="size-5" />} /></section>
        <SectionCard title="روند جریان نقدی" description="مقایسه درآمد و هزینه در بازه انتخابی"><CashflowChart /></SectionCard>
        <SectionCard title="ترکیب هزینه‌ها" description="سهم دسته‌ها از مجموع هزینه نمونه"><div className="space-y-4">{categories.map(([name, amount, share]) => <div key={name} className="space-y-2"><div className="flex justify-between gap-2 text-sm"><span>{name}</span><span className="font-medium tabular-nums">{amount}</span></div><ProgressLine value={share} color="bg-primary" /><p className="text-xs text-muted-foreground">{share}% از هزینه‌های نمونه</p></div>)}</div><div className="mt-5 flex items-center gap-2 rounded-lg bg-muted/40 p-3 text-xs text-muted-foreground"><PieChart className="size-4" /> نمودار دسته‌بندی بر اساس سهم نمونه نمایش داده شده است، نه داده حساب واقعی.</div></SectionCard>
    </FinanceShell>;
}
