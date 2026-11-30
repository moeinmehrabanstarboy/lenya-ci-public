import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ChefHat, Search, Utensils } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const menu = [
 { id: 'M-01', name: 'لاته', category: 'قهوه گرم', price: 'نمونه: ۱۸۵٬۰۰۰', availability: 'موجود', mods: 'شیر جایگزین، سیروپ' },
 { id: 'M-02', name: 'اسپرسو', category: 'قهوه گرم', price: 'نمونه: ۱۲۰٬۰۰۰', availability: 'موجود', mods: 'تک‌شات، دبل‌شات' },
 { id: 'M-03', name: 'چیزکیک', category: 'دسر', price: 'نمونه: ۲۲۰٬۰۰۰', availability: 'ناموجود', mods: 'بدون افزودنی' },
 { id: 'M-04', name: 'پاستا', category: 'غذای اصلی', price: 'نمونه: ۳۶۰٬۰۰۰', availability: 'موجود', mods: 'سس اضافه، پنیر' },
 { id: 'M-05', name: 'چای', category: 'نوشیدنی', price: 'نمونه: ۹۰٬۰۰۰', availability: 'موجود', mods: 'قند، نبات' },
];
export default function RestaurantMenu() {
 const [query, setQuery] = useState('');
 const [category, setCategory] = useState('همه دسته‌ها');
 const rows = useMemo(() => menu.filter(x => (category === 'همه دسته‌ها' || x.category === category) && (!query.trim() || [x.name, x.id, x.category].some(v => v.toLowerCase().includes(query.trim().toLowerCase())))), [query, category]);
 return <><Head title="منو و افزودنی‌ها | لنیا" /><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">منو و افزودنی‌ها</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">کاتالوگ اقلام منو، دسته‌بندی و گزینه‌های افزودنی</p></div><Button disabled title="ویرایش منو بعد از اتصال API فعال می‌شود">افزودن قلم منو</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">تمام اقلام و قیمت‌ها ساختگی‌اند؛ این صفحه منوی واقعی را تغییر نمی‌دهد و سفارش ثبت نمی‌کند.</div>
 <Card><CardHeader><CardTitle>جست‌وجو و دسته‌بندی</CardTitle><CardDescription>فیلتر محلی روی اقلام نمونه</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-2"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی منو" value={query} onChange={e => setQuery(e.target.value)} placeholder="نام یا کد قلم..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><select aria-label="دسته منو" value={category} onChange={e => setCategory(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه دسته‌ها</option>{['قهوه گرم','دسر','غذای اصلی','نوشیدنی'].map(x => <option key={x}>{x}</option>)}</select></CardContent></Card>
 <Card><CardHeader><CardTitle>اقلام منو</CardTitle><CardDescription>{rows.length} قلم از {menu.length} نمونه</CardDescription></CardHeader><CardContent>{rows.length ? <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{rows.map(x => <article key={x.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div className="flex items-center gap-2"><div className="rounded-lg bg-muted p-2"><Utensils className="size-4" /></div><div><h3 className="font-semibold">{x.name}</h3><p className="text-xs text-muted-foreground">{x.category} · {x.id}</p></div></div><Badge variant={x.availability === 'موجود' ? 'secondary' : 'outline'}>{x.availability}</Badge></div><p className="mt-4 font-medium tabular-nums">{x.price}</p><div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><span className="text-muted-foreground">افزودنی‌ها: </span>{x.mods}</div><Button size="sm" variant="outline" className="mt-3 w-full" disabled>جزئیات قلم</Button></article>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><ChefHat className="mx-auto size-7 text-muted-foreground" />موردی پیدا نشد.</div>}</CardContent></Card>
 <p className="text-xs leading-5 text-muted-foreground">قیمت و موجودی نهایی از سرور دریافت می‌شوند؛ recipe، مواد اولیه و تغییر منو نیازمند قرارداد و مجوز سمت سرور است.</p>
 </main></>;
}
