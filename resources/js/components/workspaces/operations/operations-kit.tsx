import { Link } from '@inertiajs/react';
import { type ReactNode } from 'react';
import {
    Activity, Boxes, ChevronLeft, CircleDot, LayoutDashboard,
    PackageSearch, ReceiptText, ShoppingBag, ShoppingCart, Users, Wallet, X,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

export type OpsRow = object;
export type TableColumn<T extends object> = { key: keyof T & string; label: string; render?: (row: T) => ReactNode };

export const operationsNav = [
    { key: 'index', label: 'نمای کلی', href: '/workspaces/operations', icon: LayoutDashboard },
    { key: 'parties', label: 'طرف حساب‌ها', href: '/workspaces/operations/parties', icon: Users },
    { key: 'catalog', label: 'کالا و خدمات', href: '/workspaces/operations/catalog', icon: PackageSearch },
    { key: 'inventory', label: 'انبار', href: '/workspaces/operations/inventory', icon: Boxes },
    { key: 'purchasing', label: 'خرید', href: '/workspaces/operations/purchasing', icon: ShoppingCart },
    { key: 'sales', label: 'فروش', href: '/workspaces/operations/sales', icon: ShoppingBag },
    { key: 'pos', label: 'فروش سریع', href: '/workspaces/operations/pos', icon: ReceiptText },
    { key: 'cash-register', label: 'صندوق و شیفت', href: '/workspaces/operations/cash-register', icon: Wallet },
];

export function OperationsShell({ active, title, description, children }: { active: string; title: string; description: string; children: ReactNode }) {
    return (
        <div dir="rtl" className="min-w-0 space-y-6 pb-10">
            <header className="space-y-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-bold tracking-tight">{title}</h1>
                            <Badge variant="secondary">نمونه نمایشی</Badge>
                        </div>
                        <p className="max-w-3xl text-sm text-muted-foreground">{description}</p>
                    </div>
                    <span className="inline-flex items-center gap-2 self-start rounded-lg border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                        <CircleDot className="size-3 text-amber-600" /> داده ساختگی · بدون اتصال عملیاتی
                    </span>
                </div>
                <nav aria-label="ناوبری عملیات مشترک" className="flex gap-1 overflow-x-auto rounded-xl border bg-card p-1">
                    {operationsNav.map((item) => {
                        const Icon = item.icon;
                        const selected = active === item.key;
                        return (
                            <Link key={item.key} href={item.href} aria-current={selected ? 'page' : undefined}
                                className={`inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${selected ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}>
                                <Icon className="size-4" />{item.label}
                            </Link>
                        );
                    })}
                </nav>
                <div role="note" className="rounded-lg border border-dashed bg-muted/30 px-3 py-2 text-xs text-muted-foreground">
                    این محیط صرفاً Prototype است. فرم‌ها و تغییر وضعیت‌ها فقط در حافظه همین صفحه اثر دارند؛ مسیرهای ناوبری پیشنهادی‌اند و هنوز Route واقعی ندارند.
                </div>
            </header>
            {children}
        </div>
    );
}

const statusVariant: Record<string, 'default' | 'secondary' | 'outline' | 'destructive'> = {
    فعال: 'default', تکمیل‌شده: 'default', ثبت‌شده: 'default', باز: 'default',
    غیرفعال: 'secondary', پیش‌نویس: 'secondary', بسته: 'secondary',
    'در انتظار': 'outline', 'در حال دریافت': 'outline', کمبود: 'destructive', لغوشده: 'destructive',
};
export function StatusBadge({ status }: { status: string }) {
    return <Badge variant={statusVariant[status] ?? 'outline'}>{status}</Badge>;
}

export function MetricCard({ title, value, hint, icon, tone = 'default' }: { title: string; value: string | number; hint: string; icon: ReactNode; tone?: 'default' | 'warning' }) {
    return (
        <Card className={tone === 'warning' ? 'border-amber-500/40' : undefined}>
            <CardContent className="flex items-start justify-between gap-3 p-4 sm:p-5">
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-2 text-2xl font-bold tabular-nums">{value}</p>
                    <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
                </div>
                <div className={`rounded-xl p-2.5 ${tone === 'warning' ? 'bg-amber-500/10 text-amber-700' : 'bg-primary/10 text-primary'}`}>{icon}</div>
            </CardContent>
        </Card>
    );
}

export function FilterBar({ query, onQueryChange, status, onStatusChange, placeholder = 'جست‌وجو در داده‌های نمونه...' }: { query: string; onQueryChange: (value: string) => void; status: string; onStatusChange: (value: string) => void; placeholder?: string }) {
    return (
        <div className="flex flex-col gap-2 sm:flex-row">
            <label className="min-w-0 flex-1"><span className="sr-only">جست‌وجو</span><Input value={query} onChange={(event) => onQueryChange(event.target.value)} placeholder={placeholder} /></label>
            <label className="sm:w-48"><span className="sr-only">فیلتر وضعیت</span>
                <select value={status} onChange={(event) => onStatusChange(event.target.value)} className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <option value="همه">همه وضعیت‌ها</option>
                    {['فعال', 'غیرفعال', 'پیش‌نویس', 'در انتظار', 'ثبت‌شده', 'تکمیل‌شده', 'لغوشده', 'مرجوعی نمونه', 'کمبود', 'باز', 'بسته', 'در حال دریافت'].map((item) => <option key={item}>{item}</option>)}
                </select>
            </label>
        </div>
    );
}

export function DataTable<T extends object>({ columns, rows, onSelect, selectedId, idKey = 'id' as keyof T & string, emptyTitle = 'داده‌ای برای نمایش نیست' }: { columns: TableColumn<T>[]; rows: T[]; onSelect?: (row: T) => void; selectedId?: string | number; idKey?: keyof T & string; emptyTitle?: string }) {
    if (!rows.length) return <EmptyState title={emptyTitle} description="فیلترها را تغییر دهید یا داده نمایشی تازه‌ای اضافه کنید." />;
    return (
        <div className="overflow-hidden rounded-xl border">
            <div className="hidden overflow-x-auto md:block">
                <table className="w-full min-w-[620px] text-right text-sm">
                    <thead className="bg-muted/60 text-xs text-muted-foreground"><tr>{columns.map((column) => <th key={column.key} scope="col" className="whitespace-nowrap px-4 py-3 font-medium">{column.label}</th>)}</tr></thead>
                    <tbody className="divide-y">
                        {rows.map((row, index) => (
                            <tr key={String(row[idKey] ?? index)} onClick={onSelect ? () => onSelect(row) : undefined}
                                onKeyDown={onSelect ? (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); onSelect(row); } } : undefined}
                                tabIndex={onSelect ? 0 : undefined}
                                className={`${onSelect ? 'cursor-pointer hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring' : ''} ${selectedId !== undefined && row[idKey] === selectedId ? 'bg-primary/5' : ''}`}>
                                {columns.map((column) => <td key={column.key} className="whitespace-nowrap px-4 py-3">{column.render ? column.render(row) : String(row[column.key] ?? '—')}</td>)}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="divide-y md:hidden">
                {rows.map((row, index) => (
                    <button type="button" key={String(row[idKey] ?? index)} onClick={onSelect ? () => onSelect(row) : undefined} disabled={!onSelect}
                        className="block w-full space-y-2 p-4 text-right disabled:cursor-default focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring">
                        <div className="flex items-center justify-between gap-3"><strong>{(columns[0] ? String(row[columns[0].key] ?? '—') : '—')}</strong><ChevronLeft className="size-4 text-muted-foreground" /></div>
                        <div className="grid grid-cols-2 gap-2 text-xs text-muted-foreground">{columns.slice(1).map((column) => <span key={column.key}>{column.label}: {column.render ? column.render(row) : String(row[column.key] ?? '—')}</span>)}</div>
                    </button>
                ))}
            </div>
        </div>
    );
}

export function EmptyState({ title, description, action }: { title: string; description: string; action?: ReactNode }) {
    return <div className="flex flex-col items-center rounded-xl border border-dashed px-5 py-12 text-center"><PackageSearch className="mb-3 size-9 text-muted-foreground" /><h3 className="font-semibold">{title}</h3><p className="mt-1 max-w-md text-sm text-muted-foreground">{description}</p>{action ? <div className="mt-4">{action}</div> : null}</div>;
}

export function ConfirmDialog({ open, title, description, confirmLabel = 'تأیید نمایشی', onConfirm, onCancel }: { open: boolean; title: string; description: string; confirmLabel?: string; onConfirm: () => void; onCancel: () => void }) {
    if (!open) return null;
    return <div className="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onCancel(); }}>
        <section role="dialog" aria-modal="true" aria-labelledby="ops-confirm-title" className="w-full max-w-md space-y-4 rounded-xl border bg-background p-5 shadow-xl">
            <div className="flex items-start justify-between gap-3"><h2 id="ops-confirm-title" className="font-semibold">{title}</h2><button type="button" aria-label="بستن" onClick={onCancel} className="rounded-md p-1 focus-visible:ring-2 focus-visible:ring-ring"><X className="size-4" /></button></div>
            <p className="text-sm text-muted-foreground">{description}</p><div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={onCancel}>انصراف</Button><Button onClick={onConfirm}>{confirmLabel}</Button></div>
        </section>
    </div>;
}

export function DetailPanel({ title, open, onClose, children }: { title: string; open: boolean; onClose: () => void; children: ReactNode }) {
    if (!open) return null;
    return <aside aria-label={title} className="rounded-xl border bg-card p-4 sm:p-5"><div className="mb-4 flex items-center justify-between gap-3"><h3 className="font-semibold">{title}</h3><Button size="sm" variant="ghost" onClick={onClose}>بستن <X className="size-4" /></Button></div>{children}</aside>;
}

export function FormSection({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return <section className="space-y-3 rounded-xl border p-4 sm:p-5"><div><h3 className="font-semibold">{title}</h3>{description ? <p className="mt-1 text-xs text-muted-foreground">{description}</p> : null}</div><div className="grid gap-3 sm:grid-cols-2">{children}</div></section>;
}

export function Timeline({ items }: { items: { title: string; detail: string; time: string }[] }) {
    return <ol className="space-y-4">{items.map((item, index) => <li key={index} className="relative flex gap-3"><span className="mt-1 flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"><Activity className="size-3.5" /></span><div className="min-w-0"><p className="text-sm font-medium">{item.title}</p><p className="text-xs text-muted-foreground">{item.detail}</p><time className="text-xs text-muted-foreground">{item.time}</time></div></li>)}</ol>;
}

export function SummaryPanel({ title, rows }: { title: string; rows: { label: string; value: ReactNode }[] }) {
    return <Card><CardHeader className="pb-3"><CardTitle className="text-base">{title}</CardTitle></CardHeader><CardContent className="space-y-3">{rows.map((row) => <div key={row.label} className="flex items-center justify-between gap-3 border-b pb-2 last:border-0 last:pb-0"><span className="text-sm text-muted-foreground">{row.label}</span><strong className="text-sm">{row.value}</strong></div>)}</CardContent></Card>;
}

export const sampleParties = [
    { id: 'P-104', name: 'فروشگاه سپهر', kind: 'مشتری', phone: '۰۹۱۲۱۲۳۴۵۶۷', status: 'فعال', balance: 'نمایشی: ۱۲۵' },
    { id: 'P-105', name: 'تأمین‌کننده آریا', kind: 'تأمین‌کننده', phone: '۰۹۳۵۱۲۳۴۵۶۷', status: 'فعال', balance: 'نمایشی: ۰' },
    { id: 'P-106', name: 'مجموعه باران', kind: 'مشتری و تأمین‌کننده', phone: '۰۹۱۰۱۲۳۴۵۶۷', status: 'غیرفعال', balance: 'نمایشی: ۴۸' },
    { id: 'P-107', name: 'پخش پارس', kind: 'تأمین‌کننده', phone: '۰۹۹۰۱۲۳۴۵۶۷', status: 'فعال', balance: 'نمایشی: ۲۱۰' },
];
export const sampleProducts = [
    { id: 'SKU-1001', name: 'کالای نمونه A', category: 'کالای مصرفی', unit: 'عدد', price: 125, stock: 18, status: 'فعال', variants: '۲ تنوع' },
    { id: 'SKU-1002', name: 'خدمت نصب', category: 'خدمات', unit: 'سرویس', price: 240, stock: 0, status: 'فعال', variants: 'بدون تنوع' },
    { id: 'SKU-1003', name: 'کالای نمونه B', category: 'لوازم جانبی', unit: 'بسته', price: 85, stock: 4, status: 'کمبود', variants: '۳ تنوع' },
    { id: 'SKU-1004', name: 'کالای نمونه C', category: 'کالای مصرفی', unit: 'عدد', price: 60, stock: 32, status: 'غیرفعال', variants: 'بدون تنوع' },
];
export const sampleInventory = [
    { id: 'MOV-201', product: 'کالای نمونه A', warehouse: 'انبار مرکزی', direction: 'ورود', quantity: 12, reason: 'رسید خرید', time: 'امروز · ۱۰:۱۵', status: 'ثبت‌شده' },
    { id: 'MOV-202', product: 'کالای نمونه B', warehouse: 'انبار شعبه ۱', direction: 'خروج', quantity: 3, reason: 'مصرف نمونه', time: 'امروز · ۱۱:۲۰', status: 'ثبت‌شده' },
    { id: 'MOV-203', product: 'کالای نمونه C', warehouse: 'انبار مرکزی', direction: 'انتقال', quantity: 8, reason: 'انتقال نمایشی', time: 'دیروز · ۱۵:۴۰', status: 'در انتظار' },
];
export const samplePurchases = [
    { id: 'PO-2401', supplier: 'تأمین‌کننده آریا', date: 'امروز', items: 4, total: 1480, status: 'در حال دریافت' },
    { id: 'PO-2402', supplier: 'پخش پارس', date: 'دیروز', items: 2, total: 760, status: 'تکمیل‌شده' },
    { id: 'PO-2403', supplier: 'تأمین‌کننده آریا', date: '۲ روز قبل', items: 3, total: 920, status: 'پیش‌نویس' },
];
export const sampleSales = [
    { id: 'SO-5101', customer: 'فروشگاه سپهر', date: 'امروز · ۱۲:۱۰', items: 3, total: 620, status: 'ثبت‌شده' },
    { id: 'SO-5102', customer: 'مشتری حضوری', date: 'امروز · ۱۱:۴۰', items: 2, total: 310, status: 'تکمیل‌شده' },
    { id: 'SO-5103', customer: 'مجموعه باران', date: 'دیروز', items: 5, total: 1140, status: 'لغوشده' },
];
export const sampleShifts = [
    { id: 'SH-071', operator: 'کاربر نمونه ۱', opened: 'امروز · ۰۸:۰۰', opening: 500, incoming: 320, outgoing: 80, status: 'باز' },
    { id: 'SH-070', operator: 'کاربر نمونه ۲', opened: 'دیروز · ۰۸:۱۰', opening: 450, incoming: 620, outgoing: 140, status: 'بسته' },
];

export function matchesSampleStatus<T extends { status: string }>(rows: T[], query: string, status: string, textOf: (row: T) => string) {
    const normalized = query.trim().toLocaleLowerCase('fa');
    return rows.filter((row) => (status === 'همه' || row.status === status) && (!normalized || textOf(row).toLocaleLowerCase('fa').includes(normalized)));
}
export function sampleAmount(value: number) {
    return value.toLocaleString('fa-IR') + ' واحد نمونه';
}
export function SamplePageNote() {
    return <p className="text-xs text-muted-foreground">مبالغ، شناسه‌ها، تاریخ‌ها و اشخاص این صفحه داده‌های ساختگی هستند و بیانگر ارز، مالیات یا سیاست تجاری واقعی نیستند.</p>;
}
