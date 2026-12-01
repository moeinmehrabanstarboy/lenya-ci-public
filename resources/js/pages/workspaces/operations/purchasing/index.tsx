import { Head } from '@inertiajs/react';
import { ClipboardList, PackageCheck, Plus, RotateCcw } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    ConfirmDialog, DataTable, DetailPanel, FilterBar, FormSection, MetricCard, OperationsShell,
    SamplePageNote, StatusBadge, SummaryPanel, Timeline, matchesSampleStatus, sampleAmount, samplePurchases,
} from '@/components/workspaces/operations/operations-kit';

type Purchase = { id: string; supplier: string; date: string; items: number; total: number; status: string; received?: string; returnReason?: string };

export default function PurchasingPage() {
    const [rows, setRows] = useState<Purchase[]>(samplePurchases);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('همه');
    const [selected, setSelected] = useState<Purchase | null>(null);
    const [showForm, setShowForm] = useState(false);
    const [supplier, setSupplier] = useState('تأمین‌کننده آریا');
    const [items, setItems] = useState('2');
    const [total, setTotal] = useState('500');
    const [notice, setNotice] = useState('');
    const [pendingAction, setPendingAction] = useState<'receive-full' | 'receive-partial' | 'return' | null>(null);
    const [returnReason, setReturnReason] = useState('');
    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.supplier, row.date].join(' ')), [rows, query, status]);

    function createDraft(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const count = Number(items); const amount = Number(total);
        if (!Number.isInteger(count) || count < 1 || !Number.isFinite(amount) || amount < 0) { setNotice('تعداد و مبلغ نمونه را بررسی کنید.'); return; }
        const row: Purchase = { id: 'PO-NEW-' + (rows.length + 1), supplier, date: 'همین لحظه', items: count, total: amount, status: 'پیش‌نویس' };
        setRows((current) => [row, ...current]); setSelected(row); setShowForm(false); setNotice('پیش‌نویس خرید فقط به‌صورت محلی ایجاد شد.');
    }

    function updateOrder(order: Purchase, statusValue: string, field?: 'received' | 'returnReason', value?: string) {
        const next = { ...order, status: statusValue, ...(field ? { [field]: value } : {}) };
        setRows((current) => current.map((row) => row.id === order.id ? next : row)); setSelected(next);
    }
    function confirmPendingAction() {
        if (!selected || !pendingAction) return;
        if (pendingAction === 'return') {
            if (!returnReason.trim()) {
                setNotice('برای مرجوعی نمونه، دلیل را وارد کنید.');
                return;
            }
            updateOrder(selected, 'مرجوعی نمونه', 'returnReason', returnReason.trim());
            setNotice('مرجوعی فقط به‌صورت نمونه ثبت شد؛ سفارش اصلی و موجودی واقعی تغییر نکردند.');
            setReturnReason('');
        } else if (pendingAction === 'receive-full') {
            updateOrder(selected, 'تکمیل‌شده', 'received', 'دریافت کامل نمایشی');
            setNotice('دریافت کامل فقط پس از تأیید و در داده محلی ثبت شد.');
        } else {
            updateOrder(selected, 'در حال دریافت', 'received', 'دریافت جزئی نمایشی');
            setNotice('دریافت جزئی فقط پس از تأیید و در داده محلی ثبت شد.');
        }
        setPendingAction(null);
    }

    return (
        <>
            <Head title="خرید و دریافت" />
            <OperationsShell active="purchasing" title="خرید و دریافت کالا" description="چرخه نمونه از پیش‌نویس سفارش خرید تا دریافت کامل یا جزئی و مرجوعی به تأمین‌کننده.">
                <section className="grid gap-3 sm:grid-cols-3">
                    <MetricCard title="سفارش‌های نمونه" value={rows.length} hint="همه وضعیت‌ها" icon={<ClipboardList className="size-5" />} />
                    <MetricCard title="در انتظار دریافت" value={rows.filter((row) => row.status === 'در حال دریافت').length} hint="نیازمند دریافت نمونه" icon={<PackageCheck className="size-5" />} />
                    <MetricCard title="پیش‌نویس‌ها" value={rows.filter((row) => row.status === 'پیش‌نویس').length} hint="بدون ثبت واقعی" icon={<ClipboardList className="size-5" />} />
                </section>
                <Card>
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><CardTitle>سفارش‌های خرید</CardTitle><CardDescription>برای دریافت یا مرجوعی، سفارش را باز کنید.</CardDescription></div><Button onClick={() => setShowForm((value) => !value)}><Plus className="ml-2 size-4" />پیش‌نویس جدید</Button></CardHeader>
                    <CardContent className="space-y-4">
                        <FilterBar query={query} onQueryChange={setQuery} status={status} onStatusChange={setStatus} placeholder="شناسه یا تأمین‌کننده..." />
                        {notice ? <p role="status" className="rounded-lg bg-muted px-3 py-2 text-sm">{notice}</p> : null}
                        {showForm ? <form onSubmit={createDraft} className="space-y-4 rounded-xl border border-dashed p-4">
                            <FormSection title="پیش‌نویس سفارش خرید" description="مقادیر صرفاً برای پیش‌نمایش و با واحد نامشخص هستند.">
                                <label className="space-y-1 text-sm">تأمین‌کننده<select value={supplier} onChange={(event) => setSupplier(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3"><option>تأمین‌کننده آریا</option><option>پخش پارس</option></select></label>
                                <label className="space-y-1 text-sm">تعداد اقلام<Input type="number" min="1" value={items} onChange={(event) => setItems(event.target.value)} /></label>
                                <label className="space-y-1 text-sm">جمع نمونه (واحد نامشخص)<Input type="number" min="0" value={total} onChange={(event) => setTotal(event.target.value)} /></label>
                            </FormSection>
                            <div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">ایجاد پیش‌نویس محلی</Button></div>
                        </form> : null}
                        <DataTable rows={filtered} onSelect={setSelected} selectedId={selected?.id} columns={[
                            { key: 'id', label: 'شماره سفارش' }, { key: 'supplier', label: 'تأمین‌کننده' }, { key: 'date', label: 'تاریخ نمونه' },
                            { key: 'items', label: 'اقلام' }, { key: 'total', label: 'جمع نمونه', render: (row) => sampleAmount(Number(row.total)) },
                            { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                        ]} />
                    </CardContent>
                </Card>
                <DetailPanel title="جزئیات سفارش خرید" open={Boolean(selected)} onClose={() => setSelected(null)}>
                    {selected ? <div className="grid gap-5 lg:grid-cols-2">
                        <div className="space-y-3"><SummaryPanel title={selected.id} rows={[{ label: 'تأمین‌کننده', value: selected.supplier }, { label: 'تعداد اقلام', value: selected.items }, { label: 'جمع نمونه', value: sampleAmount(selected.total) }, { label: 'وضعیت', value: <StatusBadge status={selected.status} /> }, { label: 'دریافت نمونه', value: selected.received ?? 'هنوز ثبت نشده' }]} />
                            <div className="flex flex-wrap gap-2">
                                {!['تکمیل‌شده', 'لغوشده', 'مرجوعی نمونه'].includes(selected.status) ? <>
                                    <Button size="sm" onClick={() => setPendingAction('receive-full')}>دریافت کامل</Button>
                                    <Button size="sm" variant="outline" onClick={() => setPendingAction('receive-partial')}>دریافت جزئی</Button>
                                </> : null}
                                {['در حال دریافت', 'تکمیل‌شده'].includes(selected.status) ? <Button size="sm" variant="destructive" onClick={() => setPendingAction('return')}><RotateCcw className="ml-1 size-4" />مرجوعی نمونه</Button> : null}
                            </div>
                            {pendingAction === 'return' ? <div className="space-y-2 rounded-lg border border-dashed p-3">
                                <label className="block space-y-1 text-sm">دلیل مرجوعی نمونه<Input value={returnReason} onChange={(event) => setReturnReason(event.target.value)} maxLength={240} placeholder="شرح دلیل مرجوعی..." /></label>
                                <div className="flex flex-wrap justify-end gap-2"><Button size="sm" variant="outline" onClick={() => { setPendingAction(null); setReturnReason(''); }}>انصراف</Button><Button size="sm" variant="destructive" disabled={!returnReason.trim()} onClick={confirmPendingAction}>تأیید مرجوعی نمونه</Button></div>
                            </div> : null}
                            <ConfirmDialog
                                open={pendingAction === 'receive-full' || pendingAction === 'receive-partial'}
                                title={pendingAction === 'receive-full' ? 'تأیید دریافت کامل' : 'تأیید دریافت جزئی'}
                                description={pendingAction === 'receive-full' ? 'وضعیت سفارش نمونه به تکمیل‌شده تغییر کند؟ هیچ موجودی واقعی ثبت نمی‌شود.' : 'سفارش نمونه در وضعیت دریافت جزئی قرار گیرد؟ مقدارها فقط در این پیش‌نمایش هستند.'}
                                confirmLabel="تأیید عملیات نمونه"
                                onConfirm={confirmPendingAction}
                                onCancel={() => setPendingAction(null)}
                            />
                        </div>
                        <div><h4 className="mb-3 text-sm font-semibold">رویدادهای سفارش</h4><Timeline items={[{ title: 'ایجاد سفارش', detail: 'پیش‌نویس ساختگی', time: selected.date }, { title: 'وضعیت فعلی', detail: selected.received ?? selected.returnReason ?? selected.status, time: 'همین صفحه' }]} /></div>
                    </div> : null}
                </DetailPanel>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
PurchasingPage.layout = { breadcrumbs: [{ title: 'خرید' }] };
