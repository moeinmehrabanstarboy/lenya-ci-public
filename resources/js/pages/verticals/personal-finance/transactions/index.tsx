import { useMemo, useState } from 'react';
import { ArrowLeftRight, Plus, Search } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { FinanceShell, SectionCard, SampleTable, TypeBadge, sampleTransactions, DisabledAction } from '@/components/verticals/personal-finance/finance-kit';

export default function PersonalFinanceTransactions() {
    const [query, setQuery] = useState('');
    const [type, setType] = useState('همه');
    const [formOpen, setFormOpen] = useState(false);
    const rows = useMemo(() => sampleTransactions.filter(x => (type === 'همه' || x.type === type) && (!query.trim() || [x.title, x.category, x.account, x.id].some(v => v.toLowerCase().includes(query.trim().toLowerCase())))), [query, type]);
    return <FinanceShell title="تراکنش‌ها" subtitle="مرور درآمد، هزینه و انتقال‌های شخصی." active="/personal-finance/transactions" actions={<Button onClick={() => setFormOpen(v => !v)}><Plus className="size-4" /> ثبت تراکنش نمونه</Button>}>
        {formOpen && <SectionCard title="فرم ثبت تراکنش" description="این فرم فقط برای ارزیابی جریان ورود اطلاعات است."><div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><label className="space-y-1 text-sm">نوع<select className="h-10 w-full rounded-md border bg-background px-3"><option>هزینه</option><option>درآمد</option><option>انتقال</option></select></label><label className="space-y-1 text-sm">مقدار<Input inputMode="decimal" placeholder="۰" /></label><label className="space-y-1 text-sm">تاریخ<Input type="date" /></label><label className="space-y-1 text-sm">دسته<select className="h-10 w-full rounded-md border bg-background px-3"><option>خوراک</option><option>درآمد شغلی</option><option>قبوض و خدمات</option><option>انتقال داخلی</option></select></label><label className="space-y-1 text-sm">حساب<select className="h-10 w-full rounded-md border bg-background px-3"><option>حساب روزمره</option><option>کیف پول نقدی</option><option>پس‌انداز</option></select></label><label className="space-y-1 text-sm">شرح<Input placeholder="شرح کوتاه" /></label></div><div className="mt-4 flex flex-wrap items-center gap-3"><DisabledAction>ثبت در دفتر مالی</DisabledAction><span className="text-xs text-muted-foreground">داده فرم به سرور ارسال نمی‌شود.</span></div></SectionCard>}
        <SectionCard title="دفتر تراکنش‌ها" description="جست‌وجو بر اساس شرح، دسته، حساب یا شناسه">
            <div className="mb-4 flex flex-col gap-3 md:flex-row"><div className="relative flex-1"><Search className="absolute right-3 top-3 size-4 text-muted-foreground" /><Input className="pr-9" value={query} onChange={e => setQuery(e.target.value)} placeholder="جست‌وجوی تراکنش..." aria-label="جست‌وجوی تراکنش" /></div><div className="flex flex-wrap gap-2">{['همه', 'درآمد', 'هزینه', 'انتقال'].map(x => <Button key={x} size="sm" variant={type === x ? 'default' : 'outline'} aria-pressed={type === x} onClick={() => setType(x)}>{x}</Button>)}</div></div>
            <SampleTable headers={['شرح', 'دسته', 'حساب', 'زمان', 'مقدار نمونه', 'نوع']} rows={rows.map(x => [<div><p className="font-medium">{x.title}</p><p dir="ltr" className="text-xs text-muted-foreground">{x.id}</p></div>, x.category, x.account, x.date, <span className="font-semibold tabular-nums">{x.amount}</span>, <TypeBadge type={x.type} />])} empty="تراکنشی مطابق فیلترها پیدا نشد." />
        </SectionCard>
        <div className="flex items-start gap-2 rounded-xl border p-4 text-xs leading-6 text-muted-foreground"><ArrowLeftRight className="mt-1 size-4 shrink-0" /> انتقال بین حساب‌ها باید در دفترکل مشترک بدون دوباره‌شماری درآمد و هزینه ثبت شود؛ این نمونه هیچ ثبت مالی انجام نمی‌دهد.</div>
    </FinanceShell>;
}
