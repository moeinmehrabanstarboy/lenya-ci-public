import { useMemo, useState } from 'react';
import { Landmark, Plus, Search, Wallet, WalletCards } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { FinanceShell, MetricCard, sampleAccounts, SectionCard } from '@/components/verticals/personal-finance/finance-kit';

export default function PersonalFinanceAccounts() {
    const [query, setQuery] = useState('');
    const [kind, setKind] = useState('همه');
    const [showForm, setShowForm] = useState(false);
    const rows = useMemo(() => sampleAccounts.filter(x => (kind === 'همه' || x.type === kind) && (!query.trim() || (x.name + x.type + x.id).toLowerCase().includes(query.trim().toLowerCase()))), [kind, query]);
    return <FinanceShell title="حساب‌ها و دارایی‌ها" subtitle="نمای یکپارچه حساب‌های بانکی، کیف پول و منابع نقدی." active="/personal-finance/accounts" actions={<Button onClick={() => setShowForm(v => !v)} variant="outline"><Plus className="size-4" /> افزودن حساب نمونه</Button>}>
        <section className="grid gap-3 sm:grid-cols-3"><MetricCard label="کل حساب‌ها" value="۴" hint="منابع مالی نمونه" icon={<WalletCards className="size-5" />} /><MetricCard label="موجودی قابل مشاهده" value="۸۳٬۴۵۰٬۰۰۰" hint="جمع مقادیر نمونه؛ نه مانده تأییدشده" icon={<Wallet className="size-5" />} /><MetricCard label="نیازمند تطبیق" value="۱" hint="یک حساب با snapshot قدیمی" tone="warning" icon={<Landmark className="size-5" />} /></section>
        {showForm && <SectionCard title="افزودن حساب — پیش‌نمایش فرم" description="ورودی‌ها محلی هستند و ذخیره نمی‌شوند."><div className="grid gap-3 sm:grid-cols-2"><label className="space-y-1 text-sm">نام حساب<Input placeholder="مثلاً حساب پس‌انداز" /></label><label className="space-y-1 text-sm">نوع حساب<select className="h-10 w-full rounded-md border bg-background px-3"><option>بانکی</option><option>نقدی</option><option>کیف پول</option><option>پس‌انداز</option></select></label></div><p className="mt-3 text-xs text-muted-foreground">ثبت حساب پس از تعریف قرارداد و اتصال هسته مالی فعال خواهد شد.</p></SectionCard>}
        <SectionCard title="فهرست حساب‌ها" description="جست‌وجو و فیلتر نوع حساب در داده نمونه">
            <div className="mb-4 flex flex-col gap-3 sm:flex-row"><div className="relative flex-1"><Search className="absolute right-3 top-3 size-4 text-muted-foreground" /><Input value={query} onChange={e => setQuery(e.target.value)} className="pr-9" placeholder="جست‌وجوی نام یا شناسه..." aria-label="جست‌وجوی حساب" /></div><div className="flex flex-wrap gap-2">{['همه', 'بانکی', 'نقدی', 'پس‌انداز', 'کیف پول'].map(x => <Button key={x} size="sm" variant={kind === x ? 'default' : 'outline'} aria-pressed={kind === x} onClick={() => setKind(x)}>{x}</Button>)}</div></div>
            <div className="grid gap-3 md:grid-cols-2">{rows.map(account => <article key={account.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-3"><div className="flex items-center gap-3"><div className="rounded-xl bg-primary/10 p-3 text-primary"><Wallet className="size-5" /></div><div><h3 className="font-semibold">{account.name}</h3><p className="mt-1 text-xs text-muted-foreground">{account.type} · {account.id}</p></div></div><span className="rounded-full bg-muted px-2.5 py-1 text-xs">نمونه</span></div><p className="mt-5 text-2xl font-bold tabular-nums">{account.balance}</p><p className="mt-1 text-xs text-muted-foreground">{account.detail}</p><div className="mt-4 flex justify-between border-t pt-3 text-xs text-muted-foreground"><span>آخرین تطبیق: نامشخص</span><span>جزئیات غیرفعال</span></div></article>)}</div>
            {rows.length === 0 && <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">حسابی با این فیلتر پیدا نشد. فیلترها را تغییر دهید.</p>}
        </SectionCard>
        <SectionCard title="سایر دارایی‌ها" description="نمونه‌ای از دارایی‌های غیرحسابی؛ ارزش‌گذاری و اتصال آن‌ها هنوز تعریف نشده است.">
            <div className="grid gap-3 sm:grid-cols-2">
                {[['سپرده بلندمدت', 'دارایی بانکی', 'ارزش‌گذاری در انتظار تطبیق'], ['دارایی شخصی', 'دارایی غیرنقدی', 'مقدار نمونه ثبت نشده']].map(([name, type, detail]) => <div key={name} className="rounded-xl border p-4"><div className="flex items-center justify-between gap-2"><p className="font-medium">{name}</p><span className="rounded-full bg-muted px-2 py-1 text-xs">{type}</span></div><p className="mt-4 text-sm text-muted-foreground">{detail}</p><p className="mt-2 text-xs text-muted-foreground">جزئیات و ارزش روز پس از تصمیم‌گیری هسته مالی قابل نمایش است.</p></div>)}
            </div>
        </SectionCard>
    </FinanceShell>;
}
