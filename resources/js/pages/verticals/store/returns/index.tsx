import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { CheckCircle2, RotateCcw, Search, Undo2, XCircle } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ReturnState = 'در انتظار بررسی' | 'تأییدشده' | 'ردشده';
type ReturnRequest = {
    id: string;
    sale: string;
    customer: string;
    item: string;
    quantity: number;
    reason: string;
    state: ReturnState;
    note: string;
    history: string[];
};
type PendingDecision = { id: string; decision: 'approve' | 'reject'; reason: string } | null;

const initialReturns: ReturnRequest[] = [
    { id: 'RTN-018', sale: 'SO-891', customer: 'مشتری نمونه A', item: 'ماگ سرامیکی', quantity: 1, reason: 'مغایرت کالا', state: 'در انتظار بررسی', note: 'بازرسی فیزیکی انجام نشده است', history: ['درخواست مرجوعی نمونه ثبت شد'] },
    { id: 'RTN-017', sale: 'SO-889', customer: 'مشتری نمونه C', item: 'دفتر یادداشت', quantity: 2, reason: 'انصراف مشتری', state: 'تأییدشده', note: 'نیازمند بررسی مالی مستقل', history: ['درخواست ثبت شد', 'مرجوعی در سناریوی نمونه تأیید شد'] },
    { id: 'RTN-016', sale: 'SO-884', customer: 'مشتری نمونه B', item: 'بطری آب', quantity: 1, reason: 'آسیب در حمل', state: 'ردشده', note: 'بدون بازپرداخت نمونه', history: ['درخواست ثبت شد', 'درخواست در سناریوی نمونه رد شد'] },
];

const filters: Array<'همه' | ReturnState> = ['همه', 'در انتظار بررسی', 'تأییدشده', 'ردشده'];

