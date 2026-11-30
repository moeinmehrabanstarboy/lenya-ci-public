import { Head } from '@inertiajs/react';
import { ArrowLeftRight, Boxes, ClipboardPlus, PackageCheck, Plus, RefreshCw } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    DataTable, FilterBar, FormSection, MetricCard, OperationsShell, SamplePageNote,
    StatusBadge, SummaryPanel, Timeline, matchesSampleStatus, sampleInventory,
} from '@/components/workspaces/operations/operations-kit';

type Movement = { id: string; product: string; warehouse: string; direction: string; quantity: number; reason: string; time: string; status: string };

export default function InventoryPage() {
    const [rows, setRows] = useState<Movement[]>(sampleInventory);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('همه');
    const [warehouse, setWarehouse] = useState('همه انبارها');
    const [mode, setMode] = useState<'انتقال' | 'اصلاح'>('انتقال');
    const [showForm, setShowForm] = useState(false);
    const [product, setProduct] = useState('کالای نمونه A');
    const [quantity, setQuantity] = useState('1');
    const [reason, setReason] = useState('');
    const [notice, setNotice] = useState('');
    const [state, setState] = useState<'normal' | 'loading' | 'empty' | 'error' | 'success'>('normal');

    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.product, row.warehouse, row.reason, row.direction].join(' '))
        .filter((row) => warehouse === 'همه انبارها' || row.warehouse === warehouse), [rows, query, status, warehouse]);

    function addMovement(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const amount = Number(quantity);
        if (!Number.isInteger(amount) || amount <= 0 || !reason.trim()) { setNotice('تعداد مثبت و دلیل مشخص وارد کنید.'); return; }
        const item: Movement = { id: 'MOV-NEW-' + (rows.length + 1), product, warehouse: mode === 'انتقال' ? 'انبار مقصد نمونه' : 'انبار مرکزی', direction: mode, quantity: amount, reason: reason.trim(), time: 'همین لحظه · محلی', status: 'پیش‌نویس' };
        setRows((current) => [item, ...current]); setShowForm(false); setReason(''); setQuantity('1'); setNotice('گردش نمونه به‌صورت محلی ایجاد شد؛ موجودی واقعی تغییر نکرد.');
    }

    return (
        <>
            <Head title="انبار و گردش موجودی" />
            <OperationsShell active="inventory" title="انبار و موجودی" description="نمای چندانباره، گردش کالا، انتقال و اصلاح موجودی با دلیل؛ تمام داده‌ها و نتایج نمایشی‌اند.">
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <MetricCard title="محل‌های نگهداری" value="۳" hint="دو انبار و یک قفسه نمونه" icon={<Boxes className="size-5" />} />
                    <MetricCard title="اقلام دارای موجودی" value="۲۸" hint="عدد نمونه" icon={<PackageCheck className="size-5" />} />
                    <MetricCard title="گردش امروز" value={rows.filter((row) => row.time.includes('امروز')).length + 1} hint="ورود و خروج ساختگی" icon={<RefreshCw className="size-5" />} />
                    <MetricCard title="هشدار کمبود" value="۲" hint="نیازمند بازبینی آستانه‌ها" icon={<ClipboardPlus className="size-5" />} tone="warning" />
                </section>
                <section className="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(260px,1fr)]">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><CardTitle>گردش موجودی نمونه</CardTitle><CardDescription>ردیف را برای بررسی در نظر بگیرید؛ دفتر موجودی واقعی نیست.</CardDescription></div><Button onClick={() => setShowForm((value) => !value)}><Plus className="ml-2 size-4" />گردش جدید</Button></CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-2 sm:grid-cols-2"><FilterBar query={query} onQueryChange={setQuery} status={status} onStatusChange={setStatus} /><label className="text-xs text-muted-foreground">محل نگهداری<select value={warehouse} onChange={(event) => setWarehouse(event.target.value)} className="mt-1 h-9 w-full rounded-md border bg-background px-3 text-sm text-foreground"><option>همه انبارها</option><option>انبار مرکزی</option><option>انبار شعبه ۱</option><option>انبار مقصد نمونه</option></select></label></div>
                            {showForm ? <form onSubmit={addMovement} className="space-y-4 rounded-xl border border-dashed p-4">
                                <div className="flex gap-2"><Button type="button" size="sm" variant={mode === 'انتقال' ? 'default' : 'outline'} onClick={() => setMode('انتقال')}>انتقال بین انبارها</Button><Button type="button" size="sm" variant={mode === 'اصلاح' ? 'default' : 'outline'} onClick={() => setMode('اصلاح')}>اصلاح با دلیل</Button></div>
                                <FormSection title={mode + ' نمونه'} description="تغییر فقط به گردش ساختگی در حافظه همین صفحه اضافه می‌شود.">
                                    <label className="space-y-1 text-sm">کالا<select value={product} onChange={(event) => setProduct(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3"><option>کالای نمونه A</option><option>کالای نمونه B</option><option>کالای نمونه C</option></select></label>
                                    <label className="space-y-1 text-sm">تعداد<Input type="number" min="1" step="1" value={quantity} onChange={(event) => setQuantity(event.target.value)} required /></label>
                                    <label className="space-y-1 text-sm sm:col-span-2">دلیل / مقصد<Input value={reason} onChange={(event) => setReason(event.target.value)} placeholder="مثلاً جابه‌جایی یا شمارش مجدد" required /></label>
                                </FormSection>
                                <div className="flex justify-end gap-2"><Button variant="outline" type="button" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">افزودن گردش محلی</Button></div>
                            </form> : null}
                            {state === 'error' ? <p role="alert" className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm">نمایش نمونه با خطا روبه‌رو شد. حالت عادی را انتخاب کنید.</p> : state === 'loading' ? <p role="status" className="rounded-lg bg-muted p-5 text-sm">در حال بارگذاری نمایشی…</p> : state === 'empty' ? <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">برای این حالت داده‌ای نمایش داده نمی‌شود.</p> : <DataTable rows={filtered} columns={[
                                { key: 'id', label: 'شناسه گردش' }, { key: 'product', label: 'کالا' }, { key: 'warehouse', label: 'انبار' },
                                { key: 'direction', label: 'نوع' }, { key: 'quantity', label: 'تعداد' }, { key: 'reason', label: 'دلیل' },
                                { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                            ]} />}
                            <div className="flex flex-wrap gap-2">{(['normal', 'loading', 'empty', 'error', 'success'] as const).map((value) => <Button key={value} size="sm" variant="outline" onClick={() => { setState(value); if (value === 'success') setNotice('حالت موفقیت نمایشی فعال شد.'); }}>{({normal:'عادی',loading:'بارگذاری',empty:'خالی',error:'خطا',success:'موفقیت'})[value]}</Button>)}</div>
                            {notice ? <p role="status" className="text-xs text-muted-foreground">{notice}</p> : null}
                        </CardContent>
                    </Card>
                    <div className="space-y-4">
                        <SummaryPanel title="محل‌های نگهداری" rows={[{ label: 'انبار مرکزی', value: '۱۸ قلم نمونه' }, { label: 'انبار شعبه ۱', value: '۹ قلم نمونه' }, { label: 'قفسه فروش', value: '۳ قلم نمونه' }]} />
                        <Card><CardHeader><CardTitle>تاریخچه کوتاه</CardTitle></CardHeader><CardContent><Timeline items={[{ title: 'رسید خرید نمونه', detail: 'ورود ۱۲ واحد از کالای A', time: 'امروز · ۱۰:۱۵' }, { title: 'مصرف / خروج نمونه', detail: 'خروج ۳ واحد از کالای B', time: 'امروز · ۱۱:۲۰' }, { title: 'انتقال بین محل‌ها', detail: '۸ واحد در گردش نمایشی', time: 'دیروز · ۱۵:۴۰' }]} /></CardContent></Card>
                    </div>
                </section>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
InventoryPage.layout = { breadcrumbs: [{ title: 'انبار' }] };
