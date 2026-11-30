import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ReceiptText, Search, Wallet } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const folios=[
 {id:'FO-021',guest:'مهمان نمونه A',room:'۱۰۱',charges:'اقامت، صبحانه',balance:'مبلغ نمونه: دریافت نشده',state:'در حال اقامت'},
 {id:'FO-020',guest:'مهمان نمونه B',room:'۲۰۲',charges:'اقامت، خدمات جانبی',balance:'مبلغ نمونه: دریافت نشده',state:'در انتظار تسویه'},
 {id:'FO-019',guest:'مهمان نمونه C',room:'۱۰۲',charges:'اقامت',balance:'بسته‌شده در نمونه',state:'تکمیل‌شده'},
];
export default function HospitalityFolio(){
 const [state,setState]=useState('همه'); const [query,setQuery]=useState('');
 const rows = useMemo(
  () => folios.filter((row) => {
   const matchesState = state === 'همه' || row.state === state;
   const search = query.trim().toLowerCase();
   const matchesQuery = !search || [row.id, row.guest, row.room].some((value) => value.toLowerCase().includes(search));
   return matchesState && matchesQuery;
  }),
  [state, query],
 );
 return <><Head title="صورت‌حساب مهمان | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">صورت‌حساب و خدمات مهمان</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">نمای اقلام اقامت و خدمات جانبی در پرونده مهمان</p></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">پرونده‌ها و اقلام ساختگی‌اند. هزینه واقعی محاسبه، وجهی دریافت یا تسویه‌ای ثبت نمی‌شود.</div>
 <Card><CardHeader><CardTitle>پرونده‌های مالی نمونه</CardTitle><CardDescription>جست‌وجو با شناسه، نام مهمان یا اتاق</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی صورت‌حساب" value={query} onChange={e=>setQuery(e.target.value)} placeholder="کد پرونده، مهمان یا اتاق..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm"/></div><div className="flex flex-wrap gap-2">{['همه','در حال اقامت','در انتظار تسویه','تکمیل‌شده'].map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[680px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['پرونده','مهمان نمونه','اتاق','اقلام نمونه','مانده','وضعیت','جزئیات'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.guest}</td><td className="px-4 py-3">{x.room}</td><td className="px-4 py-3">{x.charges}</td><td className="px-4 py-3">{x.balance}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled><ReceiptText className="size-4"/> مشاهده</Button></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center">پرونده‌ای مطابق فیلترها پیدا نشد.</div>}</CardContent></Card>
 <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wallet className="mt-0.5 size-4 shrink-0"/><span>ثبت هزینه، صورتحساب نهایی، مالیات، ودیعه و تسویه باید به هسته مالی و مجوزهای سمت سرور متصل شوند.</span></div>
 </main></>;
}
