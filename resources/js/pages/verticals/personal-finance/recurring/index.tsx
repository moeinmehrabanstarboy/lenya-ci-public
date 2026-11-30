import { useMemo, useState, type FormEvent } from 'react';
import { CalendarClock, CirclePause, CirclePlay, Plus, RotateCcw, Search } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { FinanceShell, SectionCard } from '@/components/verticals/personal-finance/finance-kit';

type RuleKind = 'هزینه' | 'درآمد' | 'انتقال';
type Cadence = 'هفتگی' | 'هر دو هفته' | 'ماهانه' | 'سالانه';
type RuleStatus = 'فعال' | 'مکث‌شده' | 'نیازمند بررسی';
type Rule = { id: string; title: string; kind: RuleKind; cadence: Cadence; amount: string; next: string; status: RuleStatus };
type PendingAction = { ruleId: string; action: 'pause' | 'resume' | 'review' };

const initialRules: Rule[] = [
    { id: 'RR-001', title: 'اشتراک اینترنت', kind: 'هزینه', cadence: 'ماهانه', amount: '۶۵۰٬۰۰۰', next: '۰۳ آذر', status: 'فعال' },
    { id: 'RR-002', title: 'واریز پس‌انداز', kind: 'انتقال', cadence: 'ماهانه', amount: '۲٬۰۰۰٬۰۰۰', next: '۰۵ آذر', status: 'مکث‌شده' },
    { id: 'RR-003', title: 'دریافت درآمد پروژه', kind: 'درآمد', cadence: 'هر دو هفته', amount: '۱۲٬۰۰۰٬۰۰۰', next: '۰۸ آذر', status: 'نیازمند بررسی' },
];
const statusVariant: Record<RuleStatus, 'secondary' | 'outline' | 'destructive'> = {
    فعال: 'secondary', 'مکث‌شده': 'outline', 'نیازمند بررسی': 'destructive',
};
const emptyDraft = { title: '', kind: 'هزینه' as RuleKind, cadence: 'ماهانه' as Cadence, amount: '', next: '' };

