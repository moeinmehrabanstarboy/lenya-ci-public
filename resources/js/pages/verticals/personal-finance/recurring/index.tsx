import { Repeat2, PauseCircle, CalendarClock } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { FinanceShell, SectionCard, SampleTable, DisabledAction } from '@/components/verticals/personal-finance/finance-kit';

const rules = [
    { title: 'اشتراک اینترنت', kind: 'هزینه', cadence: 'ماهانه', amount: '۶۵۰٬۰۰۰', next: '۰۳ آذر', account: 'حساب روزمره', status: 'فعال' },
    { title: 'واریز پس‌انداز', kind: 'انتقال', cadence: 'ماهانه', amount: '۲٬۰۰۰٬۰۰۰', next: '۰۵ آذر', account: 'حساب پس‌انداز', status: 'فعال' },
    { title: 'دریافت درآمد پروژه', kind: 'درآمد', cadence: 'هر دو هفته', amount: '۱۲٬۰۰۰٬۰۰۰', next: '۰۸ آذر', account: 'حساب روزمره', status: 'نیازمند بررسی' },
];
export default function PersonalFinanceRecurring() {
    return <FinanceShell title="تراکنش‌های تکرارشونده" subtitle="پرداخت‌ها و دریافت‌های دوره‌ای را پیش از موعد مرور کنید." active="/personal-finance/recurring">
        <section className="grid gap-3 sm:grid-cols-3"><div className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">قواعد فعال</p><p className="mt-2 text-2xl font-bold">۳</p><p className="mt-1 text-xs text-muted-foreground">همه نمونه‌اند</p></div><div className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">هزینه دوره‌ای پیش‌رو</p><p className="mt-2 text-2xl font-bold tabular-nums">۶۵۰٬۰۰۰</p><p className="mt-1 text-xs text-muted-foreground">مقدار نمونه</p></div><div className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">نیازمند بررسی</p><p className="mt-2 text-2xl font-bold">۱</p><p className="mt-1 text-xs text-muted-foreground">پیش از اجرای احتمالی</p></div></section>
        <SectionCard title="قواعد دوره‌ای" description="تناوب و رویداد بعدی برای هر قاعده"><SampleTable headers={['عنوان', 'نوع', 'تناوب', 'مقدار نمونه', 'حساب', 'موعد بعدی', 'وضعیت', 'کنترل']} rows={rules.map(r => [<span className="font-medium">{r.title}</span>, r.kind, r.cadence, r.amount, r.account, r.next, <Badge variant={r.status === 'فعال' ? 'secondary' : 'outline'}>{r.status}</Badge>, <DisabledAction><PauseCircle className="size-4" /> توقف</DisabledAction>])} /></SectionCard>
        <div className="flex items-start gap-3 rounded-xl border p-4 text-sm text-muted-foreground"><CalendarClock className="mt-0.5 size-5 shrink-0" /><p>قاعده تکرارشونده به معنی پرداخت خودکار نیست. اجرای واقعی، زمان‌بندی، idempotency، لغو و ثبت audit باید در هسته مالی و با رضایت روشن کاربر طراحی شوند.</p><Repeat2 className="hidden size-5 shrink-0 sm:block" /></div>
    </FinanceShell>;
}
