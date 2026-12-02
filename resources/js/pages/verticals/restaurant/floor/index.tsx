import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Armchair, Check, Coffee, RotateCcw, Search, Utensils } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type TableState = 'آزاد' | 'رزروشده' | 'در حال سرویس' | 'منتظر تسویه' | 'خارج از سرویس';
type RestaurantTable = {
    id: string;
    name: string;
    zone: string;
    seats: number;
    state: TableState;
    order: string;
    elapsed: string;
};

const initialTables: RestaurantTable[] = [
    { id: 'T-01', name: 'میز ۱', zone: 'سالن اصلی', seats: 2, state: 'آزاد', order: '—', elapsed: '—' },
    { id: 'T-02', name: 'میز ۲', zone: 'سالن اصلی', seats: 2, state: 'در حال سرویس', order: 'R-207', elapsed: '۲۲ دقیقه' },
    { id: 'T-03', name: 'میز ۳', zone: 'تراس', seats: 4, state: 'رزروشده', order: 'رزرو نمونه', elapsed: 'ساعت ۱۹:۰۰' },
    { id: 'T-04', name: 'میز ۴', zone: 'سالن اصلی', seats: 4, state: 'منتظر تسویه', order: 'R-208', elapsed: '۴۰ دقیقه' },
    { id: 'T-05', name: 'میز ۵', zone: 'تراس', seats: 2, state: 'آزاد', order: '—', elapsed: '—' },
    { id: 'T-06', name: 'میز ۶', zone: 'سالن اصلی', seats: 6, state: 'خارج از سرویس', order: '—', elapsed: '—' },
];

const stationStates: TableState[] = ['آزاد', 'رزروشده', 'در حال سرویس', 'منتظر تسویه', 'خارج از سرویس'];
const filters: Array<'همه' | TableState> = ['همه', ...stationStates];
type PendingAction = { id: string; action: 'seat' | 'bill' | 'release' } | null;

