import { Head } from '@inertiajs/react';
import { Boxes, ClipboardPlus, PackageCheck, Plus, RefreshCw } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    DataTable, FilterBar, FormSection, MetricCard, OperationsShell, SamplePageNote,
    StatusBadge, SummaryPanel, Timeline, matchesSampleStatus, sampleInventory,
} from '@/components/workspaces/operations/operations-kit';

type Movement = { id: string; product: string; warehouse: string; direction: string; quantity: number; reason: string; time: string; status: string };
const warehouseOptions = ['انبار مرکزی', 'انبار شعبه ۱', 'قفسه فروش', 'انبار مقصد نمونه'];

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
    const [sourceWarehouse, setSourceWarehouse] = useState(warehouseOptions[0]);
    const [destinationWarehouse, setDestinationWarehouse] = useState(warehouseOptions[1]);
    const [adjustmentWarehouse, setAdjustmentWarehouse] = useState(warehouseOptions[0]);
    const [adjustmentDirection, setAdjustmentDirection] = useState<'افزایش' | 'کاهش'>('افزایش');
    const [pendingMovement, setPendingMovement] = useState<Movement | null>(null);
    const [notice, setNotice] = useState('گردش‌ها نمونه‌اند؛ موجودی واقعی در این صفحه تغییر نمی‌کند.');
    const [state, setState] = useState<'normal' | 'loading' | 'empty' | 'error' | 'success'>('normal');

    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.product, row.warehouse, row.reason, row.direction].join(' '))
        .filter((row) => warehouse === 'همه انبارها' || row.warehouse.includes(warehouse)), [rows, query, status, warehouse]);

    function addMovement(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const amount = Number(quantity);
        if (!Number.isInteger(amount) || amount <= 0 || !reason.trim()) {
            setNotice('تعداد باید عدد صحیح مثبت و دلیل گردش باید مشخص باشد.');
            return;
        }
        if (mode === 'انتقال' && sourceWarehouse === destinationWarehouse) {
            setNotice('انبار مبدأ و مقصد انتقال باید متفاوت باشند.');
            return;
        }

        const locationLabel = mode === 'انتقال'
            ? sourceWarehouse + ' ← ' + destinationWarehouse
            : adjustmentWarehouse;
        const directionLabel = mode === 'انتقال' ? 'انتقال' : 'اصلاح · ' + adjustmentDirection;
        const item: Movement = {
            id: 'MOV-DRAFT-' + (rows.length + 1),
            product,
            warehouse: locationLabel,
            direction: directionLabel,
            quantity: amount,
            reason: reason.trim(),
            time: 'همین لحظه · محلی',
            status: 'پیش‌نویس',
        };
        setPendingMovement(item);
        setNotice('پیش‌نویس گردش آماده بازبینی است؛ هنوز به فهرست اضافه نشده است.');
    }

    function confirmMovement() {
        if (!pendingMovement) return;
        setRows((current) => [pendingMovement, ...current]);
        setPendingMovement(null);
        setShowForm(false);
        setReason('');
        setQuantity('1');
        setNotice('گردش نمونه پس از تأیید به فهرست محلی اضافه شد؛ موجودی واقعی تغییر نکرد.');
    }

    function cancelPendingMovement() {
        setPendingMovement(null);
        setNotice('پیش‌نویس گردش لغو شد و به فهرست اضافه نشد.');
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
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div><CardTitle>گردش موجودی نمونه</CardTitle><CardDescription>گردش‌های تأییدشده محلی؛ این فهرست دفتر موجودی واقعی نیست.</CardDescription></div>
                            <Button onClick={() => { setShowForm((value) => !value); setPendingMovement(null); }}><Plus className="ml-2 size-4" />گردش جدید</Button>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-2 sm:grid-cols-2">
                                <FilterBar query={query} onQueryChange={setQuery} status={status} onStatusChange={setStatus} />
                                <label className="text-xs text-muted-foreground">محل نگهداری
                                    <select value={warehouse} onChange={(event) => setWarehouse(event.target.value)} className="mt-1 h-9 w-full rounded-md border bg-background px-3 text-sm text-foreground">
                                        <option>همه انبارها</option>{warehouseOptions.map(option => <option key={option}>{option}</option>)}
                                    </select>
                                </label>
                            </div>
                            {showForm ? (
                                <form onSubmit={addMovement} className="space-y-4 rounded-xl border border-dashed p-4">
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="button" size="sm" variant={mode === 'انتقال' ? 'default' : 'outline'} onClick={() => { setMode('انتقال'); setPendingMovement(null); }}>انتقال بین انبارها</Button>
                                        <Button type="button" size="sm" variant={mode === 'اصلاح' ? 'default' : 'outline'} onClick={() => { setMode('اصلاح'); setPendingMovement(null); }}>اصلاح با دلیل</Button>
                                    </div>
                                    <FormSection title={mode + ' نمونه'} description="اطلاعات فقط برای پیش‌نمایش ثبت می‌شوند؛ موجودی محاسبه یا تغییر داده نمی‌شود.">
                                        <label className="space-y-1 text-sm">کالا
                                            <select value={product} onChange={(event) => setProduct(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3">
                                                <option>کالای نمونه A</option><option>کالای نمونه B</option><option>کالای نمونه C</option>
                                            </select>
                                        </label>
                                        <label className="space-y-1 text-sm">تعداد
                                            <Input type="number" min="1" step="1" value={quantity} onChange={(event) => setQuantity(event.target.value)} required />
                                        </label>
                                        {mode === 'انتقال' ? (
                                            <>
                                                <label className="space-y-1 text-sm">انبار مبدأ
                                                    <select value={sourceWarehouse} onChange={(event) => setSourceWarehouse(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3">{warehouseOptions.map(option => <option key={option}>{option}</option>)}</select>
                                                </label>
                                                <label className="space-y-1 text-sm">انبار مقصد
                                                    <select value={destinationWarehouse} onChange={(event) => setDestinationWarehouse(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3">{warehouseOptions.map(option => <option key={option}>{option}</option>)}</select>
                                                </label>
                                            </>
                                        ) : (
                                            <>
                                                <label className="space-y-1 text-sm">انبار
                                                    <select value={adjustmentWarehouse} onChange={(event) => setAdjustmentWarehouse(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3">{warehouseOptions.map(option => <option key={option}>{option}</option>)}</select>
                                                </label>
                                                <label className="space-y-1 text-sm">جهت اصلاح
                                                    <select value={adjustmentDirection} onChange={(event) => setAdjustmentDirection(event.target.value as 'افزایش' | 'کاهش')} className="h-9 w-full rounded-md border bg-background px-3"><option>افزایش</option><option>کاهش</option></select>
                                                </label>
                                            </>
                                        )}
                                        <label className="space-y-1 text-sm sm:col-span-2">دلیل
                                            <Input value={reason} onChange={(event) => setReason(event.target.value)} placeholder="مثلاً جابه‌جایی یا شمارش مجدد" required />
                                        </label>
                                    </FormSection>
                                    <div className="flex justify-end gap-2">
                                        <Button variant="outline" type="button" onClick={() => { setShowForm(false); setPendingMovement(null); }}>انصراف</Button>
                                        <Button type="submit">بازبینی گردش</Button>
                                    </div>
                                </form>
                            ) : null}
                            {pendingMovement ? (
                                <Card className="border-primary/40">
                                    <CardHeader><CardTitle>بازبینی پیش‌نویس گردش</CardTitle><CardDescription>پیش از افزودن به فهرست محلی، مشخصات را بررسی کنید.</CardDescription></CardHeader>
                                    <CardContent className="space-y-3">
                                        <SummaryPanel title={pendingMovement.id} rows={[
                                            { label: 'کالا', value: pendingMovement.product },
                                            { label: 'نوع گردش', value: pendingMovement.direction },
                                            { label: 'تعداد نمونه', value: pendingMovement.quantity },
                                            { label: 'مبدأ/مقصد یا انبار', value: pendingMovement.warehouse },
                                            { label: 'دلیل', value: pendingMovement.reason },
                                            { label: 'وضعیت', value: <StatusBadge status="پیش‌نویس" /> },
                                        ]} />
                                        <div className="flex flex-wrap justify-end gap-2">
                                            <Button variant="outline" onClick={cancelPendingMovement}>لغو پیش‌نویس</Button>
                                            <Button onClick={confirmMovement}>تأیید و افزودن گردش نمونه</Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            ) : null}
                            {state === 'error' ? <p role="alert" className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm">نمایش نمونه با خطا روبه‌رو شد. حالت عادی را انتخاب کنید.</p> : state === 'loading' ? <p role="status" className="rounded-lg bg-muted p-5 text-sm">در حال بارگذاری نمایشی…</p> : state === 'empty' ? <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">برای این حالت داده‌ای نمایش داده نمی‌شود.</p> : (
                                <DataTable rows={filtered} columns={[
                                    { key: 'id', label: 'شناسه گردش' }, { key: 'product', label: 'کالا' }, { key: 'warehouse', label: 'انبار / مسیر' },
                                    { key: 'direction', label: 'نوع' }, { key: 'quantity', label: 'تعداد' }, { key: 'reason', label: 'دلیل' },
                                    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                                ]} />
                            )}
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
