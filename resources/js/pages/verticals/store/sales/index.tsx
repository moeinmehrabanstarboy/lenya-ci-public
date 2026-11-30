import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ReceiptText, Search, ShoppingCart } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const sales = [
 { id: 'SO-891', customer: 'مشتری نمونه A', date: 'امروز · ۱۰:۲۵', items: 'ماگ سرامیکی × ۲، چای ممتاز × ۱', total: '۶۶۰٬۰۰۰', state: 'پرداخت‌شده' },
 { id: 'SO-890', customer: 'مشتری نمونه B', date: 'امروز · ۰۹:۵۰', items: 'قهوه آسیاب‌شده × ۱', total: '۳۸۵٬۰۰۰', state: 'پیش‌نویس' },
 { id: 'SO-889', customer: 'مشتری نمونه C', date: 'دیروز · ۱۸:۱۰', items: 'دفتر یادداشت × ۳', total: '۲۸۵٬۰۰۰', state: 'مرجوع‌شده' },
];
const filters = ['همه', 'پرداخت‌شده', 'پیش‌نویس', 'مرجوع‌شده'];
export default function StoreSales() {
 const [query, setQuery] = useState('');
 const [state, setState] = useState('همه');
 const rows = useMemo(() => sales.filter(x => (state === 'همه' || x.state === state) && (!query.trim() || [x.id, x.customer, x.items].some(v => v.toLowerCase().includes(query.trim().toLowerCase())))), [query, state]);
 return <><Head title="فروش و صندوق | لنیا" /><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">فروش و صندوق</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مرور فروش‌ها و جریان صندوق فروشگاه</p></div><Button disabled title="ثبت فروش واقعی در دسترس نیست"><ShoppingCart className="size-4" /> فروش جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">فاکتورها و مبالغ ساختگی‌اند؛ این صفحه وجه دریافت نمی‌کند و سند مالی ایجاد نمی‌کند.</div>
 <Card><CardHeader><CardTitle>فهرست فروش‌ها</CardTitle><CardDescription>جست‌وجو با شماره، مشتری یا اقلام</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی فروش" value={query} onChange={e => setQuery(e.target.value)} placeholder="شماره فاکتور یا مشتری..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div><div className="flex flex-wrap gap-2">{filters.map(x => <Button key={x} size="sm" variant={state === x ? 'default' : 'outline'} aria-pressed={state === x} onClick={() => setState(x)}>{x}</Button>)}</div>{rows.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[680px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شماره','مشتری نمونه','زمان','اقلام','جمع نمونه','وضعیت','رسید'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x => <tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.customer}</td><td className="px-4 py-3">{x.date}</td><td className="px-4 py-3">{x.items}</td><td className="px-4 py-3 tabular-nums">{x.total}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled><ReceiptText className="size-4" /> مشاهده</Button></td></tr>)}</tbody></table></div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">فروشی مطابق فیلترها پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}</CardContent></Card>
 <p className="text-xs leading-5 text-muted-foreground">قیمت‌گذاری، تخفیف، مالیات، دریافت وجه و مرجوعی باید با پاسخ مالی سرور و ثبت audit انجام شوند.</p>
 </main></>;
}
