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
    const [pendingParty, setPendingParty] = useState<Party | null>(null);
    const [pendingStatus, setPendingStatus] = useState<Party | null>(null);
    const [notice, setNotice] = useState('تمام اطلاعات طرف حساب‌ها نمونه‌اند و فقط پس از تأیید محلی به فهرست اضافه می‌شوند.');
    const filtered = useMemo(() => matchesSampleStatus(rows, query, status, (row) => [row.id, row.name, row.kind, row.phone].join(' ')), [rows, query, status]);

    function saveParty(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!name.trim()) { setNotice('نام طرف حساب را وارد کنید.'); return; }
        const item: Party = { id: 'P-NEW-' + (rows.length + 1), name: name.trim(), kind, phone: phone.trim() || 'ثبت نشده', status: 'فعال', balance: 'بدون مانده نمونه' };
        setPendingParty(item);
        setName(''); setPhone(''); setShowForm(false);
        setNotice('پیش‌نویس طرف حساب آماده بازبینی است و هنوز به فهرست اضافه نشده است.');
    }

    function requestStatusChange(party: Party) {
        setPendingStatus(party);
    }

    function confirmNewParty() {
        if (!pendingParty) return;
        setRows((current) => [pendingParty, ...current]);
        setSelected(pendingParty);
        setNotice('طرف حساب نمونه پس از تأیید به فهرست محلی افزوده شد؛ ذخیره سروری انجام نشد.');
        setPendingParty(null);
    }

    function confirmStatusChange() {
        if (!pendingStatus) return;
        const next = { ...pendingStatus, status: pendingStatus.status === 'فعال' ? 'غیرفعال' : 'فعال' };
        setRows((current) => current.map((row) => row.id === next.id ? next : row));
        setSelected(next);
        setNotice('وضعیت طرف حساب فقط در نمونه محلی تغییر کرد؛ ذخیره سروری انجام نشد.');
        setPendingStatus(null);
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
                            <div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit"><Save className="ml-2 size-4" />بازبینی طرف حساب</Button></div>
                        </form> : null}
                        {pendingParty ? <Card className="border-primary/40">
                            <CardHeader><CardTitle>بازبینی طرف حساب جدید</CardTitle><CardDescription>پیش از افزودن به فهرست نمونه، اطلاعات را بررسی کنید.</CardDescription></CardHeader>
                            <CardContent className="space-y-3">
                                <div className="grid gap-3 sm:grid-cols-3 text-sm">
                                    <div><p className="text-muted-foreground">نام</p><p className="font-medium">{pendingParty.name}</p></div>
                                    <div><p className="text-muted-foreground">نوع</p><p className="font-medium">{pendingParty.kind}</p></div>
                                    <div><p className="text-muted-foreground">تلفن نمونه</p><p className="font-medium">{pendingParty.phone}</p></div>
                                </div>
                                <div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => { setPendingParty(null); setNotice('پیش‌نویس طرف حساب لغو شد.'); }}>انصراف از پیش‌نویس</Button><Button onClick={confirmNewParty}>تأیید و افزودن محلی</Button></div>
                            </CardContent>
                        </Card> : null}
                        <DataTable rows={filtered} onSelect={setSelected} selectedId={selected?.id} columns={[
                            { key: 'id', label: 'شناسه' }, { key: 'name', label: 'نام' }, { key: 'kind', label: 'نوع' },
                            { key: 'phone', label: 'تلفن' }, { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                        ]} />
                    </CardContent>
                </Card>
                <DetailPanel title="جزئیات طرف حساب" open={Boolean(selected)} onClose={() => { setSelected(null); setPendingStatus(null); }}>
                    {selected ? <div className="grid gap-5 lg:grid-cols-2">
                        <div className="space-y-3 text-sm"><p><b>{selected.name}</b></p><p>شناسه: {selected.id}</p><p>نوع: {selected.kind}</p><p>تلفن: {selected.phone}</p><p>مانده: {selected.balance}</p><p>وضعیت: <StatusBadge status={selected.status} /></p><Button size="sm" variant="outline" onClick={() => requestStatusChange(selected)}>درخواست تغییر وضعیت</Button>
                            {pendingStatus?.id === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تغییر وضعیت طرف حساب">
                                <p className="text-sm">وضعیت «{selected.name}» از «{selected.status}» به «{selected.status === 'فعال' ? 'غیرفعال' : 'فعال'}» تغییر کند؟</p>
                                <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmStatusChange}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingStatus(null)}>انصراف</Button></div>
                            </div> : null}</div>
                        <div><h4 className="mb-3 text-sm font-semibold">تاریخچه تعاملات نمونه</h4><Timeline items={[{ title: 'ثبت در فهرست', detail: 'ایجاد رکورد نمایشی', time: 'امروز · ۰۹:۳۰' }, { title: 'تعامل خرید / فروش', detail: 'یک رویداد نمونه برای نمایش تاریخچه', time: 'دیروز · ۱۵:۰۰' }]} /></div>
                    </div> : null}
                </DetailPanel>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
PartiesPage.layout = { breadcrumbs: [{ title: 'طرف حساب‌ها' }] };
