import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Download, Filter, PackagePlus, Search, SlidersHorizontal } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ProductState = 'فعال' | 'کم‌موجودی' | 'ناموجود' | 'غیرفعال';
type Product = { id: string; name: string; sku: string; barcode: string; category: string; kind: 'کالا' | 'خدمت'; stock: number; unit: string; price: string; state: ProductState };

const sampleProducts: Product[] = [
    { id: 'p-01', name: 'قهوه آسیاب‌شده', sku: 'CF-204', barcode: '6260000002041', category: 'نوشیدنی', kind: 'کالا', stock: 8, unit: 'بسته', price: '۳۸۵٬۰۰۰', state: 'کم‌موجودی' },
    { id: 'p-02', name: 'ماگ سرامیکی', sku: 'HM-118', barcode: '6260000001183', category: 'لوازم خانه', kind: 'کالا', stock: 42, unit: 'عدد', price: '۲۴۰٬۰۰۰', state: 'فعال' },
    { id: 'p-03', name: 'دفتر یادداشت', sku: 'ST-052', barcode: '6260000000520', category: 'نوشت‌افزار', kind: 'کالا', stock: 0, unit: 'عدد', price: '۹۵٬۰۰۰', state: 'ناموجود' },
    { id: 'p-04', name: 'چای ممتاز', sku: 'TE-091', barcode: '6260000000919', category: 'نوشیدنی', kind: 'کالا', stock: 16, unit: 'بسته', price: '۱۸۰٬۰۰۰', state: 'فعال' },
    { id: 'p-05', name: 'بطری آب', sku: 'BT-011', barcode: '6260000000118', category: 'لوازم سفر', kind: 'کالا', stock: 5, unit: 'عدد', price: '۱۲۵٬۰۰۰', state: 'کم‌موجودی' },
    { id: 'p-06', name: 'بسته‌بندی هدیه', sku: 'SV-014', barcode: '—', category: 'خدمات', kind: 'خدمت', stock: 0, unit: 'سفارش', price: '۵۰٬۰۰۰', state: 'غیرفعال' },
];

const stateVariant = (state: ProductState) => state === 'فعال' ? 'secondary' : state === 'ناموجود' ? 'destructive' : 'outline';

export default function StoreProducts() {
    const [query, setQuery] = useState('');
    const [state, setState] = useState<'همه' | ProductState>('همه');
    const [category, setCategory] = useState('همه دسته‌ها');
    const [kind, setKind] = useState<'همه' | Product['kind']>('همه');

    const filtered = useMemo(() => {
        const q = query.trim().toLocaleLowerCase();
        return sampleProducts.filter((item) =>
            (!q || [item.name, item.sku, item.barcode].some((value) => value.toLocaleLowerCase().includes(q))) &&
            (state === 'همه' || item.state === state) &&
            (category === 'همه دسته‌ها' || item.category === category) &&
            (kind === 'همه' || item.kind === kind),
        );
    }, [query, state, category, kind]);

    const reset = () => { setQuery(''); setState('همه'); setCategory('همه دسته‌ها'); setKind('همه'); };

    return (
        <>
            <Head title="کالاها و خدمات فروشگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">کالاها و خدمات</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">کاتالوگ نمونه، شناسه‌ها و وضعیت موجودی</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" disabled title="خروجی پس از اتصال API فعال می‌شود"><Download className="size-4" /> خروجی</Button><Button disabled title="ثبت کالا پس از اتصال Backend فعال می‌شود"><PackagePlus className="size-4" /> کالای جدید</Button></div>
                </header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">تمام رکوردها ساختگی‌اند. ایجاد، ویرایش، تغییر موجودی و ذخیره‌سازی در این prototype انجام نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[['همه موارد', String(sampleProducts.length)], ['فعال', String(sampleProducts.filter(x => x.state === 'فعال').length)], ['کم‌موجودی', String(sampleProducts.filter(x => x.state === 'کم‌موجودی').length)], ['ناموجود', String(sampleProducts.filter(x => x.state === 'ناموجود').length)]].map(([label, value]) => <Card key={label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="mt-1 text-2xl font-bold tabular-nums">{value}</p><p className="text-xs text-muted-foreground">رکورد نمونه</p></CardContent></Card>)}
                </section>
                <Card>
                    <CardHeader><div className="flex items-center gap-2"><SlidersHorizontal className="size-4" /><CardTitle>جست‌وجو و فیلتر</CardTitle></div><CardDescription>فیلترها فقط روی داده‌های نمونه همین صفحه اعمال می‌شوند.</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی نام، SKU یا بارکد" value={query} onChange={e => setQuery(e.target.value)} placeholder="نام، SKU یا بارکد..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div>
                        <select aria-label="فیلتر دسته‌بندی" value={category} onChange={e => setCategory(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه دسته‌ها</option><option>نوشیدنی</option><option>لوازم خانه</option><option>نوشت‌افزار</option><option>لوازم سفر</option><option>خدمات</option></select>
                        <select aria-label="فیلتر نوع" value={kind} onChange={e => setKind(e.target.value as typeof kind)} className="h-10 rounded-md border bg-background px-3 text-sm"><option value="همه">کالا و خدمت</option><option value="کالا">کالا</option><option value="خدمت">خدمت</option></select>
                        <select aria-label="فیلتر وضعیت" value={state} onChange={e => setState(e.target.value as typeof state)} className="h-10 rounded-md border bg-background px-3 text-sm">{['همه', 'فعال', 'کم‌موجودی', 'ناموجود', 'غیرفعال'].map(x => <option key={x}>{x}</option>)}</select>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><div className="flex items-center justify-between gap-3"><div><CardTitle>فهرست کالاها</CardTitle><CardDescription>{filtered.length} نتیجه از {sampleProducts.length} رکورد نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={reset}><Filter className="size-4" /> پاک‌کردن فیلتر</Button></div></CardHeader>
                    <CardContent>
                        {filtered.length === 0 ? <div className="rounded-lg border border-dashed p-10 text-center"><p className="font-medium">موردی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا فیلترها را تغییر دهید.</p><Button variant="outline" size="sm" className="mt-4" onClick={reset}>نمایش همه</Button></div> :
                            <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[780px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['نام', 'شناسه / بارکد', 'دسته', 'نوع', 'موجودی نمونه', 'قیمت نمونه', 'وضعیت', 'عملیات'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{filtered.map(item => <tr key={item.id}><td className="px-4 py-3 font-medium">{item.name}</td><td className="px-4 py-3"><span dir="ltr" className="block text-right">{item.sku}</span><span dir="ltr" className="block text-right text-xs text-muted-foreground">{item.barcode}</span></td><td className="px-4 py-3">{item.category}</td><td className="px-4 py-3">{item.kind}</td><td className="px-4 py-3 tabular-nums">{item.kind === 'کالا' ? `${item.stock} ${item.unit}` : '—'}</td><td className="px-4 py-3 tabular-nums">{item.price}</td><td className="px-4 py-3"><Badge variant={stateVariant(item.state)}>{item.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled>جزئیات</Button></td></tr>)}</tbody></table></div>}
                    </CardContent>
                </Card>
                <p className="text-xs leading-5 text-muted-foreground">قیمت‌ها و موجودی‌ها صرفاً برای نمایش رابط هستند؛ واحد پول، قواعد قیمت‌گذاری، یکتایی SKU/بارکد و موجودی قطعی باید در قراردادهای Backend تعیین شوند.</p>
            </main>
        </>
    );
}
