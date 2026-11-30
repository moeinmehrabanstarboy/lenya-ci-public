import { Head } from '@inertiajs/react';
import { Plus, Save, Users } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    DataTable, DetailPanel, FilterBar, FormSection, MetricCard, OperationsShell,
    SamplePageNote, StatusBadge, Timeline, matchesSampleStatus, sampleParties,
} from '@/components/workspaces/operations/operations-kit';

type Party = { id: string; name: string; kind: string; phone: string; status: string; balance: string };

export default function PartiesPage() {
    const [rows, setRows] = useState<Party[]>(sampleParties);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('همه');
    const [selected, setSelected] = useState<Party | null>(null);
    const [showForm, setShowForm] = useState(false);
    const [name, setName] = useState('');
    const [phone, setPhone] = useState('');
    const [kind, setKind] = useState('مشتری');
    const [notice, setNotice] = useState('');
    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.name, row.kind, row.phone].join(' ')), [rows, query, status]);

    function saveParty(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!name.trim()) { setNotice('نام طرف حساب را وارد کنید.'); return; }
        const item: Party = { id: 'P-NEW-' + (rows.length + 1), name: name.trim(), kind, phone: phone.trim() || 'ثبت نشده', status: 'فعال', balance: 'بدون مانده نمونه' };
        setRows((current) => [item, ...current]);
        setName(''); setPhone(''); setShowForm(false); setSelected(item); setNotice('طرف حساب فقط به فهرست محلی همین صفحه افزوده شد.');
    }

    function toggleStatus(party: Party) {
        const next = { ...party, status: party.status === 'فعال' ? 'غیرفعال' : 'فعال' };
        setRows((current) => current.map((row) => row.id === party.id ? next : row));
        setSelected(next); setNotice('وضعیت نمونه در حافظه صفحه تغییر کرد؛ ذخیره‌ای انجام نشد.');
    }

    return (
        <>
            <Head title="طرف حساب‌ها" />
            <OperationsShell active="parties" title="طرف حساب‌ها" description="فهرست مشترک مشتریان و تأمین‌کنندگان، همراه با جست‌وجو، وضعیت و تاریخچه تعاملات نمونه.">
                <section className="grid gap-3 sm:grid-cols-3">
                    <MetricCard title="همه طرف حساب‌ها" value={rows.length} hint="رکوردهای نمونه" icon={<Users className="size-5" />} />
                    <MetricCard title="فعال" value={rows.filter((row) => row.status === 'فعال').length} hint="قابل انتخاب در نمونه" icon={<Users className="size-5" />} />
                    <MetricCard title="غیرفعال" value={rows.filter((row) => row.status === 'غیرفعال').length} hint="بدون حذف تاریخچه" icon={<Users className="size-5" />} />
                </section>
                <Card>
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div><CardTitle>فهرست طرف حساب‌ها</CardTitle><CardDescription>برای مشاهده جزئیات، یک ردیف را انتخاب کنید.</CardDescription></div>
                        <Button onClick={() => setShowForm((value) => !value)}><Plus className="ml-2 size-4" />افزودن نمونه</Button>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <FilterBar query={query} onQueryChange={setQuery} status={status} onStatusChange={setStatus} placeholder="نام، شناسه یا تلفن..." />
                        {notice ? <p role="status" className="rounded-lg bg-muted px-3 py-2 text-sm">{notice}</p> : null}
                        {showForm ? <form onSubmit={saveParty} className="space-y-4 rounded-xl border border-dashed p-4">
                            <FormSection title="طرف حساب جدید" description="اطلاعات فقط برای پیش‌نمایش محلی استفاده می‌شوند.">
                                <label className="space-y-1 text-sm">نام / عنوان<Input value={name} onChange={(event) => setName(event.target.value)} required /></label>
                                <label className="space-y-1 text-sm">تلفن نمایشی<Input value={phone} onChange={(event) => setPhone(event.target.value)} /></label>
                                <label className="space-y-1 text-sm">نوع<select value={kind} onChange={(event) => setKind(event.target.value)} className="h-9 w-full rounded-md border bg-background px-3"><option>مشتری</option><option>تأمین‌کننده</option><option>مشتری و تأمین‌کننده</option></select></label>
                            </FormSection>
                            <div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit"><Save className="ml-2 size-4" />افزودن محلی</Button></div>
                        </form> : null}
                        <DataTable rows={filtered} onSelect={setSelected} selectedId={selected?.id} columns={[
                            { key: 'id', label: 'شناسه' }, { key: 'name', label: 'نام' }, { key: 'kind', label: 'نوع' },
                            { key: 'phone', label: 'تلفن' }, { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                        ]} />
                    </CardContent>
                </Card>
                <DetailPanel title="جزئیات طرف حساب" open={Boolean(selected)} onClose={() => setSelected(null)}>
                    {selected ? <div className="grid gap-5 lg:grid-cols-2">
                        <div className="space-y-3 text-sm"><p><b>{selected.name}</b></p><p>شناسه: {selected.id}</p><p>نوع: {selected.kind}</p><p>تلفن: {selected.phone}</p><p>مانده: {selected.balance}</p><p>وضعیت: <StatusBadge status={selected.status} /></p><Button size="sm" variant="outline" onClick={() => toggleStatus(selected)}>تغییر وضعیت محلی</Button></div>
                        <div><h4 className="mb-3 text-sm font-semibold">تاریخچه تعاملات نمونه</h4><Timeline items={[{ title: 'ثبت در فهرست', detail: 'ایجاد رکورد نمایشی', time: 'امروز · ۰۹:۳۰' }, { title: 'تعامل خرید / فروش', detail: 'یک رویداد نمونه برای نمایش تاریخچه', time: 'دیروز · ۱۵:۰۰' }]} /></div>
                    </div> : null}
                </DetailPanel>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
PartiesPage.layout = { breadcrumbs: [{ title: 'طرف حساب‌ها' }] };
