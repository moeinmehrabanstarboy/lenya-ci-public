import { useState } from 'react';
import { CalendarDays, ChevronLeft, ChevronRight, Clock3 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { FinanceShell, SectionCard } from '@/components/verticals/personal-finance/finance-kit';

const events = [
    { day: 2, title: 'قبض اینترنت', detail: 'هزینه · ۶۵۰٬۰۰۰', type: 'expense' },
    { day: 5, title: 'واریز پس‌انداز', detail: 'انتقال · ۲٬۰۰۰٬۰۰۰', type: 'transfer' },
    { day: 8, title: 'دریافت درآمد پروژه', detail: 'درآمد · ۱۲٬۰۰۰٬۰۰۰', type: 'income' },
    { day: 12, title: 'قسط نمونه', detail: 'تعهد مالی · مقدار تعیین‌نشده', type: 'reminder' },
    { day: 18, title: 'تمدید اشتراک', detail: 'هزینه · ۳۹۰٬۰۰۰', type: 'expense' },
];
export default function PersonalFinanceCalendar() {
    const [month, setMonth] = useState(8);
    const [selected, setSelected] = useState(8);
    const monthName = month === 8 ? 'آذر ۱۴۰۵' : month === 7 ? 'آبان ۱۴۰۵' : 'دی ۱۴۰۵';
    const days = Array.from({ length: 30 }, (_, i) => i + 1);
    const selectedEvents = events.filter(e => e.day === selected);
    return <FinanceShell title="تقویم مالی" subtitle="سررسیدها، دریافت‌های مورد انتظار و یادآوری‌ها را کنار هم ببینید." active="/personal-finance/calendar">
        <SectionCard title="برنامه ماهانه" description="تقویم نمایشی؛ روزها و رویدادها ساختگی‌اند." action={<div className="flex items-center gap-2"><Button size="icon" variant="outline" aria-label="ماه قبل" onClick={() => setMonth(m => Math.max(7, m - 1))}><ChevronRight className="size-4" /></Button><span className="min-w-24 text-center text-sm font-semibold">{monthName}</span><Button size="icon" variant="outline" aria-label="ماه بعد" onClick={() => setMonth(m => Math.min(9, m + 1))}><ChevronLeft className="size-4" /></Button></div>}>
            <div className="grid grid-cols-7 gap-1 sm:gap-2">{['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'].map(x => <div key={x} className="py-2 text-center text-xs font-medium text-muted-foreground">{x}</div>)}{days.map(day => { const hasEvent = events.some(e => e.day === day); return <button key={day} type="button" onClick={() => setSelected(day)} aria-pressed={selected === day} className={'min-h-14 rounded-xl border p-1 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-20 sm:p-2 ' + (selected === day ? 'border-primary bg-primary/10' : 'hover:bg-muted/50')}><span className="font-medium tabular-nums">{day}</span>{hasEvent && <span className="mx-auto mt-2 block size-1.5 rounded-full bg-primary" aria-label="دارای رویداد" />}</button>; })}</div>
        </SectionCard>
        <SectionCard title={'رویدادهای ' + selected + ' آذر'} description="جزئیات رویدادهای انتخاب‌شده">
            {selectedEvents.length ? <div className="space-y-3">{selectedEvents.map(e => <div key={e.title} className="flex items-center gap-3 rounded-xl border p-4"><div className="rounded-lg bg-muted p-2"><CalendarDays className="size-4" /></div><div className="min-w-0 flex-1"><p className="font-medium">{e.title}</p><p className="mt-1 text-xs text-muted-foreground">{e.detail}</p></div><span className="text-xs text-muted-foreground">نمونه</span></div>)}</div> : <div className="rounded-xl border border-dashed p-8 text-center"><Clock3 className="mx-auto size-7 text-muted-foreground" /><p className="mt-2 font-medium">برای این روز رویدادی ثبت نشده است</p><p className="mt-1 text-sm text-muted-foreground">روز دیگری را انتخاب کنید یا بعداً یادآوری اضافه کنید.</p></div>}
        </SectionCard>
    </FinanceShell>;
}