export default function RestaurantFloor() {
    const [tables, setTables] = useState(initialTables);
    const [state, setState] = useState<'همه' | TableState>('همه');
    const [zone, setZone] = useState('همه سالن‌ها');
    const [query, setQuery] = useState('');
    const [selectedId, setSelectedId] = useState<string | null>('T-02');
    const [pendingAction, setPendingAction] = useState<PendingAction>(null);
    const [notice, setNotice] = useState('تمام میزها و سفارش‌های این صفحه نمونه‌اند؛ هیچ عملیات واقعی انجام نمی‌شود.');

    const visible = useMemo(
        () => tables.filter(table =>
            (state === 'همه' || table.state === state) &&
            (zone === 'همه سالن‌ها' || table.zone === zone) &&
            (!query.trim() || [table.name, table.id, table.order].some(value =>
                value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
            )),
        ),
        [tables, state, zone, query],
    );
    const selected = tables.find(table => table.id === selectedId) ?? null;

    const countFor = (value: TableState) => tables.filter(table => table.state === value).length;

    const confirmAction = () => {
        if (!pendingAction) return;
        const table = tables.find(item => item.id === pendingAction.id);
        if (!table) {
            setPendingAction(null);
            return;
        }

        if (pendingAction.action === 'seat' && (table.state === 'آزاد' || table.state === 'رزروشده')) {
            setTables(current => current.map(item => item.id === table.id
                ? { ...item, state: 'در حال سرویس', order: 'سفارش نمونه جدید', elapsed: 'شروع اکنون · نمونه' }
                : item));
            setNotice('شروع سرویس میز ' + table.name + ' فقط در پیش‌نمایش ثبت شد؛ هیچ سفارش واقعی ساخته نشد.');
        } else if (pendingAction.action === 'bill' && table.state === 'در حال سرویس') {
            setTables(current => current.map(item => item.id === table.id ? { ...item, state: 'منتظر تسویه' } : item));
            setNotice('میز ' + table.name + ' در پیش‌نمایش به وضعیت منتظر تسویه رفت؛ مبلغ یا پرداختی محاسبه نشد.');
        } else if (pendingAction.action === 'release' && table.state === 'منتظر تسویه') {
            setTables(current => current.map(item => item.id === table.id
                ? { ...item, state: 'آزاد', order: '—', elapsed: '—' }
                : item));
            setNotice('میز ' + table.name + ' در پیش‌نمایش آزاد شد؛ فرض تسویه خارج از این Prototype است و هیچ پرداختی انجام نشد.');
        }
        setPendingAction(null);
    };

    const resetDemo = () => {
        setTables(initialTables);
        setState('همه');
        setZone('همه سالن‌ها');
        setQuery('');
        setSelectedId('T-02');
        setPendingAction(null);
        setNotice('نقشه سالن به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="سالن و میزها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">سالن و میزها</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">انتخاب میز و هدایت جریان سرویس تا آزادسازی</p>
                    </div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    میزها، ظرفیت‌ها و سفارش‌ها ساختگی‌اند. این سناریو سفارش یا صورتحساب واقعی ایجاد نمی‌کند و هیچ پرداخت یا آزادسازی سروری انجام نمی‌شود.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="خلاصه میزهای نمونه">
                    {stationStates.map(option => <Card key={option}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{option}</p><p className="mt-1 text-2xl font-bold tabular-nums">{countFor(option)}</p><p className="text-xs text-muted-foreground">میز نمونه</p></CardContent></Card>)}
                </section>

                <Card>
                    <CardHeader><CardTitle>فیلتر سالن</CardTitle><CardDescription>میزها را بر اساس نام، سفارش، زون و وضعیت پیدا کنید.</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="relative">
                                <Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                <input aria-label="جست‌وجوی میز" value={query} onChange={event => setQuery(event.target.value)} placeholder="نام میز یا سفارش..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </div>
                            <select aria-label="انتخاب سالن" value={zone} onChange={event => setZone(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                <option>همه سالن‌ها</option><option>سالن اصلی</option><option>تراس</option>
                            </select>
                        </div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت میز">
                            {filters.map(option => <Button key={option} size="sm" variant={state === option ? 'default' : 'outline'} aria-pressed={state === option} onClick={() => setState(option)}>{option}</Button>)}
                            <Button size="sm" variant="ghost" onClick={() => { setState('همه'); setZone('همه سالن‌ها'); setQuery(''); }}>پاک‌کردن فیلترها</Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>نقشه عملیاتی سالن</CardTitle><CardDescription>{visible.length} میز از {tables.length} میز نمونه · برای مشاهده جزئیات یک میز را انتخاب کنید.</CardDescription></CardHeader>
                    <CardContent>
                        {visible.length ? (
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {visible.map(table => (
                                    <button key={table.id} type="button" aria-pressed={selectedId === table.id} onClick={() => { setSelectedId(table.id); setPendingAction(null); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === table.id ? 'border-primary bg-muted/30' : '')}>
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-center gap-3"><div className="rounded-lg bg-muted p-2"><Armchair className="size-5" /></div><div><h3 className="font-semibold">{table.name}</h3><p className="text-xs text-muted-foreground">{table.zone} · {table.seats} نفر</p></div></div>
                                            <Badge variant={table.state === 'آزاد' ? 'secondary' : table.state === 'خارج از سرویس' ? 'destructive' : 'outline'}>{table.state}</Badge>
                                        </div>
                                        <div className="mt-4 rounded-lg bg-muted/50 p-3 text-sm"><div className="flex items-center gap-2"><Coffee className="size-4 text-muted-foreground" />{table.order}</div><p className="mt-2 text-xs text-muted-foreground">{table.elapsed}</p></div>
                                    </button>
                                ))}
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">میزی با این فیلترها پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را پاک کنید تا میزهای نمونه را ببینید.</p></div>
                        )}
                    </CardContent>
                </Card>

                {selected && (
                    <Card>
                        <CardHeader><CardTitle>جزئیات {selected.name}</CardTitle><CardDescription>{selected.zone} · ظرفیت {selected.seats} نفر · {selected.state}</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">شناسه میز</p><p dir="ltr" className="mt-1 text-left font-semibold">{selected.id}</p></div>
                                <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">سفارش مرتبط</p><p className="mt-1 font-semibold">{selected.order}</p></div>
                                <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">زمان سرویس</p><p className="mt-1 font-semibold">{selected.elapsed}</p></div>
                            </div>

                            {pendingAction?.id === selected.id ? (
                                <div className="rounded-lg border border-primary/30 bg-muted/40 p-4" role="group" aria-label="تأیید عملیات میز">
                                    <p className="font-medium">
                                        {pendingAction.action === 'seat' ? 'شروع سرویس نمونه برای این میز را تأیید می‌کنید؟' : pendingAction.action === 'bill' ? 'انتقال میز به وضعیت منتظر تسویه را تأیید می‌کنید؟' : 'آزادسازی نمایشی میز را تأیید می‌کنید؟'}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">این تأیید فقط در سناریوی محلی اعمال می‌شود.</p>
                                    <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmAction}><Check className="size-4" /> تأیید نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingAction(null)}>انصراف</Button></div>
                                </div>
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    {(selected.state === 'آزاد' || selected.state === 'رزروشده') && <Button onClick={() => setPendingAction({ id: selected.id, action: 'seat' })}><Utensils className="size-4" /> {selected.state === 'رزروشده' ? 'پذیرش رزرو نمونه' : 'آغاز سرویس نمونه'}</Button>}
                                    {selected.state === 'در حال سرویس' && <Button onClick={() => setPendingAction({ id: selected.id, action: 'bill' })}>درخواست صورتحساب نمونه</Button>}
                                    {selected.state === 'منتظر تسویه' && <Button variant="outline" onClick={() => setPendingAction({ id: selected.id, action: 'release' })}>آزادسازی نمایشی میز</Button>}
                                    {selected.state === 'خارج از سرویس' && <span className="self-center text-sm text-muted-foreground">این میز در سناریوی نمونه خارج از سرویس است.</span>}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، تغییر وضعیت میز باید با کنترل رزرو/سفارش فعال، revision، مجوز مستقل، idempotency و audit در محدوده Tenant/Workspace/Branch انجام شود. آزادسازی پس از پاسخ معتبر صورتحساب/هسته مالی مجاز است.</p>
            </main>
        </>
    );
}
