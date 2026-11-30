import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Plus, ReceiptText, RotateCcw, Search, Wallet } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type FolioState = 'در حال اقامت' | 'در انتظار تسویه' | 'تکمیل‌شده';
type FolioEntry = { id: string; description: string; kind: 'اقامت' | 'خدمت جانبی'; status: 'نمونه' | 'در انتظار بررسی' };
type Folio = { id: string; guest: string; room: string; state: FolioState; entries: FolioEntry[]; history: string[] };
type PendingEntry = { folioId: string; description: string } | null;

const initialFolios: Folio[] = [
    { id: 'FO-021', guest: 'مهمان نمونه A', room: '۱۰۱', state: 'در حال اقامت', entries: [{ id: 'e-1', description: 'اقامت · شرح نمونه', kind: 'اقامت', status: 'نمونه' }, { id: 'e-2', description: 'صبحانه · شرح نمونه', kind: 'خدمت جانبی', status: 'نمونه' }], history: ['پرونده نمونه باز شد'] },
    { id: 'FO-020', guest: 'مهمان نمونه B', room: '۲۰۲', state: 'در انتظار تسویه', entries: [{ id: 'e-3', description: 'اقامت · شرح نمونه', kind: 'اقامت', status: 'نمونه' }, { id: 'e-4', description: 'خدمات جانبی · شرح نمونه', kind: 'خدمت جانبی', status: 'نمونه' }], history: ['پرونده نمونه باز شد'] },
    { id: 'FO-019', guest: 'مهمان نمونه C', room: '۱۰۲', state: 'تکمیل‌شده', entries: [{ id: 'e-5', description: 'اقامت · شرح نمونه', kind: 'اقامت', status: 'نمونه' }], history: ['پرونده نمونه باز شد', 'پرونده فقط در سناریوی نمونه بسته شد'] },
];

const filters: Array<'همه' | FolioState> = ['همه', 'در حال اقامت', 'در انتظار تسویه', 'تکمیل‌شده'];

