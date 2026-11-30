import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { CalendarClock, Search, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const reservations = [
 { id: 'GR-018', guest: 'مشتری نمونه A', station: 'کنسول ۱', date: 'امروز · ۱۸:۳۰', duration: '۹۰ دقیقه', party: '۲ نفر', state: 'تأییدشده' },
 { id: 'GR-017', guest: 'مشتری نمونه B', station: 'ایستگاه ۲', date: 'امروز · ۱۹:۰۰', duration: '۶۰ دقیقه', party: '۱ نفر', state: 'در انتظار' },
 { id: 'GR-016', guest: 'مشتری نمونه C', station: 'هر ایستگاه PC', date: 'امروز · ۲۰:۰۰', duration: '۱۲۰ دقیقه', party: '۳ نفر', state: 'لغوشده' },
];
export default function GamingReservations() {
 const [state, setState] = useState('همه');
 const [query, setQuery] = useState('');
 const rows = useMemo(() => reservations.filter(x => (state === 'همه' || x.state === state) && (!query.trim() || [x.id, x.guest, x.station].some(v => v.toLowerCase().includes(query.trim().toLowerCase())))), [state, query]);
 return <><Head title="رزرو گیم‌نت | لنیا" /><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">رزرو و صف انتظار</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">رزرو ایستگاه و مدیریت صف انتظار مرکز بازی</p></div><Button disabled title="ثبت رزرو واقعی در دسترس نیست"><CalendarClock className="size-4" /> رزرو جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">رزروها و اطلاعات مشتری ساختگی‌اند. هیچ ایستگاهی رزرو نمی‌شود و پیام دعوتی ارسال نمی‌شود.</div>
 <section className="grid gap-3 sm:grid-cols-3">{['تأییدشده','در انتظار','لغوشده'].map(x => <Card key={x}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x}</p><p className="mt-1 text-2xl font-bold">{reservations.filter(r => r.state === x).length}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle>فهرست رزروها</CardTitle><CardDescription>جست‌وجو با کد رزرو، مشتری نمونه یا ایستگاه</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی رزرو" value={query} onChange={e => setQuery(e.target.value)} placeholder="کد، مشتری یا ایستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><div className="flex flex-wrap gap-2">{['همه','تأییدشده','در انتظار','لغوشده'].map(x => <Button key={x} size="sm" variant={state === x ? 'default' : 'outline'} aria-pressed={state === x} onClick={() => setState(x)}>{x}</Button>)}</div>{rows.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[680px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['کد رزرو','مشتری نمونه','ایستگاه','زمان','مدت','تعداد نفر','وضعیت'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x => <tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.guest}</td><td className="px-4 py-3">{x.station}</td><td className="px-4 py-3">{x.date}</td><td className="px-4 py-3">{x.duration}</td><td className="px-4 py-3"><span className="inline-flex items-center gap-1"><Users className="size-4" />{x.party}</span></td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td></tr>)}</tbody></table></div> : <div className="rounded-lg border border-dashed p-8 text-center">رزروی مطابق فیلترها پیدا نشد.</div>}</CardContent></Card>
 <p className="text-xs leading-5 text-muted-foreground">تعارض رزرو، ظرفیت، ایستگاه قابل تخصیص و تغییر وضعیت نیازمند کنترل سمت سرور و هم‌زمانی است.</p>
 </main></>;
}
