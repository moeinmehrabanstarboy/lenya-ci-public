import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Search, Undo2 } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const returns=[
 {id:'RTN-018',sale:'SO-891',customer:'مشتری نمونه A',item:'ماگ سرامیکی',quantity:'۱ عدد',reason:'مغایرت کالا',state:'در انتظار بررسی',refund:'محاسبه نشده'},
 {id:'RTN-017',sale:'SO-889',customer:'مشتری نمونه C',item:'دفتر یادداشت',quantity:'۲ عدد',reason:'انصراف مشتری',state:'تأییدشده',refund:'نیازمند پاسخ مالی'},
 {id:'RTN-016',sale:'SO-884',customer:'مشتری نمونه B',item:'بطری آب',quantity:'۱ عدد',reason:'آسیب در حمل',state:'ردشده',refund:'بدون بازپرداخت'},
];
const states=['همه','در انتظار بررسی','تأییدشده','ردشده'];
export default function StoreReturns(){
 const [state,setState]=useState('همه'); const [query,setQuery]=useState('');
 const rows = useMemo(
  () => returns.filter((row) => {
   const matchesState = state === 'همه' || row.state === state;
   const search = query.trim().toLowerCase();
   const matchesQuery = !search || [row.id, row.sale, row.customer, row.item].some((value) => value.toLowerCase().includes(search));
   return matchesState && matchesQuery;
  }),
  [state, query],
 );
 return <><Head title="مرجوعی فروش | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">مرجوعی و بازپرداخت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">پیگیری درخواست مرجوعی و وضعیت بررسی</p></div><Button disabled title="ثبت مرجوعی واقعی غیرفعال است"><Undo2 className="size-4"/> مرجوعی جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">درخواست‌ها ساختگی‌اند. هیچ موجودی اصلاح، وجهی بازپرداخت یا سندی ثبت نمی‌شود.</div>
 <section className="grid gap-3 sm:grid-cols-3">{[['در انتظار بررسی','۱ مورد'],['تأییدشده','۱ مورد'],['ردشده','۱ مورد']].map(x=><Card key={x[0]}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x[0]}</p><p className="mt-2 text-xl font-bold">{x[1]}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle>درخواست‌های مرجوعی</CardTitle><CardDescription>جست‌وجو با کد مرجوعی، فاکتور، مشتری یا کالا</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی مرجوعی" value={query} onChange={e=>setQuery(e.target.value)} placeholder="کد، فاکتور یا کالا..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"/></div><div className="flex flex-wrap gap-2">{states.map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[760px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['کد مرجوعی','فاکتور','مشتری نمونه','قلم و تعداد','دلیل','وضعیت','بازپرداخت'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td dir="ltr" className="px-4 py-3 text-right">{x.sale}</td><td className="px-4 py-3">{x.customer}</td><td className="px-4 py-3">{x.item} · {x.quantity}</td><td className="px-4 py-3">{x.reason}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td><td className="px-4 py-3">{x.refund}</td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">درخواستی مطابق فیلتر پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">تأیید مرجوعی، بازگردانی موجودی، محاسبه استحقاق بازپرداخت و پرداخت وجه باید توسط سرویس‌های مجاز و با audit انجام شوند.</p>
 </main></>;
}
