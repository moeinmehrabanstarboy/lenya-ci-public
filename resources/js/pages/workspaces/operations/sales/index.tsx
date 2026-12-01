import { Head } from '@inertiajs/react';
import { History, RotateCcw, ShoppingBag, Truck } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    ConfirmDialog, DataTable, DetailPanel, FilterBar, FormSection, MetricCard, OperationsShell,
    SamplePageNote, StatusBadge, SummaryPanel, Timeline, matchesSampleStatus, sampleAmount, sampleSales,
} from '@/components/workspaces/operations/operations-kit';

type Sale = { id: string; customer: string; date: string; items: number; total: number; status: string; delivery?: string; returnReason?: string };

export default function SalesPage() {
    const [rows, setRows] = useState<Sale[]>(sampleSales);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('همه');
    const [selected, setSelected] = useState<Sale | null>(null);
    const [reason, setReason] = useState('');
    const [showReturn, setShowReturn] = useState(false);
    const [pendingAction, setPendingAction] = useState<'deliver' | 'return' | null>(null);
    const [notice, setNotice] = useState('');
    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.customer, row.date].join(' ')), [rows, query, status]);

    function updateSale(sale: Sale, patch: Partial<Sale>) {
        const next = { ...sale, ...patch };
        setRows((current) => current.map((row) => row.id === sale.id ? next : row)); setSelected(next);
    }
    function addReturn(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selected || selected.status !== 'تکمیل‌شده' || !reason.trim()) {
            setNotice('برای مرجوعی نمونه، فروش تکمیل‌شده و دلیل معتبر لازم است.');
            return;
        }
        setShowReturn(false);
        setPendingAction('return');
        setNotice('مرجوعی برای بازبینی آماده شد؛ تا تأیید شما تغییری اعمال نمی‌شود.');
    }

    function confirmPendingAction() {
        if (!selected || !pendingAction) return;
        if (pendingAction === 'deliver') {
            if (selected.status !== 'ثبت‌شده') {
                setNotice('فقط سفارش نمونه ثبت‌شده قابل تکمیل تحویل است.');
                setPendingAction(null);
                return;
            }
            updateSale(selected, { status: 'تکمیل‌شده', delivery: 'تحویل‌شده · نمایشی' });
            setNotice('تحویل نمونه تأیید شد؛ هیچ پیام، پرداخت یا تغییر موجودی واقعی رخ نداد.');
        } else {
            if (selected.status !== 'تکمیل‌شده' || !reason.trim()) {
                setNotice('فروش باید تکمیل‌شده باشد و دلیل مرجوعی وارد شود.');
                return;
            }
            updateSale(selected, { status: 'مرجوعی نمونه', returnReason: reason.trim() });
            setReason('');
            setNotice('علت مرجوعی فقط در جزئیات نمونه ثبت شد؛ هیچ برگشت وجه یا موجودی واقعی انجام نشد.');
        }
        setPendingAction(null);
    }

    return (
        <>
            <Head title="فروش و سفارش‌ها" />
            <OperationsShell active="sales" title="فروش و سفارش‌ها" description="فهرست فروش، وضعیت سفارش و تحویل، جزئیات اقلام و نمایش علت مرجوعی در داده‌های ساختگی.">
                <section className="grid gap-3 sm:grid-cols-3">
                    <MetricCard title="فروش‌های نمونه" value={rows.length} hint="همه وضعیت‌ها" icon={<ShoppingBag className="size-5" />} />
                    <MetricCard title="در انتظار تحویل" value={rows.filter((row) => row.status === 'ثبت‌شده').length} hint="سفارش‌های نمونه" icon={<Truck className="size-5" />} />
                    <MetricCard title="مرجوعی نمونه" value={rows.filter((row) => row.status === 'مرجوعی نمونه').length} hint="بدون ثبت بازپرداخت واقعی" icon={<RotateCcw className="size-5" />} />
                </section>
                <Card>
                    <CardHeader><CardTitle>فهرست فروش‌ها</CardTitle><CardDescription>انتخاب ردیف، مرور سوابق مشتری و تغییر وضعیت محلی.</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        <FilterBar query={query} onQueryChange={setQuery} status={status} onStatusChange={setStatus} placeholder="شماره سفارش یا مشتری..." />
                        {notice ? <p role="status" className="rounded-lg bg-muted px-3 py-2 text-sm">{notice}</p> : null}
                        <DataTable rows={filtered} onSelect={setSelected} selectedId={selected?.id} columns={[
                            { key: 'id', label: 'شماره سفارش' }, { key: 'customer', label: 'مشتری' }, { key: 'date', label: 'زمان نمونه' },
                            { key: 'items', label: 'اقلام' }, { key: 'total', label: 'جمع نمونه', render: (row) => sampleAmount(Number(row.total)) },
                            { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                        ]} />
                    </CardContent>
                </Card>
                <DetailPanel title="جزئیات فروش" open={Boolean(selected)} onClose={() => setSelected(null)}>
                    {selected ? <div className="grid gap-5 xl:grid-cols-3">
                        <div className="xl:col-span-2 space-y-4">
                            <SummaryPanel title={selected.id} rows={[{ label: 'مشتری', value: selected.customer }, { label: 'زمان', value: selected.date }, { label: 'تعداد اقلام', value: selected.items }, { label: 'تخفیف نمونه', value: '۵۰ واحد نمونه' }, { label: 'جمع سفارش', value: sampleAmount(selected.total) }, { label: 'وضعیت', value: <StatusBadge status={selected.status} /> }, { label: 'تحویل', value: selected.delivery ?? 'در انتظار نمونه' }, { label: 'علت مرجوعی', value: selected.returnReason ?? '—' }]} />
                            <div className="flex flex-wrap gap-2">
                                {selected.status === 'ثبت‌شده' ? <Button size="sm" onClick={() => setPendingAction('deliver')}>تکمیل تحویل نمونه</Button> : null}
                                {selected.status === 'تکمیل‌شده' ? <Button size="sm" variant="outline" onClick={() => setShowReturn((value) => !value)}>ثبت علت مرجوعی</Button> : null}
                                {selected.status === 'مرجوعی نمونه' ? <span className="self-center text-xs text-muted-foreground">مرجوعی نمونه ثبت شده است.</span> : null}
                                {selected.status === 'لغوشده' ? <span className="self-center text-xs text-muted-foreground">سفارش لغوشده قابل تحویل یا مرجوعی نیست.</span> : null}
                            </div>
                            <ConfirmDialog
                                open={pendingAction === 'deliver'}
                                title="تأیید تکمیل تحویل"
                                description="وضعیت سفارش نمونه به تکمیل‌شده تغییر کند؟ این عملیات فقط محلی است."
                                confirmLabel="تأیید تحویل نمونه"
                                onConfirm={confirmPendingAction}
                                onCancel={() => setPendingAction(null)}
                            />
                            <ConfirmDialog
                                open={pendingAction === 'return'}
                                title="تأیید علت مرجوعی"
                                description={'علت ثبت‌شده در پیش‌نمایش ذخیره شود؟ دلیل: ' + reason}
                                confirmLabel="تأیید مرجوعی نمونه"
                                onConfirm={confirmPendingAction}
                                onCancel={() => { setPendingAction(null); setReason(''); }}
                            />
                            {showReturn ? <form onSubmit={addReturn} className="space-y-3 rounded-xl border border-dashed p-4"><FormSection title="علت مرجوعی" description="این اقدام صرفاً وضعیت نمونه را تغییر می‌دهد."><label className="space-y-1 text-sm sm:col-span-2">شرح علت<Input value={reason} onChange={(event) => setReason(event.target.value)} required placeholder="مثلاً کالای اشتباه در نمونه" /></label></FormSection><div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowReturn(false)}>انصراف</Button><Button type="submit">ثبت علت محلی</Button></div></form> : null}
                        </div>
                        <div><h4 className="mb-3 flex items-center gap-2 text-sm font-semibold"><History className="size-4" />تاریخچه مشتری</h4><Timeline items={[{ title: 'سفارش قبلی', detail: 'SO-5102 · تکمیل‌شده', time: 'دیروز' }, { title: 'تعامل نمونه', detail: 'بازدید از فهرست کالاها', time: '۳ روز قبل' }, { title: 'سفارش جاری', detail: selected.id, time: selected.date }]} /></div>
                    </div> : null}
                </DetailPanel>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
SalesPage.layout = { breadcrumbs: [{ title: 'فروش' }] };