export default function StoreReturns() {
    const [returns, setReturns] = useState(initialReturns);
    const [state, setState] = useState<'همه' | ReturnState>('همه');
    const [query, setQuery] = useState('');
    const [showCreate, setShowCreate] = useState(false);
    const [sale, setSale] = useState('SO-891');
    const [customer, setCustomer] = useState('مشتری نمونه A');
    const [item, setItem] = useState('ماگ سرامیکی');
    const [quantity, setQuantity] = useState('1');
    const [reason, setReason] = useState('');
    const [nextId, setNextId] = useState(19);
    const [selectedId, setSelectedId] = useState<string | null>('RTN-018');
    const [pendingDecision, setPendingDecision] = useState<PendingDecision>(null);
    const [decisionReason, setDecisionReason] = useState('');
    const [notice, setNotice] = useState('درخواست‌ها ساختگی‌اند؛ تأیید به معنی بازپرداخت یا تغییر موجودی نیست.');

    const rows = useMemo(() => returns.filter(row =>
        (state === 'همه' || row.state === state) &&
        (!query.trim() || [row.id, row.sale, row.customer, row.item, row.reason].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [returns, query, state]);
    const selected = returns.find(row => row.id === selectedId) ?? null;

    const createReturn = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const amount = Number(quantity);
        if (!sale.trim() || !customer.trim() || !item.trim() || !reason.trim() || !Number.isInteger(amount) || amount < 1 || amount > 10000) {
            setNotice('شماره فروش، مشتری، کالا، دلیل و تعداد صحیح مثبت را وارد کنید.');
            return;
        }
        const id = 'RTN-' + String(nextId).padStart(3, '0');
        const row: ReturnRequest = {
            id,
            sale: sale.trim(),
            customer: customer.trim(),
            item: item.trim(),
            quantity: amount,
            reason: reason.trim(),
            state: 'در انتظار بررسی',
            note: 'در انتظار بررسی نمونه',
            history: ['درخواست مرجوعی نمونه ثبت شد'],
        };
        setReturns(current => [row, ...current]);
        setSelectedId(id);
        setNextId(value => value + 1);
        setReason('');
        setQuantity('1');
        setShowCreate(false);
        setState('همه');
        setQuery('');
        setNotice('درخواست نمونه ' + id + ' ایجاد شد؛ هیچ قلم یا وجهی جابه‌جا نشد.');
    };

    const prepareDecision = (decision: 'approve' | 'reject') => {
        if (!selected || selected.state !== 'در انتظار بررسی') return;
        if (decision === 'reject' && !decisionReason.trim()) {
            setNotice('برای رد درخواست نمونه، دلیل تصمیم را وارد کنید.');
            return;
        }
        setPendingDecision({ id: selected.id, decision, reason: decisionReason.trim() });
    };

    const confirmDecision = () => {
        if (!pendingDecision) return;
        const row = returns.find(item => item.id === pendingDecision.id);
        if (!row || row.state !== 'در انتظار بررسی') {
            setNotice('وضعیت درخواست تغییر کرده است؛ فهرست را دوباره بررسی کنید.');
            setPendingDecision(null);
            return;
        }
        const next: ReturnState = pendingDecision.decision === 'approve' ? 'تأییدشده' : 'ردشده';
        const note = pendingDecision.decision === 'approve'
            ? 'تأیید عملیاتی نمونه؛ مالی و موجودی جداگانه بررسی شوند'
            : 'رد نمونه؛ دلیل: ' + pendingDecision.reason;
        setReturns(current => current.map(item => item.id === row.id
            ? { ...item, state: next, note, history: [...item.history, note] }
            : item));
        setNotice(pendingDecision.decision === 'approve'
            ? 'درخواست مرجوعی فقط در پیش‌نمایش تأیید شد؛ بازپرداخت و تغییر موجودی انجام نشد.'
            : 'درخواست مرجوعی فقط در پیش‌نمایش رد شد؛ هیچ سند مالی ثبت نشد.');
        setPendingDecision(null);
        setDecisionReason('');
    };

    const resetDemo = () => {
        setReturns(initialReturns);
        setState('همه');
        setQuery('');
        setShowCreate(false);
        setSale('SO-891');
        setCustomer('مشتری نمونه A');
        setItem('ماگ سرامیکی');
        setQuantity('1');
        setReason('');
        setNextId(19);
        setSelectedId('RTN-018');
        setPendingDecision(null);
        setDecisionReason('');
        setNotice('درخواست‌های مرجوعی به داده نمونه اولیه بازگشتند.');
    };

    const counts = filters.slice(1).map(value => ({ label: value, count: returns.filter(row => row.state === value).length }));

    return (
        <>
            <Head title="مرجوعی فروش | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">مرجوعی و بررسی درخواست</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">ثبت درخواست، بررسی، تأیید یا رد دلیل‌دار</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button><Button onClick={() => setShowCreate(value => !value)}><Undo2 className="size-4" /> درخواست جدید</Button></div>
                </header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">درخواست‌ها ساختگی‌اند. تأیید عملیاتی مرجوعی به‌معنی استحقاق یا اجرای بازپرداخت، ثبت برگشت وجه، ورود به انبار یا اصلاح موجودی نیست؛ این مراحل باید جداگانه و توسط سرویس‌های مجاز انجام شوند.</div>
                <section className="grid gap-3 sm:grid-cols-3">{counts.map(item => <Card key={item.label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.label}</p><p className="mt-2 text-2xl font-bold tabular-nums">{item.count}</p><p className="text-xs text-muted-foreground">درخواست نمونه</p></CardContent></Card>)}</section>

                {showCreate ? <Card><CardHeader><CardTitle>ثبت درخواست مرجوعی نمونه</CardTitle><CardDescription>درخواست با وضعیت در انتظار بررسی ثبت می‌شود.</CardDescription></CardHeader><CardContent>
                    <form onSubmit={createReturn} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <label className="grid gap-1.5 text-sm font-medium">شماره فروش<input required value={sale} onChange={event => setSale(event.target.value)} dir="ltr" className="h-10 rounded-md border bg-background px-3 text-left font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">مشتری نمونه<input required value={customer} onChange={event => setCustomer(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">قلم<input required value={item} onChange={event => setItem(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">تعداد<input required type="number" min="1" max="10000" step="1" value={quantity} onChange={event => setQuantity(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2">دلیل درخواست<input required maxLength={240} value={reason} onChange={event => setReason(event.target.value)} placeholder="شرح دلیل مرجوعی..." className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <div className="flex flex-wrap justify-end gap-2 sm:col-span-2 xl:col-span-3"><Button type="button" variant="outline" onClick={() => setShowCreate(false)}>انصراف</Button><Button type="submit">ثبت درخواست نمونه</Button></div>
                    </form>
                </CardContent></Card> : null}

                <Card><CardHeader><CardTitle>درخواست‌های مرجوعی</CardTitle><CardDescription>جست‌وجو با کد مرجوعی، فاکتور، مشتری یا کالا</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی مرجوعی" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد، فاکتور یا کالا..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div>
                    <div className="flex flex-wrap gap-2">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                    {rows.length ? <div className="grid gap-3 lg:grid-cols-2">{rows.map(row => <button key={row.id} type="button" aria-pressed={selectedId === row.id} onClick={() => { setSelectedId(row.id); setPendingDecision(null); setDecisionReason(''); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === row.id ? 'border-primary bg-muted/30' : '')}>
                        <div className="flex flex-wrap items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{row.id}</p><p className="mt-1 font-medium">{row.customer}</p></div><Badge variant="outline">{row.state}</Badge></div>
                        <div className="mt-3 grid grid-cols-2 gap-3 text-sm"><div><p className="text-xs text-muted-foreground">فروش</p><p dir="ltr" className="mt-1 text-right">{row.sale}</p></div><div><p className="text-xs text-muted-foreground">قلم و تعداد</p><p className="mt-1">{row.item} · {row.quantity}</p></div><div className="col-span-2"><p className="text-xs text-muted-foreground">دلیل</p><p className="mt-1">{row.reason}</p></div></div>
                    </button>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">درخواستی مطابق فیلتر پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>

                {selected ? <Card><CardHeader><CardTitle>جزئیات {selected.id}</CardTitle><CardDescription>{selected.item} · {selected.quantity} عدد · {selected.state}</CardDescription></CardHeader><CardContent className="space-y-4">
                    <div className="rounded-lg bg-muted/40 p-3 text-sm"><p className="text-xs text-muted-foreground">وضعیت فرایند بعدی</p><p className="mt-1 font-medium">{selected.note}</p></div>
                    <div><h3 className="font-semibold">تاریخچه درخواست</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></div>
                    {selected.state === 'در انتظار بررسی' ? <div className="space-y-3 rounded-lg border p-3"><p className="text-sm font-medium">تصمیم بررسی نمونه</p>
                        <label className="grid gap-1 text-sm">دلیل رد (در صورت رد الزامی است)<input maxLength={240} value={decisionReason} onChange={event => setDecisionReason(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                        <div className="flex flex-wrap gap-2"><Button size="sm" onClick={() => prepareDecision('approve')}><CheckCircle2 className="size-4" /> بازبینی تأیید</Button><Button size="sm" variant="destructive" disabled={!decisionReason.trim()} onClick={() => prepareDecision('reject')}><XCircle className="size-4" /> بازبینی رد</Button></div>
                        {pendingDecision?.id === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تصمیم مرجوعی"><p className="text-sm">تصمیم «{pendingDecision.decision === 'approve' ? 'تأیید' : 'رد'}» برای این درخواست ثبت شود؟</p><p className="mt-1 text-xs text-muted-foreground">هیچ بازپرداخت یا تغییر موجودی اجرا نخواهد شد.</p><div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmDecision}>تأیید تصمیم نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingDecision(null)}>انصراف</Button></div></div> : null}
                    </div> : <p className="text-sm text-muted-foreground">این درخواست در وضعیت نهایی نمونه است و تصمیم مجدد از این صفحه انجام نمی‌شود.</p>}
                </CardContent></Card> : null}
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs text-muted-foreground">در محصول واقعی، درخواست باید به sale line و مقدار تحویل‌شده ارجاع دهد؛ ارزیابی، قرنطینه، برگشت موجودی و بازپرداخت هرکدام مجوز و audit جداگانه دارند.</p>
            </main>
        </>
    );
}
