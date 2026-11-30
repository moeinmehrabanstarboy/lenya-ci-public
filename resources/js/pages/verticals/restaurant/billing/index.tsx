import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ReceiptText, Search, Split, Users, RotateCcw } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type BillLine = { id: string; name: string; quantity: number; group: string };
type Bill = { id: string; table: string; opened: string; state: 'در حال سرویس' | 'در انتظار تسویه'; lines: BillLine[]; history: string[] };
type PendingSplit = { billId: string; lineId: string; group: string } | null;

const initialBills: Bill[] = [
    { id: 'B-041', table: 'میز ۴', opened: '۱۲:۱۰', state: 'در انتظار تسویه', lines: [{ id: 'l-1', name: 'لاته', quantity: 2, group: 'مهمان ۱' }, { id: 'l-2', name: 'چیزکیک', quantity: 1, group: 'مهمان ۱' }], history: ['صورتحساب نمونه باز شد'] },
    { id: 'B-040', table: 'میز ۲', opened: '۱۱:۴۵', state: 'در حال سرویس', lines: [{ id: 'l-3', name: 'اسپرسو', quantity: 1, group: 'مهمان ۱' }, { id: 'l-4', name: 'کروسان', quantity: 2, group: 'مهمان ۱' }], history: ['صورتحساب نمونه باز شد'] },
    { id: 'B-039', table: 'میز ۷', opened: '۱۱:۲۰', state: 'در انتظار تسویه', lines: [{ id: 'l-5', name: 'سالاد', quantity: 1, group: 'مهمان ۱' }, { id: 'l-6', name: 'پاستا', quantity: 1, group: 'مهمان ۱' }], history: ['صورتحساب نمونه باز شد'] },
];

const filters = ['همه', 'در حال سرویس', 'در انتظار تسویه'] as const;

