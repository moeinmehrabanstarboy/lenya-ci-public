import { Head } from '@inertiajs/react';
import { Barcode, Package, Plus, Save } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    DataTable, DetailPanel, FilterBar, FormSection, MetricCard, OperationsShell,
    SamplePageNote, StatusBadge, matchesSampleStatus, sampleProducts,
} from '@/components/workspaces/operations/operations-kit';

type Product = { id: string; name: string; category: string; unit: string; price: number; stock: number; status: string; variants: string };

export default function CatalogPage() {
    const [rows, setRows] = useState<Product[]>(sampleProducts);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('همه');
    const [selected, setSelected] = useState<Product | null>(null);
    const [showForm, setShowForm] = useState(false);
    const [name, setName] = useState('');
    const [category, setCategory] = useState('کالای مصرفی');
    const [unit, setUnit] = useState('عدد');
    const [price, setPrice] = useState('100');
    const [notice, setNotice] = useState('');
    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.name, row.category, row.unit].join(' ')), [rows, query, status]);

    function saveProduct(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const parsed = Number(price);
        if (!name.trim() || !Number.isFinite(parsed) || parsed < 0) { setNotice('نام و مبلغ نمونه معتبر وارد کنید.'); return; }
        const item: Product = { id: 'SKU-NEW-' + (rows.length + 1), name: name.trim(), category, unit, price: parsed, stock: 0, status: 'فعال', variants: 'بدون تنوع' };
        setRows((current) => [item, ...current]); setSelected(item); setName(''); setShowForm(false); setNotice('کالا / خدمت به‌صورت محلی به نمونه افزوده شد.');
    }

    return (
        <>
            <Head title="کالا و خدمات" />
            <OperationsShell active="catalog" title="کالا و خدمات" description="کاتالوگ پایه برای اقلام مشترک کسب‌وکارها؛ SKU، بارکد، تنوع و قیمت‌ها صرفاً داده نمایشی‌اند.">
                <section className="grid gap-3 sm:grid-cols-3">
                    <MetricCard title="اقلام نمونه" value={rows.length} hint="کالا و خدمات" icon={<Package className="size-5" />} />
                    <MetricCard title="کالاهای فعال" value={rows.filter((row) => row.status === 'فعال').length} hint="وضعیت نمونه" icon={<Package className="size-5" />} />
                    <MetricCard title="اقلام دارای تنوع" value={rows.filter((row) => row.variants !== 'بدون تنوع').length} hint="تنوع‌های نمایشی" icon={<Barcode className="size-5" />} />
                </section>
                <Card>
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><CardTitle>فهرست کالا و خدمات</CardTitle><CardDescription>جست‌وجو، فیلتر وضعیت، انتخاب ردیف و پیش‌نمایش جزئیات.</CardDescription></div><Button onClick={() => setShowForm((value) => !value)}><Plus className="ml-2 size-4" />قلم جدید</Button></CardHeader>
                    <CardContent className="space-y-4">
                        <FilterBar query={query} onQueryChange={setQuery} status={status} onStatusChange={setStatus} placeholder="نام، SKU، دسته یا واحد..." />
                        {notice ? <p role="status" className="rounded-lg bg-muted px-3 py-2 text-sm">{notice}</p> : null}
                        {showForm ? <form onSubmit={saveProduct} className="space-y-4 rounded-xl border border-dashed p-4">
                            <FormSection title="ایجاد قلم نمایشی" description="قیمت با واحد نامشخص و برای نمایش محاسبات ثبت می‌شود.">
                                <label className="space-y-1 text-sm">نام کالا / خدمت<Input required value={name} onChange={(event) => setName(event.target.value)} /></label>
                                <label className="space-y-1 text-sm">دسته‌بندی<select value={category} onChange={(event) => setCategory(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3"><option>کالای مصرفی</option><option>لوازم جانبی</option><option>خدمات</option></select></label>
                                <label className="space-y-1 text-sm">واحد اندازه‌گیری<Input value={unit} onChange={(event) => setUnit(event.target.value)} required /></label>
                                <label className="space-y-1 text-sm">قیمت نمونه (واحد نامشخص)<Input type="number" min="0" value={price} onChange={(event) => setPrice(event.target.value)} required /></label>
                            </FormSection>
                            <div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit"><Save className="ml-2 size-4" />افزودن محلی</Button></div>
                        </form> : null}
                        <DataTable rows={filtered} onSelect={setSelected} selectedId={selected?.id} columns={[
                            { key: 'id', label: 'SKU / شناسه' }, { key: 'name', label: 'نام' }, { key: 'category', label: 'دسته' }, { key: 'unit', label: 'واحد' },
                            { key: 'price', label: 'قیمت نمونه', render: (row) => Number(row.price).toLocaleString('fa-IR') },
                            { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                        ]} />
                    </CardContent>
                </Card>
                <DetailPanel title="جزئیات قلم" open={Boolean(selected)} onClose={() => setSelected(null)}>
                    {selected ? <div className="grid gap-3 sm:grid-cols-2 text-sm">
                        <p>نام: <b>{selected.name}</b></p><p>شناسه / SKU: {selected.id}</p><p>دسته‌بندی: {selected.category}</p><p>واحد: {selected.unit}</p>
                        <p>قیمت نمونه: {selected.price.toLocaleString('fa-IR')} واحد نامشخص</p><p>موجودی نمونه: {selected.stock}</p><p>تنوع: {selected.variants}</p><p>بارکد: <span className="font-mono">0000000000</span> (ساختگی)</p>
                        <div className="sm:col-span-2"><Button size="sm" variant="outline" onClick={() => { const next = { ...selected, status: selected.status === 'فعال' ? 'غیرفعال' : 'فعال' }; setRows((current) => current.map((row) => row.id === selected.id ? next : row)); setSelected(next); setNotice('وضعیت قلم فقط در نمونه تغییر کرد.'); }}>تغییر وضعیت محلی</Button></div>
                    </div> : null}
                </DetailPanel>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
CatalogPage.layout = { breadcrumbs: [{ title: 'کالا و خدمات' }] };
