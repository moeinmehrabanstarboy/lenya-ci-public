import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ReceiptText, Search, Wallet } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const bills=[
 {id:'B-041',table:'میز ۴',items:'۲ لاته، ۱ چیزکیک',opened:'۱۲:۱۰',total:'جمع نمونه: محاسبه نشده',state:'در انتظار تسویه'},
 {id:'B-040',table:'میز ۲',items:'۱ اسپرسو، ۲ کروسان',opened:'۱۱:۴۵',total:'جمع نمونه: محاسبه نشده',state:'در حال سرویس'},
 {id:'B-039',table:'میز ۷',items:'۱ سالاد، ۱ پاستا',opened:'۱۱:۲۰',total:'جمع نمونه: محاسبه نشده',state:'در انتظار تسویه'},
];
const states=['همه','در حال سرویس','در انتظار تسویه'];
export default function RestaurantBilling(){
 const [state,setState]=useState('همه'); const [query,setQuery]=useState('');
 const rows = useMemo(
  () => bills.filter((row) => {
   const matchesState = state === 'همه' || row.state === state;
   const search = query.trim().toLowerCase();
   const matchesQuery = !search || [row.id, row.table, row.items].some((value) => value.toLowerCase().includes(search));
   return matchesState && matchesQuery;
  }),
  [state, query],
 );
 return <><Head title="صورتحساب رستوران | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">صورتحساب و تسویه</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مرور صورت‌حساب میزها و وضعیت تسویه</p></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">مبالغ، سفارش‌ها و وضعیت‌ها ساختگی‌اند. هیچ وجهی دریافت، انعام ثبت یا صورتحسابی بسته نمی‌شود.</div>
 <section className="grid gap-3 sm:grid-cols-3">{[['صورتحساب باز','۳ نمونه'],['در انتظار تسویه','۲ نمونه'],['پرداخت چندبخشی','نمایش غیرفعال']].map(x=><Card key={x[0]}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x[0]}</p><p className="mt-2 text-xl font-bold">{x[1]}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle>صورتحساب‌های باز</CardTitle><CardDescription>جست‌وجو با کد، شماره میز یا اقلام</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی صورتحساب" value={query} onChange={e=>setQuery(e.target.value)} placeholder="کد صورتحساب یا میز..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm"/></div><div className="flex flex-wrap gap-2">{states.map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[680px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شماره','میز','اقلام','زمان بازشدن','جمع','وضعیت','عملیات'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.table}</td><td className="px-4 py-3">{x.items}</td><td className="px-4 py-3">{x.opened}</td><td className="px-4 py-3">{x.total}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled><ReceiptText className="size-4"/> جزئیات</Button></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center">صورتحسابی پیدا نشد.</div>}</CardContent></Card>
 <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wallet className="mt-0.5 size-4 shrink-0"/><span>جمع نهایی، تخفیف، مالیات، تفکیک صورتحساب، انعام و دریافت وجه فقط از قرارداد مالی و API تأییدشده خواهند آمد.</span></div>
 </main></>;
}
