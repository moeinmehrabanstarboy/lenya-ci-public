import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Item = {
    id: number;
    assetId: number;
    assetCode: string;
    assetName: string;
    recordedStatus: string;
    result: 'pending' | 'found' | 'missing';
    observedCondition: string | null;
    observedLocation: string | null;
    observedCustodianName: string | null;
    observedCustodianUserId: number | null;
    notes: string | null;
    revision: number;
    countedAt: string | null;
    counter: string | null;
};
type Event = {
    id: number;
    revision: number;
    type: string;
    payload: Record<string, unknown>;
    createdAt: string | null;
    actor: string;
};
type Props = {
    workspace: { id: number; name: string };
    stocktake: {
        id: number;
        title: string;
        branchId: number;
        branchName: string | null;
        status: 'in_progress' | 'completed' | 'cancelled';
        assetCount: number;
        countedCount: number;
        foundCount: number;
        missingCount: number;
        revision: number;
        startedAt: string | null;
        completedAt: string | null;
        createdBy: string | null;
        notes: string | null;
    };
    items: {
        data: Item[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    events: Event[];
    custodians: { id: number; name: string }[];
    canManage: boolean;
};

function keyForItem(itemId: number): string {
    return `stocktake.item.${itemId}.${Date.now()}.${Math.random().toString(16).slice(2, 10)}`;
}

function statusLabel(status: Item['recordedStatus']): string {
    return ({ active: 'فعال', idle: 'راکد', maintenance: 'در تعمیر', disposed: 'اسقاط‌شده' } as Record<string, string>)[status] ?? status;
}

function resultLabel(result: Item['result']): string {
    return result === 'found' ? 'پیدا شد' : result === 'missing' ? 'پیدا نشد' : 'در انتظار شمارش';
}

function StocktakeItemCard({ item, workspaceId, stocktakeId, canManage, custodians }: {
    item: Item;
    workspaceId: number;
    stocktakeId: number;
    canManage: boolean;
    custodians: { id: number; name: string }[];
}) {
    const form = useForm({
        revision: item.revision,
        result: (item.result === 'pending' ? 'found' : item.result) as 'found' | 'missing',
        observed_condition: (item.observedCondition ?? 'good') as 'good' | 'fair' | 'damaged' | 'maintenance',
        observed_location: item.observedLocation ?? '',
        observed_custodian_user_id: item.observedCustodianUserId ? String(item.observedCustodianUserId) : '',
        notes: item.notes ?? '',
        idempotency_key: keyForItem(item.id),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || form.processing) return;
        form.transform((data) => ({
            ...data,
            observed_custodian_user_id: data.result === 'found' ? data.observed_custodian_user_id || null : null,
            observed_location: data.result === 'found' ? data.observed_location : '',
        }));
        form.patch('/workspaces/' + workspaceId + '/fixed-assets/stocktakes/' + stocktakeId + '/items/' + item.id, {
            preserveScroll: true,
            onSuccess: () => {
                form.setData('revision', item.revision + 1);
                form.setData('idempotency_key', keyForItem(item.id));
            },
        });
    }

    return (
        <article className="rounded-2xl border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{item.assetName}</h3>
                    <p className="mt-1 font-mono text-xs text-muted-foreground">{item.assetCode}</p>
                    <p className="mt-1 text-xs text-muted-foreground">وضعیت ثبت‌شده در ابتدای جلسه: {statusLabel(item.recordedStatus)}</p>
                </div>
                <Badge variant={item.result === 'found' ? 'default' : item.result === 'missing' ? 'destructive' : 'secondary'}>
                    {resultLabel(item.result)}
                </Badge>
            </div>

            {item.countedAt && (
                <p className="mt-3 text-xs text-muted-foreground">
                    آخرین شمارش: {new Date(item.countedAt).toLocaleString('fa-IR')} · {item.counter ?? 'نامشخص'}
                </p>
            )}

            {canManage && (
                <form onSubmit={submit} className="mt-4 space-y-3 border-t pt-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor={'stocktake-result-' + item.id}>نتیجه</Label>
                            <select
                                id={'stocktake-result-' + item.id}
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={form.data.result}
                                onChange={(event) => form.setData('result', event.target.value as 'found' | 'missing')}
                            >
                                <option value="found">دارایی پیدا شد</option>
                                <option value="missing">دارایی پیدا نشد</option>
                            </select>
                            <InputError message={form.errors.result} />
                        </div>
                        {form.data.result === 'found' && (
                            <div className="space-y-1.5">
                                <Label htmlFor={'stocktake-condition-' + item.id}>وضعیت مشاهده‌شده</Label>
                                <select
                                    id={'stocktake-condition-' + item.id}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.observed_condition}
                                    onChange={(event) => form.setData('observed_condition', event.target.value as 'good' | 'fair' | 'damaged' | 'maintenance')}
                                >
                                    <option value="good">سالم</option>
                                    <option value="fair">کارکرده</option>
                                    <option value="damaged">آسیب‌دیده</option>
                                    <option value="maintenance">نیازمند تعمیر</option>
                                </select>
                                <InputError message={form.errors.observed_condition} />
                            </div>
                        )}
                        {form.data.result === 'found' && (
                            <div className="space-y-1.5">
                                <Label htmlFor={'stocktake-location-' + item.id}>محل مشاهده‌شده</Label>
                                <Input id={'stocktake-location-' + item.id} value={form.data.observed_location} onChange={(event) => form.setData('observed_location', event.target.value)} maxLength={160} />
                                <InputError message={form.errors.observed_location} />
                            </div>
                        )}
                        {form.data.result === 'found' && (
                            <div className="space-y-1.5">
                                <Label htmlFor={'stocktake-custodian-' + item.id}>مسئول حاضر</Label>
                                <select
                                    id={'stocktake-custodian-' + item.id}
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.observed_custodian_user_id}
                                    onChange={(event) => form.setData('observed_custodian_user_id', event.target.value)}
                                >
                                    <option value="">ثبت نشده</option>
                                    {custodians.map((custodian) => <option key={custodian.id} value={custodian.id}>{custodian.name}</option>)}
                                </select>
                                <InputError message={form.errors.observed_custodian_user_id} />
                            </div>
                        )}
                        <div className="space-y-1.5 sm:col-span-2">
                            <Label htmlFor={'stocktake-notes-' + item.id}>یادداشت</Label>
                            <Input id={'stocktake-notes-' + item.id} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} maxLength={500} />
                            <InputError message={form.errors.notes} />
                        </div>
                    </div>
                    <div className="flex justify-end">
                        <Button type="submit" size="sm" disabled={form.processing}>
                            {form.processing ? 'در حال ثبت...' : item.result === 'pending' ? 'ثبت شمارش' : 'به‌روزرسانی شمارش'}
                        </Button>
                    </div>
                </form>
            )}
            {item.notes && !canManage && <p className="mt-3 text-sm text-muted-foreground">{item.notes}</p>}
        </article>
    );
}