export default function PersonalFinanceRecurring() {
    const [rules, setRules] = useState(initialRules);
    const [query, setQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState<'همه' | RuleStatus>('همه');
    const [formOpen, setFormOpen] = useState(false);
    const [draft, setDraft] = useState(emptyDraft);
    const [pendingRule, setPendingRule] = useState<Rule | null>(null);
    const [pendingAction, setPendingAction] = useState<PendingAction | null>(null);
    const [notice, setNotice] = useState('این صفحه فقط سناریوی محلی را نمایش می‌دهد؛ هیچ پرداخت یا انتقالی زمان‌بندی یا اجرا نمی‌شود.');
    const [nextId, setNextId] = useState(4);

    const visibleRules = useMemo(() => {
        const normalized = query.trim().toLocaleLowerCase();
        return rules.filter((rule) => {
            const matchesQuery = !normalized || [rule.id, rule.title, rule.kind, rule.cadence]
                .some((value) => value.toLocaleLowerCase().includes(normalized));
            return matchesQuery && (statusFilter === 'همه' || rule.status === statusFilter);
        });
    }, [query, rules, statusFilter]);

    const activeCount = rules.filter((rule) => rule.status === 'فعال').length;
    const reviewCount = rules.filter((rule) => rule.status === 'نیازمند بررسی').length;
    const nextExpense = rules.find((rule) => rule.kind === 'هزینه' && rule.status === 'فعال');
    const actionRule = pendingAction ? rules.find((rule) => rule.id === pendingAction.ruleId) : undefined;

    const prepareCreate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = Number(draft.amount);
        if (!draft.title.trim() || !Number.isFinite(value) || value <= 0 || !draft.next) {
            setNotice('عنوان، مقدار مثبت و تاریخ رویداد بعدی را کامل کنید.');
            return;
        }
        setPendingRule({
            id: 'RR-' + String(nextId).padStart(3, '0'),
            title: draft.title.trim(),
            kind: draft.kind,
            cadence: draft.cadence,
            amount: new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 }).format(value),
            next: new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium' }).format(new Date(draft.next + 'T12:00:00')),
            status: 'مکث‌شده',
        });
        setNotice('پیش‌نویس قانون نمونه آماده بازبینی است؛ هنوز به فهرست اضافه نشده است.');
    };

    const confirmCreate = () => {
        if (!pendingRule) return;
        setRules((current) => [pendingRule, ...current]);
        setNextId((current) => current + 1);
        setPendingRule(null);
        setDraft(emptyDraft);
        setFormOpen(false);
        setStatusFilter('همه');
        setQuery('');
        setNotice('قانون نمونه به همین صفحه اضافه شد و در وضعیت مکث قرار گرفت؛ هیچ پرداخت یا انتقالی ثبت نشد.');
    };

    const confirmAction = () => {
        if (!pendingAction) return;
        setRules((current) => current.map((rule) => {
            if (rule.id !== pendingAction.ruleId) return rule;
            if (pendingAction.action === 'pause') return { ...rule, status: 'مکث‌شده' };
            if (pendingAction.action === 'resume') return { ...rule, status: 'فعال' };
            return { ...rule, status: 'مکث‌شده' };
        }));
        setNotice(pendingAction.action === 'pause'
            ? 'قانون نمونه مکث شد؛ زمان‌بندی واقعی وجود ندارد.'
            : pendingAction.action === 'resume'
                ? 'قانون نمونه در فهرست فعال شد؛ این کار هیچ پرداختی را اجرا نمی‌کند.'
                : 'بازبینی نمونه انجام شد و قانون در وضعیت مکث باقی ماند.');
        setPendingAction(null);
    };

    const resetDemo = () => {
        setRules(initialRules);
        setQuery('');
        setStatusFilter('همه');
        setFormOpen(false);
        setDraft(emptyDraft);
        setPendingRule(null);
        setPendingAction(null);
        setNextId(4);
        setNotice('سناریوی محلی به داده‌های نمونه اولیه بازگشت.');
    };

    return (
        <FinanceShell
            title="تراکنش‌های تکرارشونده"
            subtitle="تعهدات دوره‌ای را مرور کنید و وضعیت نمونه آن‌ها را مدیریت کنید."
            active="/personal-finance/recurring"
            actions={<>
                <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button>
                <Button onClick={() => { setFormOpen((value) => !value); setPendingRule(null); setPendingAction(null); }}>
                    <Plus className="size-4" /> قانون جدید
                </Button>
            </>}
        >
            <div role="note" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                <strong className="font-semibold text-foreground">محیط نمونه:</strong> قوانین فقط در حافظه همین صفحه تغییر می‌کنند. فعال‌کردن یک قانون به معنی پرداخت خودکار نیست؛ هیچ زمان‌بند، درخواست بانکی، انتقال، ثبت دفترکل یا ذخیره دائمی در این صفحه وجود ندارد.
            </div>
            <div role="status" aria-live="polite" className="rounded-lg border px-4 py-3 text-sm text-muted-foreground">{notice}</div>

            <section className="grid gap-3 sm:grid-cols-3" aria-label="خلاصه قوانین تکرارشونده">
                <div className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">قوانین فعال نمونه</p><p className="mt-2 text-2xl font-bold tabular-nums">{activeCount}</p><p className="mt-1 text-xs text-muted-foreground">بدون اجرای خودکار</p></div>
                <div className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">هزینه دوره‌ای بعدی</p><p className="mt-2 text-xl font-bold tabular-nums">{nextExpense ? nextExpense.amount : '—'}</p><p className="mt-1 text-xs text-muted-foreground">{nextExpense ? nextExpense.next + ' · مقدار نمونه' : 'هزینه فعالی وجود ندارد'}</p></div>
                <div className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">نیازمند بررسی</p><p className="mt-2 text-2xl font-bold tabular-nums">{reviewCount}</p><p className="mt-1 text-xs text-muted-foreground">پیش از هر تصمیم کاربر</p></div>
            </section>

            {formOpen && !pendingRule && (
                <SectionCard title="تعریف قانون نمونه" description="قانون جدید ابتدا در حالت مکث ایجاد می‌شود؛ حساب، مجوز و زمان‌بندی واقعی در این نمونه وجود ندارد.">
                    <form onSubmit={prepareCreate} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <label className="grid gap-1.5 text-sm font-medium">عنوان
                            <Input value={draft.title} maxLength={120} required onChange={(event) => setDraft((current) => ({ ...current, title: event.target.value }))} placeholder="مثلاً اشتراک ماهانه" />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">نوع
                            <select className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" value={draft.kind} onChange={(event) => setDraft((current) => ({ ...current, kind: event.target.value as RuleKind }))}>
                                <option value="هزینه">هزینه</option><option value="درآمد">درآمد</option><option value="انتقال">انتقال</option>
                            </select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">تناوب
                            <select className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" value={draft.cadence} onChange={(event) => setDraft((current) => ({ ...current, cadence: event.target.value as Cadence }))}>
                                <option value="هفتگی">هفتگی</option><option value="هر دو هفته">هر دو هفته</option><option value="ماهانه">ماهانه</option><option value="سالانه">سالانه</option>
                            </select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">مقدار نمونه
                            <Input type="number" inputMode="decimal" min="0.01" step="0.01" required value={draft.amount} onChange={(event) => setDraft((current) => ({ ...current, amount: event.target.value }))} placeholder="0.00" />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">تاریخ بعدی
                            <Input type="date" required value={draft.next} onChange={(event) => setDraft((current) => ({ ...current, next: event.target.value }))} />
                        </label>
                        <div className="flex items-end gap-2"><Button type="submit">بازبینی قانون</Button><Button type="button" variant="outline" onClick={() => { setFormOpen(false); setPendingRule(null); }}>انصراف</Button></div>
                    </form>
                </SectionCard>
            )}

            {pendingRule && (
                <SectionCard title="بازبینی قانون جدید" description="قانون پس از تأیید فقط به فهرست محلی اضافه می‌شود و مکث می‌ماند.">
                    <dl className="grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-3">
                        <div><dt className="text-muted-foreground">عنوان</dt><dd className="mt-1 font-semibold">{pendingRule.title}</dd></div>
                        <div><dt className="text-muted-foreground">نوع و تناوب</dt><dd className="mt-1 font-semibold">{pendingRule.kind} · {pendingRule.cadence}</dd></div>
                        <div><dt className="text-muted-foreground">مقدار</dt><dd className="mt-1 font-semibold tabular-nums">{pendingRule.amount} · واحد نامشخص</dd></div>
                        <div><dt className="text-muted-foreground">موعد بعدی</dt><dd className="mt-1 font-semibold">{pendingRule.next}</dd></div>
                        <div><dt className="text-muted-foreground">وضعیت اولیه</dt><dd className="mt-1"><Badge variant="outline">مکث‌شده</Badge></dd></div>
                    </dl>
                    <div className="mt-4 flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => setPendingRule(null)}>بازگشت به فرم</Button><Button onClick={confirmCreate}>تأیید افزودن نمونه</Button></div>
                </SectionCard>
            )}

            {pendingAction && actionRule && (
                <SectionCard title="تأیید تغییر وضعیت نمونه" description="این تأیید فقط وضعیت محلی را عوض می‌کند و هیچ عملیات مالی انجام نمی‌دهد.">
                    <p className="text-sm">
                        {pendingAction.action === 'pause'
                            ? 'قانون «' + actionRule.title + '» در نمونه مکث شود؟'
                            : pendingAction.action === 'resume'
                                ? 'قانون «' + actionRule.title + '» در فهرست نمونه فعال شود؟'
                                : 'قانون «' + actionRule.title + '» بازبینی‌شده علامت‌گذاری شود؟ وضعیت آن مکث باقی می‌ماند.'}
                    </p>
                    <div className="mt-4 flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => setPendingAction(null)}>انصراف</Button><Button onClick={confirmAction}>تأیید تغییر نمونه</Button></div>
                </SectionCard>
            )}

            <SectionCard title="قواعد دوره‌ای" description="جست‌وجو و فیلتر فقط روی داده‌های نمونه همین صفحه اعمال می‌شود.">
                <div className="mb-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px]">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><Input aria-label="جست‌وجوی قانون تکرارشونده" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="عنوان، شناسه، نوع یا تناوب..." className="pr-9" /></div>
                    <select aria-label="فیلتر وضعیت قانون" className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" value={statusFilter} onChange={(event) => setStatusFilter(event.target.value as 'همه' | RuleStatus)}>
                        <option value="همه">همه وضعیت‌ها</option><option value="فعال">فعال</option><option value="مکث‌شده">مکث‌شده</option><option value="نیازمند بررسی">نیازمند بررسی</option>
                    </select>
                </div>
                {visibleRules.length ? (
                    <div className="grid gap-3 lg:grid-cols-2">
                        {visibleRules.map((rule) => (
                            <article key={rule.id} className="min-w-0 rounded-xl border p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0"><div className="flex flex-wrap items-center gap-2"><h3 className="font-semibold">{rule.title}</h3><Badge variant={statusVariant[rule.status]}>{rule.status}</Badge></div><p className="mt-1 text-xs text-muted-foreground"><span dir="ltr">{rule.id}</span> · {rule.kind} · {rule.cadence}</p></div>
                                    <CalendarClock className="size-5 shrink-0 text-muted-foreground" />
                                </div>
                                <div className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-muted/30 p-3 text-sm">
                                    <div><p className="text-xs text-muted-foreground">مقدار</p><p className="mt-1 font-semibold tabular-nums">{rule.amount}</p></div>
                                    <div><p className="text-xs text-muted-foreground">موعد بعدی نمونه</p><p className="mt-1 font-semibold">{rule.next}</p></div>
                                </div>
                                <div className="mt-4 flex flex-wrap justify-end gap-2">
                                    {rule.status === 'فعال' && <Button size="sm" variant="outline" disabled={Boolean(pendingAction)} onClick={() => setPendingAction({ ruleId: rule.id, action: 'pause' })}><CirclePause className="size-4" /> مکث</Button>}
                                    {rule.status === 'مکث‌شده' && <Button size="sm" variant="outline" disabled={Boolean(pendingAction)} onClick={() => setPendingAction({ ruleId: rule.id, action: 'resume' })}><CirclePlay className="size-4" /> فعال‌سازی در نمونه</Button>}
                                    {rule.status === 'نیازمند بررسی' && <Button size="sm" variant="outline" disabled={Boolean(pendingAction)} onClick={() => setPendingAction({ ruleId: rule.id, action: 'review' })}>بازبینی نمونه</Button>}
                                </div>
                            </article>
                        ))}
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center">
                        <p className="font-medium">قانونی مطابق جست‌وجو پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا فیلتر وضعیت را تغییر دهید.</p>
                        <Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setStatusFilter('همه'); }}>پاک‌کردن فیلترها</Button>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