export default function RestaurantBilling() {
    const [bills, setBills] = useState(initialBills);
    const [state, setState] = useState<typeof filters[number]>('همه');
    const [query, setQuery] = useState('');
    const [selectedId, setSelectedId] = useState<string | null>('B-041');
    const [splitLineId, setSplitLineId] = useState('');
    const [splitGroup, setSplitGroup] = useState('مهمان ۲');
    const [pendingSplit, setPendingSplit] = useState<PendingSplit>(null);
    const [notice, setNotice] = useState('صورتحساب‌ها و تفکیک‌ها نمونه‌اند؛ هیچ مبلغ یا پرداخت واقعی ثبت نمی‌شود.');

    const rows = useMemo(() => bills.filter(bill =>
        (state === 'همه' || bill.state === state) &&
        (!query.trim() || [bill.id, bill.table, ...bill.lines.map(line => line.name)].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [bills, query, state]);
    const selected = bills.find(bill => bill.id === selectedId) ?? null;

    const prepareSplit = () => {
        if (!selected || !splitLineId || !splitGroup.trim()) {
            setNotice('قلم و گروه مهمان مقصد را انتخاب کنید.');
            return;
        }
        const line = selected.lines.find(item => item.id === splitLineId);
        if (!line || line.quantity < 1 || line.group === splitGroup.trim()) {
            setNotice('قلم انتخاب‌شده یا گروه مقصد معتبر نیست.');
            return;
        }
        setPendingSplit({ billId: selected.id, lineId: splitLineId, group: splitGroup.trim() });
    };

    const confirmSplit = () => {
        if (!pendingSplit) return;
        const bill = bills.find(item => item.id === pendingSplit.billId);
        const line = bill?.lines.find(item => item.id === pendingSplit.lineId);
        if (!bill || !line || line.group === pendingSplit.group) {
            setNotice('صورتحساب برای تفکیک معتبر نیست؛ دوباره بررسی کنید.');
            setPendingSplit(null);
            return;
        }
        setBills(current => current.map(item => item.id === bill.id
            ? {
                ...item,
                lines: item.lines.map(row => row.id === line.id ? { ...row, group: pendingSplit.group } : row),
                history: [...item.history, 'قلم «' + line.name + '» به گروه ' + pendingSplit.group + ' منتقل شد'],
            }
            : item));
        setPendingSplit(null);
        setNotice('قلم فقط در گروه‌بندی نمونه جابه‌جا شد؛ جمع، بدهی یا پرداخت محاسبه و ثبت نشد.');
    };

    const resetDemo = () => {
        setBills(initialBills);
        setState('همه');
        setQuery('');
        setSelectedId('B-041');
        setSplitLineId('');
        setSplitGroup('مهمان ۲');
        setPendingSplit(null);
        setNotice('صورتحساب‌ها به داده نمونه اولیه بازگشتند.');
    };

    const groupNames = selected ? [...new Set(selected.lines.map(line => line.group))] : [];

    return (
        <>
            <Head title="صورتحساب رستوران | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">صورتحساب و تفکیک اقلام</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مرور صورتحساب میزها و تقسیم اقلام بین گروه‌های مهمان</p></div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button>
                </header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">مبالغ، سفارش‌ها و وضعیت‌ها ساختگی‌اند. تفکیک فقط گروه اقلام را در همین صفحه عوض می‌کند؛ هیچ قیمت، مالیات، انعام، تسویه یا پرداختی ساخته نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-3">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">صورتحساب باز</p><p className="mt-2 text-2xl font-bold">{bills.length}</p><p className="text-xs text-muted-foreground">رکورد نمونه</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">در انتظار تسویه</p><p className="mt-2 text-2xl font-bold">{bills.filter(bill => bill.state === 'در انتظار تسویه').length}</p><p className="text-xs text-muted-foreground">وضعیت نمونه</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">تفکیک پرداخت</p><p className="mt-2 text-xl font-bold">غیرفعال</p><p className="text-xs text-muted-foreground">هیچ پرداختی انجام نمی‌شود</p></CardContent></Card>
                </section>

                <Card><CardHeader><CardTitle>صورتحساب‌های باز</CardTitle><CardDescription>جست‌وجو با کد، شماره میز یا قلم‌ها</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی صورتحساب" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد صورتحساب یا میز..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div>
                    <div className="flex flex-wrap gap-2">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                    {rows.length ? <div className="grid gap-3 md:grid-cols-2">{rows.map(bill => <button key={bill.id} type="button" aria-pressed={selectedId === bill.id} onClick={() => { setSelectedId(bill.id); setPendingSplit(null); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === bill.id ? 'border-primary bg-muted/30' : '')}>
                        <div className="flex items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{bill.id}</p><p className="mt-1 font-medium">{bill.table}</p></div><Badge variant="outline">{bill.state}</Badge></div>
                        <div className="mt-3 space-y-1 text-sm text-muted-foreground">{bill.lines.map(line => <p key={line.id}>{line.name} × {line.quantity} · {line.group}</p>)}</div>
                        <p className="mt-3 text-xs text-muted-foreground">بازشده: {bill.opened} · {bill.lines.length} ردیف</p>
                    </button>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">صورتحسابی پیدا نشد.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>

                {selected ? <Card><CardHeader><CardTitle>جزئیات {selected.id} · {selected.table}</CardTitle><CardDescription>اقلام و گروه‌های مهمان در صورتحساب نمونه</CardDescription></CardHeader><CardContent className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {groupNames.map(group => <div key={group} className="rounded-lg border p-3"><div className="flex items-center gap-2"><Users className="size-4 text-muted-foreground" /><p className="font-medium">{group}</p></div><ul className="mt-2 space-y-1 text-sm text-muted-foreground">{selected.lines.filter(line => line.group === group).map(line => <li key={line.id}>{line.name} × {line.quantity}</li>)}</ul></div>)}
                    </div>
                    <section className="space-y-3 rounded-lg border p-4">
                        <div><h3 className="font-semibold">تفکیک قلم بین مهمانان</h3><p className="mt-1 text-xs text-muted-foreground">یک ردیف کامل به گروه مهمان دیگری منتقل می‌شود؛ تعداد و مبلغ تقسیم نمی‌شوند.</p></div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm font-medium">قلم
                                <select value={splitLineId} onChange={event => setSplitLineId(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal"><option value="">انتخاب قلم</option>{selected.lines.map(line => <option key={line.id} value={line.id}>{line.name} × {line.quantity} · {line.group}</option>)}</select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">گروه مقصد
                                <input maxLength={50} value={splitGroup} onChange={event => setSplitGroup(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                        </div>
                        <Button size="sm" variant="outline" disabled={!splitLineId || !splitGroup.trim()} onClick={prepareSplit}><Split className="size-4" /> بازبینی تفکیک</Button>
                        {pendingSplit?.billId === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تفکیک صورتحساب"><p className="text-sm">قلم «{selected.lines.find(line => line.id === pendingSplit.lineId)?.name}» به «{pendingSplit.group}» منتقل شود؟</p><p className="mt-1 text-xs text-muted-foreground">هیچ مبلغی تغییر یا محاسبه نمی‌شود.</p><div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmSplit}>تأیید تفکیک نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingSplit(null)}>انصراف</Button></div></div> : null}
                    </section>
                    <div><h3 className="font-semibold">تاریخچه صورتحساب</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></div>
                </CardContent></Card> : null}

                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><ReceiptText className="mt-0.5 size-4 shrink-0" /><span>جمع نهایی، تخفیف، مالیات، تفکیک مبلغ، انعام و دریافت وجه فقط از قرارداد مالی و API تأییدشده خواهند آمد. این صفحه هیچ صورتحسابی را تسویه یا بسته اعلام نمی‌کند.</span></div>
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
            </main>
        </>
    );
}
