import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import {
    Activity,
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    CalendarClock,
    ChartNoAxesCombined,
    CircleHelp,
    CreditCard,
    ListChecks,
    PiggyBank,
    Plus,
    Search,
    Target,
    Wallet,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Section = 'overview' | 'accounts' | 'transactions' | 'budgets' | 'goals' | 'recurring' | 'calendar' | 'reports';
type TransactionType = 'درآمد' | 'هزینه' | 'انتقال';

type DemoTransaction = {
    id: string;
    title: string;
    category: string;
    account: string;
    date: string;
    amount: string;
    type: TransactionType;
    status: 'قطعی' | 'در انتظار' | 'برگشت‌خورده';
};

const sections: { id: Section; label: string }[] = [
    { id: 'overview', label: 'نمای کلی' },
    { id: 'accounts', label: 'حساب‌ها' },
    { id: 'transactions', label: 'تراکنش‌ها' },
    { id: 'budgets', label: 'بودجه‌ها' },
    { id: 'goals', label: 'پس‌انداز' },
    { id: 'recurring', label: 'تکرارشونده‌ها' },
    { id: 'calendar', label: 'تقویم مالی' },
    { id: 'reports', label: 'گزارش‌ها' },
];

const sampleTransactions: DemoTransaction[] = [
    { id: 'TX-2048', title: 'حقوق ماهانه', category: 'درآمد شغلی', account: 'حساب روزمره', date: 'امروز · ۰۹:۲۰', amount: '۳۵٬۰۰۰٬۰۰۰', type: 'درآمد', status: 'قطعی' },
    { id: 'TX-2047', title: 'خرید مواد غذایی', category: 'خوراک', account: 'حساب روزمره', date: 'امروز · ۰۸:۱۰', amount: '۱٬۲۸۰٬۰۰۰', type: 'هزینه', status: 'قطعی' },
    { id: 'TX-2046', title: 'اشتراک اینترنت', category: 'قبوض و خدمات', account: 'کیف پول نقدی', date: 'دیروز · ۱۹:۴۰', amount: '۶۵۰٬۰۰۰', type: 'هزینه', status: 'در انتظار' },
    { id: 'TX-2045', title: 'واریز به پس‌انداز', category: 'انتقال داخلی', account: 'حساب روزمره', date: 'دیروز · ۱۶:۰۰', amount: '۲٬۰۰۰٬۰۰۰', type: 'انتقال', status: 'قطعی' },
    { id: 'TX-2044', title: 'بازپرداخت', category: 'سایر درآمدها', account: 'کیف پول دیجیتال', date: '۲ روز پیش', amount: '۴۲۰٬۰۰۰', type: 'درآمد', status: 'برگشت‌خورده' },
];

const accounts = [
    { name: 'حساب روزمره', type: 'بانکی', balance: '۴۸٬۲۵۰٬۰۰۰', note: 'حساب اصلی · نمونه', icon: CreditCard },
    { name: 'کیف پول نقدی', type: 'نقدی', balance: '۳٬۸۰۰٬۰۰۰', note: 'موجودی دستی · نمونه', icon: Wallet },
    { name: 'پس‌انداز', type: 'پس‌انداز', balance: '۲۶٬۰۰۰٬۰۰۰', note: 'حساب هدف‌محور · نمونه', icon: PiggyBank },
    { name: 'کیف پول دیجیتال', type: 'کیف پول', balance: '۵٬۴۰۰٬۰۰۰', note: 'ارائه‌دهنده فرضی · نمونه', icon: Wallet },
];

const budgets = [
    { name: 'خوراک و خرید روزانه', spent: '۷٬۲۰۰٬۰۰۰', cap: '۱۰٬۰۰۰٬۰۰۰', progress: 72 },
    { name: 'حمل‌ونقل', spent: '۲٬۴۰۰٬۰۰۰', cap: '۵٬۰۰۰٬۰۰۰', progress: 48 },
    { name: 'تفریح و سرگرمی', spent: '۳٬۸۰۰٬۰۰۰', cap: '۴٬۵۰۰٬۰۰۰', progress: 84 },
    { name: 'قبوض و خدمات', spent: '۱٬۱۰۰٬۰۰۰', cap: '۳٬۰۰۰٬۰۰۰', progress: 37 },
];

const goals = [
    { name: 'صندوق اضطراری', saved: '۲۴٬۰۰۰٬۰۰۰', target: '۴۰٬۰۰۰٬۰۰۰', progress: 60, due: 'اسفند ۱۴۰۵' },
    { name: 'خرید لپ‌تاپ', saved: '۱۸٬۵۰۰٬۰۰۰', target: '۳۵٬۰۰۰٬۰۰۰', progress: 53, due: 'اردیبهشت ۱۴۰۶' },
    { name: 'سفر تابستانی', saved: '۶٬۰۰۰٬۰۰۰', target: '۲۰٬۰۰۰٬۰۰۰', progress: 30, due: 'تیر ۱۴۰۶' },
];

const recurring = [
    { name: 'اشتراک اینترنت', type: 'هزینه', cycle: 'ماهانه', amount: '۶۵۰٬۰۰۰', next: '۰۳ آذر', status: 'فعال' },
    { name: 'واریز پس‌انداز', type: 'انتقال', cycle: 'ماهانه', amount: '۲٬۰۰۰٬۰۰۰', next: '۰۵ آذر', status: 'فعال' },
    { name: 'دریافت درآمد پروژه', type: 'درآمد', cycle: 'هر دو هفته', amount: '۱۲٬۰۰۰٬۰۰۰', next: '۰۸ آذر', status: 'نیازمند بررسی' },
];

const events = [
    { day: 2, name: 'قبض اینترنت', detail: 'هزینه · ۶۵۰٬۰۰۰' },
    { day: 5, name: 'واریز پس‌انداز', detail: 'انتقال · ۲٬۰۰۰٬۰۰۰' },
    { day: 8, name: 'دریافت درآمد پروژه', detail: 'درآمد · ۱۲٬۰۰۰٬۰۰۰' },
    { day: 12, name: 'یادآوری قسط', detail: 'تعهد مالی · مقدار تعیین‌نشده' },
    { day: 18, name: 'تمدید اشتراک', detail: 'هزینه · ۳۹۰٬۰۰۰' },
];

function Metric({ label, value, hint, icon: Icon }: { label: string; value: string; hint: string; icon: typeof Wallet }) {
    return (
        <Card className="min-w-0">
            <CardContent className="flex items-start justify-between gap-3 p-4 sm:p-5">
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{label}</p>
                    <p className="mt-2 break-words text-2xl font-bold tabular-nums">{value}</p>
                    <p className="mt-1 text-xs leading-5 text-muted-foreground">{hint}</p>
                </div>
                <span className="rounded-xl bg-primary/10 p-3 text-primary"><Icon className="size-5" /></span>
            </CardContent>
        </Card>
    );
}

function SampleBadge() {
    return <Badge variant="outline" className="shrink-0">نمونه نمایشی</Badge>;
}

function Progress({ value }: { value: number }) {
    const safeValue = Math.max(0, Math.min(100, value));
    return <div className="h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={safeValue} aria-valuemin={0} aria-valuemax={100}>
        <div className="h-full rounded-full bg-primary" style={{ width: safeValue + '%' }} />
    </div>;
}

function SectionCard({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return <Card className="min-w-0">
        <CardHeader>
            <CardTitle className="text-base">{title}</CardTitle>
            {description ? <p className="text-sm leading-6 text-muted-foreground">{description}</p> : null}
        </CardHeader>
        <CardContent>{children}</CardContent>
    </Card>;
}

function TransactionRows({ rows }: { rows: DemoTransaction[] }) {
    if (!rows.length) return <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">تراکنشی با این فیلتر پیدا نشد. عبارت یا نوع تراکنش را تغییر دهید.</div>;
    return <div className="overflow-x-auto rounded-xl border">
        <table className="w-full min-w-[680px] text-right text-sm">
            <thead className="bg-muted/60 text-muted-foreground"><tr>
                <th className="px-4 py-3 font-medium">شرح</th><th className="px-4 py-3 font-medium">دسته</th>
                <th className="px-4 py-3 font-medium">حساب</th><th className="px-4 py-3 font-medium">تاریخ</th>
                <th className="px-4 py-3 font-medium">مقدار نمونه</th><th className="px-4 py-3 font-medium">وضعیت</th>
            </tr></thead>
            <tbody className="divide-y">{rows.map((row) => <tr key={row.id} className="hover:bg-muted/30">
                <td className="px-4 py-3"><p className="font-medium">{row.title}</p><p dir="ltr" className="mt-1 text-left text-xs text-muted-foreground">{row.id}</p></td>
                <td className="px-4 py-3">{row.category}<p className="mt-1 text-xs text-muted-foreground">{row.type}</p></td>
                <td className="px-4 py-3">{row.account}</td><td className="px-4 py-3 whitespace-nowrap">{row.date}</td>
                <td className="px-4 py-3 font-semibold tabular-nums">{row.amount}</td>
                <td className="px-4 py-3"><Badge variant={row.status === 'قطعی' ? 'secondary' : 'outline'}>{row.status}</Badge></td>
            </tr>)}</tbody>
        </table>
    </div>;
}

export default function PersonalFinanceDemo() {
    const [active, setActive] = useState<Section>('overview');
    const [query, setQuery] = useState('');
    const [transactionType, setTransactionType] = useState('همه');
    const [month, setMonth] = useState(8);
    const [selectedDay, setSelectedDay] = useState(8);
    const [draftTitle, setDraftTitle] = useState('');
    const [draftAmount, setDraftAmount] = useState('');
    const [draftType, setDraftType] = useState<TransactionType>('هزینه');

    const filteredTransactions = useMemo(() => sampleTransactions.filter((item) => {
        const matchesType = transactionType === 'همه' || item.type === transactionType;
        const normalizedQuery = query.trim().toLocaleLowerCase();
        const matchesQuery = !normalizedQuery || [item.title, item.category, item.account, item.id]
            .some((value) => value.toLocaleLowerCase().includes(normalizedQuery));
        return matchesType && matchesQuery;
    }), [query, transactionType]);

    const monthName = month === 7 ? 'آبان ۱۴۰۵' : month === 8 ? 'آذر ۱۴۰۵' : 'دی ۱۴۰۵';
    const selectedEvents = events.filter((event) => event.day === selectedDay);
    const activeLabel = sections.find((item) => item.id === active)?.label ?? 'نمای کلی';

    return (
        <main dir="rtl" className="mx-auto max-w-[1500px] space-y-6 p-4 sm:p-6 lg:p-8">
            <header className="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                <div className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2"><p className="text-sm font-medium text-primary">فضای شخصی لنیا</p><SampleBadge /></div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">مدیریت مالی شخصی</h1>
                    <p className="max-w-3xl text-sm leading-6 text-muted-foreground">حساب‌ها، درآمد و هزینه، بودجه‌ها و هدف‌های مالی را در یک نمای یکپارچه دنبال کنید.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" onClick={() => setActive('transactions')}><ArrowLeftRight className="ml-2 size-4" />مرور تراکنش‌ها</Button>
                    <Button type="button" onClick={() => setActive('transactions')}><Plus className="ml-2 size-4" />تراکنش نمونه</Button>
                </div>
            </header>

            <div role="note" className="flex items-start gap-3 rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                <CircleHelp className="mt-0.5 size-5 shrink-0" />
                <p><strong className="text-foreground">محیط نمونه:</strong> همه حساب‌ها، مبالغ و رویدادها ساختگی‌اند. هیچ تراکنش، پرداخت، انتقال یا تغییری ذخیره نمی‌شود و اطلاعاتی به سرور ارسال نخواهد شد.</p>
            </div>

            <div className="grid gap-6 xl:grid-cols-[230px_minmax(0,1fr)]">
                <aside className="space-y-3 xl:sticky xl:top-6 xl:h-fit">
                    <div className="flex items-center gap-3 rounded-2xl border bg-card p-4">
                        <span className="flex size-10 items-center justify-center rounded-xl bg-primary text-primary-foreground"><Wallet className="size-5" /></span>
                        <div><p className="font-bold">امور مالی شخصی</p><p className="text-xs text-muted-foreground">فضای نمایشی مستقل</p></div>
                    </div>
                    <nav aria-label="بخش‌های امور مالی شخصی" className="grid grid-cols-2 gap-1 rounded-2xl border bg-card p-2 sm:grid-cols-4 xl:grid-cols-1">
                        {sections.map((item) => <button key={item.id} type="button" onClick={() => setActive(item.id)} aria-current={active === item.id ? 'page' : undefined}
                            className={'min-h-10 rounded-lg px-3 py-2 text-right text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (active === item.id ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground')}>
                            {item.label}
                        </button>)}
                    </nav>
                    <div className="hidden rounded-xl border bg-card p-4 text-xs leading-6 text-muted-foreground xl:block">
                        این نسخه برای ارزیابی جریان کاربری ساخته شده است. وضعیت مالی واقعی را نمایش نمی‌دهد.
                    </div>
                </aside>

                <section className="min-w-0 space-y-5" aria-labelledby="finance-section-title">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="finance-section-title" className="text-xl font-semibold">{activeLabel}</h2>
                        <SampleBadge />
                    </div>

                    {active === 'overview' && <>
                        <section className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
                            <Metric label="موجودی حساب‌ها" value="۸۳٬۴۵۰٬۰۰۰" hint="جمع snapshot حساب‌های نمونه" icon={Wallet} />
                            <Metric label="درآمد این ماه" value="۵۲٬۸۰۰٬۰۰۰" hint="۴ رویداد درآمدی نمونه" icon={ArrowDownLeft} />
                            <Metric label="هزینه این ماه" value="۲۱٬۳۵۰٬۰۰۰" hint="۱۸ رویداد هزینه‌ای نمونه" icon={ArrowUpRight} />
                            <Metric label="خالص جریان نقدی" value="+۳۱٬۴۵۰٬۰۰۰" hint="درآمد منهای هزینه · نمونه" icon={Activity} />
                        </section>
                        <section className="grid gap-4 2xl:grid-cols-[1.4fr_1fr]">
                            <SectionCard title="جریان نقدی" description="روند درآمد و هزینه در بازه نمایشی">
                                <div className="flex flex-wrap gap-4 text-xs text-muted-foreground"><span className="flex items-center gap-2"><i className="size-2 rounded-full bg-primary" />درآمد نمونه</span><span className="flex items-center gap-2"><i className="size-2 rounded-full bg-amber-500" />هزینه نمونه</span></div>
                                <div className="mt-3 grid h-44 grid-cols-12 items-end gap-2" role="img" aria-label="نمودار میله‌ای نمونه درآمد و هزینه در دوازده بازه">
                                    {[38, 52, 45, 66, 58, 76, 68, 86, 74, 91, 82, 100].map((value, index) => <div key={index} className="flex h-full flex-col items-center justify-end gap-1"><div className="w-full rounded-t bg-primary/80" style={{ height: value + '%' }} /><div className="w-full rounded-t bg-amber-500/80" style={{ height: Math.max(16, value * 0.58) + '%' }} /></div>)}
                                </div>
                                <div className="mt-2 flex justify-between text-[11px] text-muted-foreground"><span>ابتدای دوره</span><span>میانه دوره</span><span>پایان دوره</span></div>
                            </SectionCard>
                            <SectionCard title="بودجه‌های فعال" description="میزان مصرف در برابر سقف نمونه">
                                <div className="space-y-5">{budgets.slice(0, 3).map((budget) => <div key={budget.name} className="space-y-2">
                                    <div className="flex justify-between gap-2 text-sm"><span className="font-medium">{budget.name}</span><span className="tabular-nums text-muted-foreground">{budget.progress}٪</span></div>
                                    <Progress value={budget.progress} /><p className="text-xs text-muted-foreground">مصرف {budget.spent} از سقف {budget.cap} · نمونه</p>
                                </div>)}</div>
                            </SectionCard>
                        </section>
                        <SectionCard title="آخرین تراکنش‌ها" description="چند رویداد اخیر از دفتر داده‌های نمونه">
                            <TransactionRows rows={sampleTransactions.slice(0, 4)} />
                        </SectionCard>
                    </>}

                    {active === 'accounts' && <SectionCard title="حساب‌ها و کیف پول‌ها" description="نوع حساب، موجودی نمایشی و اطلاعات آخرین تطبیق">
                        <div className="grid gap-3 md:grid-cols-2">{accounts.map((account) => {
                            const Icon = account.icon;
                            return <article key={account.name} className="rounded-xl border p-4">
                                <div className="flex items-start justify-between gap-3"><div className="flex items-center gap-3"><span className="rounded-xl bg-primary/10 p-3 text-primary"><Icon className="size-5" /></span><div><h3 className="font-semibold">{account.name}</h3><p className="mt-1 text-xs text-muted-foreground">{account.type}</p></div></div><SampleBadge /></div>
                                <p className="mt-5 text-2xl font-bold tabular-nums">{account.balance}</p><p className="mt-1 text-xs text-muted-foreground">{account.note}</p>
                                <div className="mt-4 flex flex-wrap justify-between gap-2 border-t pt-3 text-xs text-muted-foreground"><span>آخرین تطبیق: نامشخص</span><span>جزئیات واقعی در دسترس نیست</span></div>
                            </article>;
                        })}</div>
                        <p className="mt-4 text-xs leading-6 text-muted-foreground">اتصال بانکی، ویرایش حساب و تطبیق موجودی در این نسخه غیرفعال است.</p>
                    </SectionCard>}

                    {active === 'transactions' && <>
                        <SectionCard title="فهرست تراکنش‌ها" description="جست‌وجو، فیلتر نوع و مرور وضعیت‌های نمونه">
                            <div className="mb-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_180px]">
                                <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><Input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="جست‌وجوی شرح، دسته، حساب یا شناسه" className="pr-9" aria-label="جست‌وجوی تراکنش‌ها" /></div>
                                <select value={transactionType} onChange={(event) => setTransactionType(event.target.value)} aria-label="فیلتر نوع تراکنش" className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه</option><option>درآمد</option><option>هزینه</option><option>انتقال</option></select>
                            </div>
                            <TransactionRows rows={filteredTransactions} />
                        </SectionCard>
                        <SectionCard title="ورود اطلاعات تراکنش" description="فرم برای نمایش فیلدهای موردنیاز است؛ ذخیره‌سازی در نسخه نمونه غیرفعال است.">
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <label className="space-y-2 text-sm">نوع تراکنش<select value={draftType} onChange={(event) => setDraftType(event.target.value as TransactionType)} className="h-10 w-full rounded-md border bg-background px-3"><option>هزینه</option><option>درآمد</option><option>انتقال</option></select></label>
                                <label className="space-y-2 text-sm">مقدار نمونه<Input value={draftAmount} onChange={(event) => setDraftAmount(event.target.value)} inputMode="decimal" placeholder="۰" /></label>
                                <label className="space-y-2 text-sm">تاریخ مؤثر<Input type="date" /></label>
                                <label className="space-y-2 text-sm">شرح تراکنش<Input value={draftTitle} onChange={(event) => setDraftTitle(event.target.value)} placeholder="شرح کوتاه" /></label>
                                <label className="space-y-2 text-sm">دسته‌بندی<select className="h-10 w-full rounded-md border bg-background px-3"><option>خوراک</option><option>درآمد شغلی</option><option>قبوض و خدمات</option><option>انتقال داخلی</option><option>سایر</option></select></label>
                                <label className="space-y-2 text-sm">حساب مرتبط<select className="h-10 w-full rounded-md border bg-background px-3">{accounts.map((account) => <option key={account.name}>{account.name}</option>)}</select></label>
                            </div>
                            <div className="mt-4 flex flex-wrap items-center gap-3"><Button type="button" disabled title="تا اتصال Backend فعال نمی‌شود">ثبت {draftType} غیرفعال</Button><span className="text-xs text-muted-foreground">اطلاعات فرم فقط در حافظه همین صفحه باقی می‌ماند و ارسال نمی‌شود.</span></div>
                        </SectionCard>
                    </>}

                    {active === 'budgets' && <>
                        <section className="grid gap-3 sm:grid-cols-3"><Metric label="سقف کل بودجه" value="۲۲٬۵۰۰٬۰۰۰" hint="مجموع سقف‌های نمونه" icon={ListChecks} /><Metric label="مصرف‌شده" value="۱۴٬۵۰۰٬۰۰۰" hint="۶۴٪ از سقف نمونه" icon={Activity} /><Metric label="باقی‌مانده" value="۸٬۰۰۰٬۰۰۰" hint="محاسبه روی داده ساختگی" icon={Wallet} /></section>
                        <SectionCard title="بودجه‌های دسته‌ای" description="مصرف، سقف و درصد استفاده">
                            <div className="space-y-5">{budgets.map((budget) => <article key={budget.name} className="space-y-2 rounded-xl border p-4"><div className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-medium">{budget.name}</h3><SampleBadge /></div><Progress value={budget.progress} /><div className="flex justify-between gap-2 text-xs text-muted-foreground"><span>مصرف: {budget.spent}</span><span>سقف: {budget.cap}</span></div></article>)}</div>
                        </SectionCard>
                        <SectionCard title="تعریف بودجه نمونه"><div className="grid gap-3 sm:grid-cols-3"><label className="space-y-2 text-sm">دسته<select className="h-10 w-full rounded-md border bg-background px-3"><option>خوراک</option><option>حمل‌ونقل</option><option>تفریح</option></select></label><label className="space-y-2 text-sm">سقف بودجه<Input placeholder="۰" inputMode="decimal" /></label><label className="space-y-2 text-sm">دوره<select className="h-10 w-full rounded-md border bg-background px-3"><option>ماهانه</option><option>هفتگی</option><option>سالانه</option></select></label></div><p className="mt-3 text-xs text-muted-foreground">ایجاد و ویرایش بودجه تا اتصال هسته مالی غیرفعال است.</p></SectionCard>
                    </>}

                    {active === 'goals' && <>
                        <section className="grid gap-3 sm:grid-cols-3"><Metric label="هدف‌های فعال" value="۳" hint="هدف‌های نمونه در حال پیگیری" icon={Target} /><Metric label="جمع پس‌انداز" value="۴۸٬۵۰۰٬۰۰۰" hint="مشارکت فرضی" icon={PiggyBank} /><Metric label="بهترین پیشرفت" value="۶۰٪" hint="صندوق اضطراری نمونه" icon={ChartNoAxesCombined} /></section>
                        <section className="grid gap-3 lg:grid-cols-2">{goals.map((goal) => <Card key={goal.name}><CardContent className="space-y-4 p-5"><div className="flex items-start justify-between gap-3"><div><h3 className="font-semibold">{goal.name}</h3><p className="mt-1 text-xs text-muted-foreground">موعد {goal.due}</p></div><SampleBadge /></div><div className="flex items-end justify-between gap-2"><div><p className="text-xs text-muted-foreground">جمع‌آوری‌شده</p><p className="mt-1 text-xl font-bold tabular-nums">{goal.saved}</p></div><div className="text-left"><p className="text-xs text-muted-foreground">هدف نمونه</p><p className="mt-1 font-semibold tabular-nums">{goal.target}</p></div></div><Progress value={goal.progress} /><p className="text-xs text-muted-foreground">{goal.progress}٪ تکمیل‌شده · مقدارها نمایشی‌اند</p><Button type="button" disabled variant="outline" className="w-full">افزودن پس‌انداز غیرفعال</Button></CardContent></Card>)}</section>
                    </>}

                    {active === 'recurring' && <SectionCard title="قواعد تکرارشونده" description="مرور تناوب، حساب مرتبط و موعد بعدی؛ بدون اجرای خودکار">
                        <div className="overflow-x-auto rounded-xl border"><table className="w-full min-w-[620px] text-right text-sm"><thead className="bg-muted/60"><tr>{['عنوان','نوع','تناوب','مقدار نمونه','موعد بعدی','وضعیت'].map((title) => <th key={title} className="px-4 py-3 font-medium text-muted-foreground">{title}</th>)}</tr></thead><tbody className="divide-y">{recurring.map((item) => <tr key={item.name}><td className="px-4 py-3 font-medium">{item.name}</td><td className="px-4 py-3">{item.type}</td><td className="px-4 py-3">{item.cycle}</td><td className="px-4 py-3 tabular-nums">{item.amount}</td><td className="px-4 py-3">{item.next}</td><td className="px-4 py-3"><Badge variant={item.status === 'فعال' ? 'secondary' : 'outline'}>{item.status}</Badge></td></tr>)}</tbody></table></div>
                        <p className="mt-4 text-xs leading-6 text-muted-foreground">قاعده تکرارشونده به معنی پرداخت خودکار نیست. اجرای واقعی، توقف، زمان‌بندی و ثبت رویداد باید در Backend طراحی شود.</p>
                    </SectionCard>}

                    {active === 'calendar' && <>
                        <SectionCard title="تقویم مالی" description="روزها و رویدادهای این تقویم کاملاً نمونه‌اند.">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><p className="font-semibold">{monthName}</p><div className="flex gap-2"><Button type="button" size="sm" variant="outline" disabled={month <= 7} onClick={() => setMonth((value) => Math.max(7, value - 1))}>ماه قبل</Button><Button type="button" size="sm" variant="outline" disabled={month >= 9} onClick={() => setMonth((value) => Math.min(9, value + 1))}>ماه بعد</Button></div></div>
                            <div className="grid grid-cols-7 gap-1 sm:gap-2">{['ش','ی','د','س','چ','پ','ج'].map((day) => <div key={day} className="py-2 text-center text-xs text-muted-foreground">{day}</div>)}{Array.from({ length: 30 }, (_, index) => index + 1).map((day) => <button key={day} type="button" onClick={() => setSelectedDay(day)} aria-pressed={selectedDay === day} className={'min-h-12 rounded-lg border p-1 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-16 ' + (selectedDay === day ? 'border-primary bg-primary/10' : 'hover:bg-muted/50')}><span>{day.toLocaleString('fa-IR')}</span>{events.some((event) => event.day === day) ? <span className="mx-auto mt-1 block size-1.5 rounded-full bg-primary" aria-label="دارای رویداد" /> : null}</button>)}</div>
                        </SectionCard>
                        <SectionCard title={'رویدادهای روز ' + selectedDay.toLocaleString('fa-IR')} description="سررسید و یادآوری‌های انتخاب‌شده">
                            {selectedEvents.length ? <div className="space-y-2">{selectedEvents.map((event) => <div key={event.name} className="flex items-center gap-3 rounded-xl border p-3"><CalendarClock className="size-5 text-primary" /><div className="flex-1"><p className="font-medium">{event.name}</p><p className="text-xs text-muted-foreground">{event.detail}</p></div><SampleBadge /></div>)}</div> : <div className="rounded-xl border border-dashed p-7 text-center text-sm text-muted-foreground">برای این روز رویدادی در داده نمونه وجود ندارد.</div>}
                        </SectionCard>
                    </>}

                    {active === 'reports' && <>
                        <section className="grid gap-3 sm:grid-cols-3"><Metric label="درآمد کل" value="۵۲٬۸۰۰٬۰۰۰" hint="مقدار نمونه در دوره" icon={ArrowDownLeft} /><Metric label="هزینه کل" value="۲۱٬۳۵۰٬۰۰۰" hint="مقدار نمونه در دوره" icon={ArrowUpRight} /><Metric label="نرخ پس‌انداز" value="۵۹٫۶٪" hint="شاخص محاسبه‌شده از نمونه" icon={ChartNoAxesCombined} /></section>
                        <SectionCard title="ترکیب هزینه‌ها" description="مقایسه سهم دسته‌ها از مجموع هزینه‌های نمونه">
                            <div className="space-y-4">{[['خوراک و خرید روزانه','۷٬۲۰۰٬۰۰۰',34],['حمل‌ونقل','۲٬۴۰۰٬۰۰۰',18],['قبوض و خدمات','۱٬۸۰۰٬۰۰۰',13],['تفریح و سرگرمی','۳٬۸۰۰٬۰۰۰',22],['سایر','۲٬۱۵۰٬۰۰۰',13]].map(([name, amount, share]) => <div key={name as string} className="space-y-2"><div className="flex justify-between gap-2 text-sm"><span>{name}</span><span className="tabular-nums">{amount}</span></div><Progress value={share as number} /><p className="text-xs text-muted-foreground">{share}٪ از هزینه نمونه</p></div>)}</div>
                        </SectionCard>
                        <SectionCard title="تحلیل دوره‌ای" description="خلاصه روند جریان نقدی نمونه">
                            <div className="grid gap-3 md:grid-cols-3"><div className="rounded-xl bg-muted/40 p-4"><p className="text-xs text-muted-foreground">بازه گزارش</p><p className="mt-1 font-semibold">ماه جاری · نمونه</p></div><div className="rounded-xl bg-muted/40 p-4"><p className="text-xs text-muted-foreground">خالص جریان</p><p className="mt-1 font-semibold">+۳۱٬۴۵۰٬۰۰۰</p></div><div className="rounded-xl bg-muted/40 p-4"><p className="text-xs text-muted-foreground">خروجی گزارش</p><p className="mt-1 font-semibold">غیرفعال تا اتصال Backend</p></div></div>
                        </SectionCard>
                    </>}
                </section>
            </div>
            <footer className="border-t pt-4 text-xs leading-6 text-muted-foreground">نمونه Personal Finance لنیا · مبالغ بدون تعیین ارز · هیچ عملیات مالی واقعی یا ذخیره‌سازی دائمی انجام نمی‌شود.</footer>
        </main>
    );
}
