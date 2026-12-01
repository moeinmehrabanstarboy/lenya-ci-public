import { Head } from '@inertiajs/react';
import { Calculator, ClipboardCheck, Wallet } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    ConfirmDialog, DataTable, DetailPanel, FormSection, MetricCard, OperationsShell, SamplePageNote,
    StatusBadge, SummaryPanel, Timeline, sampleAmount, sampleShifts,
} from '@/components/workspaces/operations/operations-kit';

type Shift = { id: string; operator: string; opened: string; opening: number; incoming: number; outgoing: number; status: string; counted?: number; variance?: number };
type PendingCashAction = { type: 'open'; opening: number } | { type: 'movement'; shiftId: string; amount: number; movementType: 'ورود نقدی' | 'خروج نقدی' } | { type: 'close'; shiftId: string; counted: number } | null;

export default function CashRegisterPage() {
    const [rows, setRows] = useState<Shift[]>(sampleShifts);
    const [selected, setSelected] = useState<Shift | null>(sampleShifts[0]);
    const [showOpen, setShowOpen] = useState(false);
    const [showMovement, setShowMovement] = useState(false);
    const [opening, setOpening] = useState('500');
    const [amount, setAmount] = useState('50');
    const [movementType, setMovementType] = useState<'ورود نقدی' | 'خروج نقدی'>('ورود نقدی');
    const [counted, setCounted] = useState('740');
    const [notice, setNotice] = useState('');
    const [pendingAction, setPendingAction] = useState<PendingCashAction>(null);
    const openShifts = rows.filter((row) => row.status === 'باز');
    const expected = selected ? selected.opening + selected.incoming - selected.outgoing : 0;
    const variance = selected?.counted === undefined ? null : selected.counted - expected;

    function updateShift(shift: Shift, patch: Partial<Shift>) {
        const next = { ...shift, ...patch };
        setRows((current) => current.map((row) => row.id === shift.id ? next : row));
        setSelected(next);
    }
    function openShift(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const value = Number(opening);
        if (!Number.isFinite(value) || value < 0) { setNotice('وجه ابتدای شیفت نمونه معتبر نیست.'); return; }
        setPendingAction({ type: 'open', opening: value });
    }
    function addMovement(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selected || selected.status !== 'باز') { setNotice('برای گردش نمونه، یک شیفت باز انتخاب کنید.'); return; }
        const value = Number(amount);
        if (!Number.isFinite(value) || value <= 0) { setNotice('مبلغ نمونه باید بیشتر از صفر باشد.'); return; }
        setPendingAction({ type: 'movement', shiftId: selected.id, amount: value, movementType });
    }
    function closeShift(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selected || selected.status !== 'باز') { setNotice('فقط شیفت باز در این نمونه قابل بستن است.'); return; }
        const value = Number(counted);
        if (!Number.isFinite(value) || value < 0) { setNotice('وجه شمارش‌شده نمونه معتبر نیست.'); return; }
        setPendingAction({ type: 'close', shiftId: selected.id, counted: value });
    }

    function confirmPendingAction() {
        if (!pendingAction) return;
        if (pendingAction.type === 'open') {
            const row: Shift = { id: 'SH-NEW-' + (rows.length + 1), operator: 'کاربر نمونه', opened: 'همین لحظه', opening: pendingAction.opening, incoming: 0, outgoing: 0, status: 'باز' };
            setRows((current) => [row, ...current]);
            setSelected(row);
            setShowOpen(false);
            setNotice('شیفت نمونه پس از تأیید باز شد؛ صندوق واقعی تغییری نکرد.');
        } else {
            const current = rows.find((row) => row.id === pendingAction.shiftId);
            if (!current || current.status !== 'باز') {
                setNotice('شیفت در این فاصله تغییر کرده است؛ فهرست را دوباره بررسی کنید.');
                setPendingAction(null);
                return;
            }
            if (pendingAction.type === 'movement') {
                updateShift(current, pendingAction.movementType === 'ورود نقدی'
                    ? { incoming: current.incoming + pendingAction.amount }
                    : { outgoing: current.outgoing + pendingAction.amount });
                setShowMovement(false);
                setNotice('گردش نقدی نمونه پس از تأیید به محاسبه محلی افزوده شد.');
            } else {
                const expectedNow = current.opening + current.incoming - current.outgoing;
                const delta = pendingAction.counted - expectedNow;
                updateShift(current, { status: 'بسته', counted: pendingAction.counted, variance: delta });
                setNotice(delta === 0 ? 'تطبیق نمونه بدون اختلاف است.' : delta > 0 ? 'در نمونه، اضافه صندوق محاسبه شد.' : 'در نمونه، کسری صندوق محاسبه شد.');
            }
        }
        setPendingAction(null);
    }

    return (
        <>
            <Head title="صندوق و شیفت‌ها" />
            <OperationsShell active="cash-register" title="صندوق و مدیریت شیفت" description="افتتاح، گردش نقدی نمونه، بستن شیفت و مقایسه وجه مورد انتظار با شمارش‌شده؛ بدون وجه واقعی.">
                <section className="grid gap-3 sm:grid-cols-3">
                    <MetricCard title="شیفت‌های باز" value={openShifts.length} hint="نمونه" icon={<Wallet className="size-5" />} />
                    <MetricCard title="شیفت‌های بسته" value={rows.filter((row) => row.status === 'بسته').length} hint="گزارش‌های محلی" icon={<ClipboardCheck className="size-5" />} />
                    <MetricCard title="وجه مورد انتظار" value={selected ? sampleAmount(expected) : '—'} hint="محاسبه بر اساس گردش نمونه" icon={<Calculator className="size-5" />} />
                </section>
                <section className="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(320px,0.8fr)]">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div><CardTitle>فهرست شیفت‌ها</CardTitle><CardDescription>برای مشاهده تطبیق و گزارش، یک شیفت را انتخاب کنید.</CardDescription></div>
                            <Button onClick={() => setShowOpen((value) => !value)}>افتتاح شیفت نمایشی</Button>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {notice ? <p role="status" className="rounded-lg bg-muted px-3 py-2 text-sm">{notice}</p> : null}
                            {showOpen ? <form onSubmit={openShift} className="space-y-3 rounded-xl border border-dashed p-4">
                                <FormSection title="افتتاح شیفت" description="مبلغ صرفاً داده ساختگی است.">
                                    <label className="space-y-1 text-sm">وجه ابتدای شیفت (واحد نامشخص)<Input type="number" min="0" value={opening} onChange={(event) => setOpening(event.target.value)} /></label>
                                </FormSection>
                                <div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowOpen(false)}>انصراف</Button><Button type="submit">افتتاح محلی</Button></div>
                            </form> : null}
                            <DataTable rows={rows} onSelect={setSelected} selectedId={selected?.id} columns={[
                                { key: 'id', label: 'شناسه شیفت' }, { key: 'operator', label: 'اپراتور نمونه' }, { key: 'opened', label: 'شروع' },
                                { key: 'opening', label: 'وجه ابتدای شیفت', render: (row) => sampleAmount(Number(row.opening)) },
                                { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                            ]} />
                        </CardContent>
                    </Card>
                    <div className="space-y-4">
                        {selected ? <DetailPanel title={`گزارش شیفت ${selected.id}`} open={true} onClose={() => setSelected(null)}>
                            <div className="space-y-4">
                                <SummaryPanel title="گردش و تطبیق نمونه" rows={[
                                    { label: 'وجه ابتدای شیفت', value: sampleAmount(selected.opening) },
                                    { label: 'ورودی نقدی', value: sampleAmount(selected.incoming) },
                                    { label: 'خروجی نقدی', value: sampleAmount(selected.outgoing) },
                                    { label: 'وجه مورد انتظار', value: sampleAmount(expected) },
                                    { label: 'وجه شمارش‌شده', value: selected.counted === undefined ? 'هنوز شمارش نشده' : sampleAmount(selected.counted) },
                                    { label: 'اختلاف صندوق', value: variance === null ? '—' : (variance > 0 ? 'اضافه ' : variance < 0 ? 'کسری ' : '') + sampleAmount(Math.abs(variance)) },
                                    { label: 'وضعیت', value: <StatusBadge status={selected.status} /> },
                                ]} />
                                {selected.status === 'باز' ? <div className="space-y-3">
                                    <Button className="w-full" variant="outline" onClick={() => setShowMovement((value) => !value)}>ثبت ورود / خروج نقدی نمونه</Button>
                                    {showMovement ? <form onSubmit={addMovement} className="space-y-3 rounded-xl border p-3">
                                        <FormSection title="گردش نقدی"><label className="space-y-1 text-sm">نوع<select value={movementType} onChange={(event) => setMovementType(event.target.value as 'ورود نقدی' | 'خروج نقدی')} className="h-9 w-full rounded-md border bg-background px-3"><option>ورود نقدی</option><option>خروج نقدی</option></select></label><label className="space-y-1 text-sm">مبلغ نمونه<Input type="number" min="1" value={amount} onChange={(event) => setAmount(event.target.value)} /></label></FormSection>
                                        <Button type="submit" className="w-full">افزودن گردش محلی</Button>
                                    </form> : null}
                                    <form onSubmit={closeShift} className="space-y-3 rounded-xl border p-3">
                                        <FormSection title="بستن شیفت"><label className="space-y-1 text-sm sm:col-span-2">وجه شمارش‌شده (واحد نامشخص)<Input type="number" min="0" value={counted} onChange={(event) => setCounted(event.target.value)} /></label></FormSection>
                                        <Button type="submit" className="w-full">محاسبه و بستن نمونه</Button>
                                    </form>
                                </div> : <p className="rounded-lg bg-muted p-3 text-sm">شیفت بسته شده است. گزارش نهایی فقط برای مشاهده در همین نمونه نگهداری می‌شود.</p>}
                            </div>
                        </DetailPanel> : <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">یک شیفت را از فهرست انتخاب کنید.</p>}
                        <Card><CardHeader><CardTitle>رویدادهای شیفت</CardTitle></CardHeader><CardContent><Timeline items={[
                            { title: 'افتتاح شیفت نمونه', detail: 'وجه ابتدای شیفت ثبت نمایشی شد', time: selected?.opened ?? '—' },
                            { title: 'گردش نقدی', detail: 'ورودی و خروجی نمونه برای محاسبه', time: 'در جریان' },
                            { title: 'تطبیق و بستن', detail: selected?.status === 'بسته' ? 'گزارش شمارش ذخیره محلی شد' : 'منتظر شمارش نمونه', time: selected?.counted === undefined ? '—' : sampleAmount(selected.counted) },
                        ]} /></CardContent></Card>
                    </div>
                </section>
                <ConfirmDialog
                    open={Boolean(pendingAction)}
                    title={pendingAction?.type === 'open' ? 'تأیید افتتاح شیفت' : pendingAction?.type === 'movement' ? 'تأیید گردش نقدی نمونه' : 'تأیید بستن شیفت'}
                    description={pendingAction?.type === 'open'
                        ? 'شیفت با وجه ابتدای نمونه ' + sampleAmount(pendingAction.opening) + ' به‌صورت محلی ایجاد شود؟'
                        : pendingAction?.type === 'movement'
                            ? '«' + pendingAction.movementType + '» به مبلغ ' + sampleAmount(pendingAction.amount) + ' به شیفت نمونه افزوده شود؟'
                            : pendingAction
                                ? 'شیفت نمونه با وجه شمارش‌شده ' + sampleAmount(pendingAction.counted) + ' بسته و اختلاف نمایشی محاسبه شود؟'
                                : ''}
                    confirmLabel="تأیید عملیات نمونه"
                    onConfirm={confirmPendingAction}
                    onCancel={() => setPendingAction(null)}
                />
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
CashRegisterPage.layout = { breadcrumbs: [{ title: 'صندوق و شیفت' }] };