export default function HospitalityFolio() {
    const [folios, setFolios] = useState(initialFolios);
    const [state, setState] = useState<'همه' | FolioState>('همه');
    const [query, setQuery] = useState('');
    const [selectedId, setSelectedId] = useState<string | null>('FO-021');
    const [showEntryForm, setShowEntryForm] = useState(false);
    const [description, setDescription] = useState('');
    const [pendingEntry, setPendingEntry] = useState<PendingEntry>(null);
    const [nextEntryId, setNextEntryId] = useState(6);
    const [notice, setNotice] = useState('پرونده‌ها و اقلام ساختگی‌اند؛ هیچ هزینه، بدهی، مالیات، ودیعه یا پرداختی محاسبه و ثبت نمی‌شود.');

    const rows = useMemo(() => folios.filter(item =>
        (state === 'همه' || item.state === state) &&
        (!query.trim() || [item.id, item.guest, item.room, ...item.entries.map(entry => entry.description)].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [folios, query, state]);
    const selected = folios.find(item => item.id === selectedId) ?? null;

    const prepareEntry = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!selected || selected.state === 'تکمیل‌شده' || !description.trim()) {
            setNotice('برای پرونده فعال، شرح خدمت جانبی لازم است.');
            return;
        }
        setPendingEntry({ folioId: selected.id, description: description.trim() });
    };

    const confirmEntry = () => {
        if (!pendingEntry) return;
        const folio = folios.find(item => item.id === pendingEntry.folioId);
        if (!folio || folio.state === 'تکمیل‌شده') {
            setNotice('پرونده در فاصله بازبینی بسته شده است؛ مورد جدید افزوده نشد.');
            setPendingEntry(null);
            return;
        }
        const entry: FolioEntry = {
            id: 'e-' + nextEntryId,
            description: pendingEntry.description,
            kind: 'خدمت جانبی',
            status: 'در انتظار بررسی',
        };
        setFolios(current => current.map(item => item.id === folio.id
            ? { ...item, entries: [...item.entries, entry], history: [...item.history, 'خدمت جانبی نمونه افزوده شد: ' + entry.description] }
            : item));
        setNextEntryId(value => value + 1);
        setDescription('');
        setPendingEntry(null);
        setShowEntryForm(false);
        setNotice('شرح خدمت جانبی فقط به پرونده نمونه افزوده شد؛ مبلغ یا سند مالی ایجاد نشد.');
    };

    const resetDemo = () => {
        setFolios(initialFolios);
        setState('همه');
        setQuery('');
        setSelectedId('FO-021');
        setShowEntryForm(false);
        setDescription('');
        setPendingEntry(null);
        setNextEntryId(6);
        setNotice('پرونده‌های مهمان به داده نمونه اولیه بازگشتند.');
    };

    const counts = filters.slice(1).map(value => ({ label: value, count: folios.filter(item => item.state === value).length }));

    return (
        <>
            <Head title="صورت‌حساب مهمان | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">صورت‌حساب و خدمات مهمان</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مرور اقلام پرونده و ثبت شرح خدمات جانبی نمونه</p></div><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">پرونده‌ها و اقلام ساختگی‌اند. هیچ مبلغ، بدهی، مالیات، ودیعه یا تسویه محاسبه و ثبت نمی‌شود؛ افزودن شرح خدمت به معنی ثبت هزینه مالی نیست.</div>
                <section className="grid gap-3 sm:grid-cols-3">{counts.map(item => <Card key={item.label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.label}</p><p className="mt-2 text-2xl font-bold tabular-nums">{item.count}</p><p className="text-xs text-muted-foreground">پرونده نمونه</p></CardContent></Card>)}</section>
                <Card><CardHeader><CardTitle>پرونده‌های مهمان</CardTitle><CardDescription>جست‌وجو با شناسه، نام مهمان یا اتاق</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی صورت‌حساب" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد پرونده، مهمان یا اتاق..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div>
                    <div className="flex flex-wrap gap-2">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                    {rows.length ? <div className="grid gap-3 md:grid-cols-2">{rows.map(item => <button key={item.id} type="button" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setPendingEntry(null); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === item.id ? 'border-primary bg-muted/30' : '')}>
                        <div className="flex items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{item.id}</p><p className="mt-1 font-medium">{item.guest}</p></div><Badge variant="outline">{item.state}</Badge></div>
                        <p className="mt-3 text-sm text-muted-foreground">اتاق {item.room} · {item.entries.length} قلم نمونه</p>
                        <ul className="mt-2 space-y-1 text-sm">{item.entries.slice(0, 3).map(entry => <li key={entry.id}>{entry.description}</li>)}</ul>
                        <p className="mt-3 text-xs text-muted-foreground">مبلغ: از سرویس مالی مجاز دریافت نشده</p>
                    </button>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">پرونده‌ای مطابق فیلترها پیدا نشد.</p><Button size="sm" variant="outline" className="mt-3" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>

                {selected ? <Card><CardHeader><div className="flex flex-wrap items-center justify-between gap-2"><div><CardTitle>جزئیات {selected.id} · اتاق {selected.room}</CardTitle><CardDescription>{selected.guest} · {selected.state}</CardDescription></div>{selected.state !== 'تکمیل‌شده' ? <Button size="sm" onClick={() => { setShowEntryForm(value => !value); setPendingEntry(null); }}><Plus className="size-4" /> خدمت جانبی نمونه</Button> : null}</div></CardHeader><CardContent className="space-y-4">
                    <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[560px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شرح قلم', 'نوع', 'وضعیت', 'مبلغ'].map(value => <th key={value} className="px-4 py-3 font-medium">{value}</th>)}</tr></thead><tbody className="divide-y">{selected.entries.map(entry => <tr key={entry.id}><td className="px-4 py-3 font-medium">{entry.description}</td><td className="px-4 py-3">{entry.kind}</td><td className="px-4 py-3"><Badge variant="outline">{entry.status}</Badge></td><td className="px-4 py-3 text-muted-foreground">نامشخص · سرویس مالی متصل نیست</td></tr>)}</tbody></table></div>
                    {showEntryForm ? <form onSubmit={prepareEntry} className="grid gap-3 sm:grid-cols-[1fr_auto] rounded-lg border border-dashed p-3"><label className="grid gap-1 text-sm font-medium">شرح خدمت جانبی<input required maxLength={180} value={description} onChange={event => setDescription(event.target.value)} placeholder="مثلاً درخواست حمل بار یا خدمات اتاق..." className="h-10 rounded-md border bg-background px-3 font-normal" /></label><div className="flex items-end gap-2"><Button type="submit">بازبینی خدمت</Button><Button type="button" variant="outline" onClick={() => setShowEntryForm(false)}>انصراف</Button></div></form> : null}
                    {pendingEntry?.folioId === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید خدمت جانبی"><p className="text-sm">شرح «{pendingEntry.description}» به‌عنوان قلم نمونه افزوده شود؟</p><p className="mt-1 text-xs text-muted-foreground">هیچ مبلغی محاسبه یا به حساب مهمان بدهکار نمی‌شود.</p><div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmEntry}>تأیید افزودن محلی</Button><Button size="sm" variant="outline" onClick={() => setPendingEntry(null)}>انصراف</Button></div></div> : null}
                    <div><h3 className="font-semibold">تاریخچه پرونده</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></div>
                </CardContent></Card> : null}
                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wallet className="mt-0.5 size-4 shrink-0" /><span>ثبت هزینه، صورتحساب نهایی، مالیات، ودیعه و تسویه باید به هسته مالی و مجوزهای سمت سرور متصل شوند. این صفحه مبلغ یا جمعی محاسبه نمی‌کند.</span></div>
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
            </main>
        </>
    );
}