export default function FixedAssetStocktakeShow({ workspace, stocktake, items, events, custodians, canManage }: Props) {
    const cancelForm = useForm({ reason: '' });
    const pending = Math.max(0, stocktake.assetCount - stocktake.countedCount);

    function complete() {
        if (!canManage || stocktake.status !== 'in_progress' || pending > 0) return;
        if (!window.confirm('جلسه موجودی‌برداری بسته شود؟ پس از بستن، اقلام قابل تغییر نخواهند بود.')) return;
        router.post('/workspaces/' + workspace.id + '/fixed-assets/stocktakes/' + stocktake.id + '/complete', {}, { preserveScroll: true });
    }

    function cancel(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || stocktake.status !== 'in_progress' || !cancelForm.data.reason.trim()) return;
        if (!window.confirm('جلسه شمارش لغو شود؟ سوابق حذف نخواهند شد.')) return;
        cancelForm.post('/workspaces/' + workspace.id + '/fixed-assets/stocktakes/' + stocktake.id + '/cancel', { preserveScroll: true });
    }

    return (
        <>
            <Head title={'موجودی‌برداری ' + stocktake.title} />
            <main dir="rtl" className="workspace-command-page mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="space-y-4 rounded-3xl border bg-card p-5 shadow-sm sm:p-7">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Link href={'/workspaces/' + workspace.id + '/fixed-assets/stocktakes'} className="text-sm text-muted-foreground hover:text-foreground">بازگشت به جلسات موجودی‌برداری</Link>
                        <a
                            href={'/workspaces/' + workspace.id + '/fixed-assets/stocktakes/' + stocktake.id + '/export.csv'}
                            className="inline-flex h-9 items-center rounded-md border px-3 text-sm font-medium hover:bg-muted"
                        >
                            خروجی شمارش (CSV)
                        </a>
                    </div>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-bold">{stocktake.title}</h1>
                            <p className="mt-2 text-sm text-muted-foreground">{stocktake.branchName} · ایجادکننده: {stocktake.createdBy ?? 'سامانه'}</p>
                            <p className="mt-1 text-xs text-muted-foreground">{stocktake.startedAt ? new Date(stocktake.startedAt).toLocaleString('fa-IR') : 'زمان نامشخص'}</p>
                        </div>
                        <Badge variant={stocktake.status === 'completed' ? 'default' : stocktake.status === 'cancelled' ? 'destructive' : 'secondary'}>
                            {stocktake.status === 'completed' ? 'تکمیل‌شده' : stocktake.status === 'cancelled' ? 'لغوشده' : 'در حال شمارش'}
                        </Badge>
                    </div>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div className="rounded-xl bg-muted/40 p-3"><p className="text-xs text-muted-foreground">کل اقلام</p><p className="mt-1 text-xl font-bold tabular-nums">{stocktake.assetCount.toLocaleString('fa-IR')}</p></div>
                        <div className="rounded-xl bg-muted/40 p-3"><p className="text-xs text-muted-foreground">باقی‌مانده</p><p className="mt-1 text-xl font-bold tabular-nums">{pending.toLocaleString('fa-IR')}</p></div>
                        <div className="rounded-xl bg-muted/40 p-3"><p className="text-xs text-muted-foreground">پیدا‌شده</p><p className="mt-1 text-xl font-bold tabular-nums">{stocktake.foundCount.toLocaleString('fa-IR')}</p></div>
                        <div className="rounded-xl bg-muted/40 p-3"><p className="text-xs text-muted-foreground">پیدا‌نشده</p><p className="mt-1 text-xl font-bold tabular-nums">{stocktake.missingCount.toLocaleString('fa-IR')}</p></div>
                    </div>
                    {stocktake.notes && <p className="text-sm text-muted-foreground">{stocktake.notes}</p>}
                    {canManage && stocktake.status === 'in_progress' && (
                        <div className="grid gap-3 border-t pt-4 md:grid-cols-2">
                            <div className="flex items-center justify-end">
                                <Button onClick={complete} disabled={pending > 0}>بستن جلسه و نهایی‌سازی نتایج</Button>
                            </div>
                            <form onSubmit={cancel} className="flex flex-wrap items-end gap-2">
                                <div className="min-w-0 flex-1 space-y-1">
                                    <Label htmlFor="stocktake-cancel-reason">دلیل لغو</Label>
                                    <Input id="stocktake-cancel-reason" value={cancelForm.data.reason} onChange={(event) => cancelForm.setData('reason', event.target.value)} maxLength={500} />
                                    <InputError message={cancelForm.errors.reason} />
                                </div>
                                <Button type="submit" variant="outline" disabled={cancelForm.processing || !cancelForm.data.reason.trim()}>لغو جلسه</Button>
                            </form>
                        </div>
                    )}
                </header>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold">اقلام snapshot شده</h2>
                            <p className="mt-1 text-sm text-muted-foreground">وضعیت ثبت‌شده در ابتدای شمارش با نتیجه فیزیکی مقایسه می‌شود؛ مغایرت‌ها به‌صورت خودکار سند مالی یا اسقاط ایجاد نمی‌کنند.</p>
                        </div>
                        <p className="text-xs text-muted-foreground">صفحه {items.current_page.toLocaleString('fa-IR')} از {items.last_page.toLocaleString('fa-IR')} · {items.total.toLocaleString('fa-IR')} قلم</p>
                    </div>
                    {items.data.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">این جلسه قلمی برای نمایش ندارد.</div>
                    ) : (
                        <div className="grid gap-3 lg:grid-cols-2">
                            {items.data.map((item) => (
                                <StocktakeItemCard key={item.id} item={item} workspaceId={workspace.id} stocktakeId={stocktake.id} canManage={canManage && stocktake.status === 'in_progress'} custodians={custodians} />
                            ))}
                        </div>
                    )}
                    {items.links.length > 1 && (
                        <nav aria-label="صفحه‌بندی اقلام" className="flex flex-wrap justify-center gap-1">
                            {items.links.map((link, index) => link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`min-w-9 rounded-lg border px-3 py-2 text-center text-sm ${link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                                >
                                    {link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}
                                </Link>
                            ) : (
                                <span key={index} className="min-w-9 rounded-lg border px-3 py-2 text-center text-sm text-muted-foreground">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>
                            ))}
                        </nav>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-bold">تاریخچه تغییرناپذیر جلسه</h2>
                    {events.length === 0 ? <p className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">رویدادی ثبت نشده است.</p> : (
                        <ol className="space-y-2">
                            {events.map((event) => (
                                <li key={event.id} className="rounded-xl border p-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="text-sm font-semibold">
                                            {event.type === 'created' ? 'جلسه ایجاد شد' : event.type === 'item_counted' ? 'قلم شمارش شد' : event.type === 'completed' ? 'جلسه تکمیل شد' : event.type === 'cancelled' ? 'جلسه لغو شد' : event.type}
                                        </span>
                                        <time className="text-xs text-muted-foreground">{event.createdAt ? new Date(event.createdAt).toLocaleString('fa-IR') : 'زمان نامشخص'}</time>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">بازبینی {event.revision} · {event.actor}</p>
                                    {typeof event.payload.result === 'string' && <p className="mt-1 text-xs text-muted-foreground">نتیجه: {event.payload.result === 'found' ? 'پیدا شد' : 'پیدا نشد'}</p>}
                                    {typeof event.payload.reason === 'string' && <p className="mt-1 text-xs text-muted-foreground">دلیل: {event.payload.reason}</p>}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </main>
        </>
    );
}
