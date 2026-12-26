import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type RoundCount = {
    round: number;
    quantity: string;
    enteredQuantity: string;
    unitName: string | null;
    unitSymbol: string | null;
    note: string | null;
    countedAt: string;
    counterName: string;
};
type Item = {
    id: number;
    productId: number;
    name: string;
    sku: string | null;
    barcode: string | null;
    trackingMode: string;
    requiresExpiryDate: boolean;
    unitId: number | null;
    unitName: string | null;
    unitSymbol: string | null;
    systemQuantity: string | null;
    averageCountedQuantity: string | null;
    varianceDifference: string | null;
    variancePercentage: string | null;
    varianceExceeded: boolean;
    countedInActiveRound: boolean;
    roundCounts: RoundCount[];
    finalQuantity: string | null;
    finalNote: string | null;
    revision: number;
    approvedAt: string | null;
};
type Event = {
    id: number;
    revision: number;
    type: string;
    payload: Record<string, unknown>;
    createdAt: string;
    actorName: string;
};
type ImportPreview = {
    roundNumber: number;
    count: number;
    items: {
        productId: number;
        sku: string;
        productName: string;
        unitName: string;
        unitSymbol: string;
        enteredQuantity: string;
        stockQuantity: string;
        note: string | null;
    }[];
    truncated: boolean;
    alreadyImported: boolean;
};

type Props = {
    workspace: { id: number; name: string; currency: string; timezone: string };
    session: {
        id: number;
        warehouseId: number;
        warehouseName: string;
        reason: string;
        roundsRequired: number;
        countBasis: 'all_tracked' | 'non_zero_stock';
        varianceThresholdPercentage: string | null;
        activeRound: number;
        activeRoundCount: number;
        status: 'counting' | 'review' | 'completed' | 'cancelled';
        itemCount: number;
        approvedCount: number;
        revision: number;
        creatorName: string;
        createdAt: string;
        completedAt: string | null;
    };
    items: {
        data: Item[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    events: Event[];
    canManage: boolean;
    scanQuery?: string | null;
    scanFound?: boolean | null;
    importPreview?: ImportPreview | null;
};

function keyFor(prefix: string): string {
    return `${prefix}.${Date.now()}.${Math.random().toString(16).slice(2, 12)}`;
}

function statusLabel(status: Props['session']['status']): string {
    return ({
        counting: 'در حال شمارش کور',
        review: 'در انتظار بازبینی مدیر',
        completed: 'نهایی‌شده',
        cancelled: 'لغوشده',
    })[status];
}

function CountItemCard({ item, workspaceId, sessionId, activeRound, canManage, focusCount }: {
    item: Item;
    workspaceId: number;
    sessionId: number;
    activeRound: number;
    canManage: boolean;
    focusCount: boolean;
}) {
    const form = useForm({
        counted_quantity: '',
        note: '',
        idempotency_key: keyFor('stocktake.count.' + item.id + '.' + activeRound),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || form.processing || item.countedInActiveRound || !form.data.counted_quantity.trim()) return;
        form.post('/workspaces/' + workspaceId + '/operations/inventory/stocktakes/staged/' + sessionId + '/items/' + item.id + '/counts', {
            preserveScroll: true,
            onSuccess: () => form.setData('idempotency_key', keyFor('stocktake.count.' + item.id + '.' + activeRound)),
        });
    }

    return (
        <article className="rounded-2xl border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{item.name}</h3>
                    <p className="mt-1 font-mono text-xs text-muted-foreground" dir="ltr">SKU: {item.sku ?? '—'}</p>
                    {item.barcode && <p className="mt-1 font-mono text-xs text-muted-foreground" dir="ltr">بارکد: {item.barcode}</p>}
                    <p className="mt-1 text-xs text-muted-foreground">واحد پایه: {item.unitName ?? 'تعریف‌نشده'}{item.unitSymbol ? ' · ' + item.unitSymbol : ''}</p>
                </div>
                <Badge variant={item.countedInActiveRound ? 'default' : 'outline'}>
                    {item.countedInActiveRound ? 'شمارش ثبت شد' : 'در انتظار شمارش'}
                </Badge>
            </div>
            {canManage && !item.countedInActiveRound && (
                <form onSubmit={submit} className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-[1fr_1.5fr_auto]">
                    <div className="space-y-1.5">
                        <Label htmlFor={'staged-count-quantity-' + item.id}>مقدار شمارش‌شده (واحد پایه)</Label>
                        <Input
                            id={'staged-count-quantity-' + item.id}
                            autoFocus={focusCount && !item.countedInActiveRound}
                            type="number"
                            min="0"
                            step="0.0001"
                            inputMode="decimal"
                            dir="ltr"
                            value={form.data.counted_quantity}
                            onChange={(event) => form.setData('counted_quantity', event.target.value)}
                            required
                        />
                        <InputError message={form.errors.counted_quantity} />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={'staged-count-note-' + item.id}>یادداشت شمارش</Label>
                        <Input
                            id={'staged-count-note-' + item.id}
                            value={form.data.note}
                            onChange={(event) => form.setData('note', event.target.value)}
                            maxLength={255}
                        />
                        <InputError message={form.errors.note} />
                    </div>
                    <div className="flex items-end">
                        <Button type="submit" size="sm" disabled={form.processing || !form.data.counted_quantity.trim()}>
                            {form.processing ? 'در حال ثبت...' : 'ثبت شمارش'}
                        </Button>
                    </div>
                </form>
            )}
            {item.countedInActiveRound && <p className="mt-3 text-xs text-muted-foreground">مقدار این شمارش تا پایان دور و ورود به بازبینی نمایش داده نمی‌شود.</p>}
        </article>
    );
}

function ReviewItemCard({ item, workspaceId, sessionId, canManage }: {
    item: Item;
    workspaceId: number;
    sessionId: number;
    canManage: boolean;
}) {
    const agreed = item.roundCounts.length > 0
        && item.roundCounts.every((round) => round.quantity === item.roundCounts[0].quantity);
    const suggested = agreed ? item.roundCounts[0].quantity : '';
    const form = useForm({
        revision: item.revision,
        final_quantity: item.finalQuantity ?? suggested,
        final_note: item.finalNote ?? '',
        lot_number: '',
        serial_numbers_text: '',
        expires_on: '',
        idempotency_key: keyFor('stocktake.approval.' + item.id),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || form.processing || item.approvedAt) return;
        form.transform((data) => ({
            ...data,
            lot_number: data.lot_number.trim() || null,
            serial_numbers: data.serial_numbers_text.trim()
                ? data.serial_numbers_text.split(/[\\n,;]+/).map((value) => value.trim()).filter(Boolean)
                : [],
            expires_on: data.expires_on || null,
        }));
        form.post('/workspaces/' + workspaceId + '/operations/inventory/stocktakes/staged/' + sessionId + '/items/' + item.id + '/approval', {
            preserveScroll: true,
            onSuccess: () => {
                form.setData('idempotency_key', keyFor('stocktake.approval.' + item.id));
                form.setData('serial_numbers_text', '');
            },
        });
    }

    return (
        <article className="rounded-2xl border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{item.name}</h3>
                    <p className="mt-1 text-xs text-muted-foreground" dir="ltr">{item.sku ?? '—'}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Badge variant={item.approvedAt ? 'default' : !canManage && item.roundCounts.length === 0 ? 'outline' : agreed ? 'secondary' : 'destructive'}>
                        {item.approvedAt ? 'تأیید شد' : !canManage && item.roundCounts.length === 0 ? 'در انتظار بازبینی مدیر' : agreed ? 'دورها یکسان‌اند' : 'اختلاف بین دورها'}
                    </Badge>
                    {item.varianceExceeded && <Badge variant="destructive">عبور از آستانه اختلاف</Badge>}
                </div>
            </div>
            <div className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                <div className="rounded-xl bg-muted/40 p-3">
                    <p className="text-xs text-muted-foreground">مانده ثبت‌شده در آغاز</p>
                    <p className="mt-1 text-lg font-bold tabular-nums" dir="ltr">{item.systemQuantity ?? '—'}</p>
                </div>
                <div className={`rounded-xl border p-3 ${item.varianceExceeded ? 'border-destructive bg-destructive/5' : 'bg-muted/40'}`}>
                    <p className="text-xs text-muted-foreground">اختلاف میانگین شمارش با مبنا</p>
                    <p className="mt-1 text-lg font-bold tabular-nums" dir="ltr">
                        {item.variancePercentage === null
                            ? (item.varianceExceeded ? 'مبنای صفر' : '—')
                            : item.variancePercentage+'٪'}
                    </p>
                    {item.averageCountedQuantity !== null && (
                        <p className="mt-1 text-xs text-muted-foreground">میانگین دورها: <span className="font-mono" dir="ltr">{item.averageCountedQuantity}</span></p>
                    )}
                </div>
                {item.roundCounts.map((round) => (
                    <div key={round.round} className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">دور {round.round} · {round.counterName}</p>
                        <p className="mt-1 text-lg font-bold tabular-nums" dir="ltr">{round.quantity}</p>
                        {round.note && <p className="mt-1 text-xs text-muted-foreground">{round.note}</p>}
                    </div>
                ))}
            </div>
            {item.approvedAt && (
                <div className="mt-3 rounded-lg bg-muted/40 p-3 text-sm">
                    <p>مقدار نهایی: <strong className="tabular-nums" dir="ltr">{item.finalQuantity}</strong></p>
                    <p className="mt-1 text-xs text-muted-foreground">{item.finalNote}</p>
                </div>
            )}
            {canManage && !item.approvedAt && (
                <form onSubmit={submit} className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="space-y-1.5">
                        <Label htmlFor={'staged-final-quantity-' + item.id}>مقدار نهایی مصوب</Label>
                        <Input
                            id={'staged-final-quantity-' + item.id}
                            type="number"
                            min="0"
                            step="0.0001"
                            inputMode="decimal"
                            dir="ltr"
                            value={form.data.final_quantity}
                            onChange={(event) => form.setData('final_quantity', event.target.value)}
                            required
                        />
                        <InputError message={form.errors.final_quantity} />
                    </div>
                    {item.trackingMode === 'lot' && (
                        <div className="space-y-1.5">
                            <Label htmlFor={'staged-lot-number-' + item.id}>شماره بچ (افزایش الزامی؛ کاهش برای انتخاب بچ)</Label>
                            <Input id={'staged-lot-number-' + item.id} value={form.data.lot_number}
                                onChange={(event) => form.setData('lot_number', event.target.value)}
                                maxLength={100} placeholder="خالی = تخصیص FEFO هنگام کاهش" dir="ltr" />
                            <InputError message={form.errors.lot_number} />
                        </div>
                    )}
                    {item.trackingMode === 'serial' && (
                        <div className="space-y-1.5 sm:col-span-2">
                            <Label htmlFor={'staged-serial-numbers-' + item.id}>شماره‌سریال دقیق اقلام اضافه یا کسرشده</Label>
                            <Input id={'staged-serial-numbers-' + item.id} value={form.data.serial_numbers_text}
                                onChange={(event) => form.setData('serial_numbers_text', event.target.value)}
                                placeholder="هر شماره در یک خط یا با کاما جدا شود" dir="ltr" />
                            <p className="text-xs text-muted-foreground">تعداد شماره‌ها باید دقیقاً برابر قدرمطلق اختلاف مقدار نهایی با مانده آغاز جلسه باشد.</p>
                            <InputError message={(form.errors as Record<string, string | undefined>).serial_numbers} />
                        </div>
                    )}
                    {item.requiresExpiryDate && Number(form.data.final_quantity || 0) > Number(item.systemQuantity || 0) && (
                        <div className="space-y-1.5">
                            <Label htmlFor={'staged-expires-on-' + item.id}>تاریخ انقضای موجودی ورودی</Label>
                            <Input id={'staged-expires-on-' + item.id} type="date" value={form.data.expires_on}
                                onChange={(event) => form.setData('expires_on', event.target.value)} />
                            <InputError message={form.errors.expires_on} />
                        </div>
                    )}
                    <div className="space-y-1.5">
                        <Label htmlFor={'staged-final-note-' + item.id}>
                            {item.varianceExceeded ? 'توجیه مستند اختلاف (حداقل ۲۰ نویسه)' : 'دلیل تأیید مقدار نهایی'}
                        </Label>
                        <Input
                            id={'staged-final-note-' + item.id}
                            value={form.data.final_note}
                            onChange={(event) => form.setData('final_note', event.target.value)}
                            minLength={item.varianceExceeded ? 20 : 3}
                            maxLength={500}
                            required
                        />
                        {item.varianceExceeded && (
                            <p className="text-[11px] leading-5 text-destructive">این اختلاف از آستانه جلسه عبور کرده است؛ پیش از تأیید، علت و مستند تصمیم را دقیق ثبت کنید.</p>
                        )}
                        <InputError message={form.errors.final_note} />
                    </div>
                    <div className="flex items-end sm:col-span-2 xl:col-span-4 sm:justify-end">
                        <Button type="submit" size="sm" disabled={form.processing || !form.data.final_note.trim()}>
                            {form.processing ? 'در حال ثبت...' : 'تأیید مدیر'}
                        </Button>
                    </div>
                </form>
            )}
        </article>
    );
}

export default function StagedStocktakeShow({ workspace, session, items, events, canManage, importPreview, scanQuery, scanFound }: Props) {
    const [barcodeScan, setBarcodeScan] = useState('');
    const roundForm = useForm({ revision: session.revision });
    const cancelForm = useForm({ reason: '' });
    const importForm = useForm({
        file: null as File | null,
        idempotency_key: keyFor('stocktake.import.' + session.id),
    });
    const [previewReady, setPreviewReady] = useState(false);
    useEffect(() => {
        roundForm.setData('revision', session.revision);
    }, [session.revision]);

    const pendingApproval = Math.max(0, session.itemCount - session.approvedCount);
    const pendingCounts = Math.max(0, session.itemCount - session.activeRoundCount);

    function submitBarcodeScan(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const scan = barcodeScan.trim();
        if (!canManage || session.status !== 'counting' || !scan) return;

        router.get(
            '/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id,
            { scan },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
                onSuccess: () => setBarcodeScan(''),
            },
        );
    }

    function completeRound() {
        if (!canManage || session.status !== 'counting' || pendingCounts > 0) return;
        router.post('/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id + '/rounds/complete', {
            revision: roundForm.data.revision,
        }, { preserveScroll: true });
    }

    function completeSession() {
        if (!canManage || session.status !== 'review' || pendingApproval > 0) return;
        if (!window.confirm('تمام اختلاف‌های تأییدشده در یک تراکنش روی موجودی ثبت شوند؟')) return;
        router.post('/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id + '/complete', {}, { preserveScroll: true });
    }

    function cancel(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || !cancelForm.data.reason.trim()) return;
        if (!window.confirm('جلسه لغو شود؟ موجودی تغییر نمی‌کند و سوابق شمارش حفظ می‌شوند.')) return;
        cancelForm.post('/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id + '/cancel', { preserveScroll: true });
    }

    function previewCounts(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || importForm.processing || !importForm.data.file) return;
        setPreviewReady(false);
        importForm.post('/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id + '/counts/preview', {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setPreviewReady(true),
        });
    }

    function confirmImport() {
        if (!canManage || importForm.processing || !importForm.data.file || !previewReady || !importPreview || importPreview.alreadyImported) return;
        importForm.post('/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id + '/counts/import', {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setPreviewReady(false);
                importForm.setData('file', null);
                importForm.setData('idempotency_key', keyFor('stocktake.import.' + session.id));
            },
        });
    }

    return (
        <>
            <Head title={'جلسه موجودی‌برداری #' + session.id} />
            <main dir="rtl" className="workspace-command-page mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="space-y-4 rounded-3xl border bg-card p-5 shadow-sm sm:p-7">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Link href={'/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged'} className="text-sm text-muted-foreground hover:text-foreground">
                            بازگشت به جلسات
                        </Link>
                        <Badge variant={session.status === 'completed' ? 'default' : session.status === 'cancelled' ? 'destructive' : session.status === 'review' ? 'secondary' : 'outline'}>
                            {statusLabel(session.status)}
                        </Badge>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">Lenya · موجودی‌برداری مرحله‌ای</p>
                        <h1 className="mt-2 text-2xl font-bold">جلسه #{session.id} · {session.warehouseName}</h1>
                        <p className="mt-2 text-sm text-muted-foreground">{session.reason} · ایجادکننده: {session.creatorName}</p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            دامنه: {session.countBasis === 'all_tracked' ? 'همه کالاهای دارای کنترل موجودی' : 'مانده‌های غیرصفر'}
                            {' · '}
                            آستانه اختلاف: {session.varianceThresholdPercentage === null ? 'غیرفعال' : session.varianceThresholdPercentage+'٪'}
                        </p>
                    </div>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div className="rounded-xl bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">کل اقلام</p>
                            <p className="mt-1 text-xl font-bold tabular-nums">{session.itemCount.toLocaleString('fa-IR')}</p>
                        </div>
                        <div className="rounded-xl bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">دور فعال / کل</p>
                            <p className="mt-1 text-xl font-bold tabular-nums">{session.activeRound.toLocaleString('fa-IR')} / {session.roundsRequired.toLocaleString('fa-IR')}</p>
                        </div>
                        <div className="rounded-xl bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">تأییدشده</p>
                            <p className="mt-1 text-xl font-bold tabular-nums">{session.approvedCount.toLocaleString('fa-IR')}</p>
                        </div>
                        <div className="rounded-xl bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">باقی بازبینی</p>
                            <p className="mt-1 text-xl font-bold tabular-nums">{pendingApproval.toLocaleString('fa-IR')}</p>
                        </div>
                    </div>
                    {session.status === 'counting' && (
                        <p className="rounded-xl border border-primary/20 bg-primary/5 p-3 text-xs leading-6 text-muted-foreground">
                            شمارش‌گران فقط نام و شناسه کالا را می‌بینند. مانده سیستم و اعداد دورهای قبلی تا پایان تمام دورها پنهان‌اند.
                        </p>
                    )}
                    {session.status === 'review' && canManage && (
                        <p className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-muted-foreground">
                            تمام دورها بسته شده‌اند. مدیر می‌تواند نتایج هر کالا را با مانده ثبت‌شده در شروع مقایسه و مقدار نهایی را تأیید کند.
                        </p>
                    )}
                    {session.status === 'counting' && canManage && (
                        <section className="space-y-3 rounded-2xl border border-primary/20 bg-primary/5 p-4">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="font-semibold">ورود گروهی شمارش از CSV / Excel</h2>
                                    <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                        فایل باید تمام اقلام باقی‌مانده همان دور را با product_id، round_number و counted_quantity پوشش دهد. مقدار شمارش را در واحد پایه درج کنید؛ مانده سیستم و دورهای قبلی در قالب وجود ندارند.
                                    </p>
                                </div>
                                <Link
                                    href={'/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id + '/template.csv'}
                                    download
                                    className="inline-flex h-9 items-center rounded-md border bg-background px-3 text-sm font-medium hover:bg-muted"
                                >
                                    دریافت قالب دور {session.activeRound}
                                </Link>
                            </div>
                            <form onSubmit={previewCounts} className="flex flex-col gap-3 sm:flex-row sm:items-end">
                                <div className="min-w-0 flex-1 space-y-1.5">
                                    <Label htmlFor="staged-stocktake-import-file">فایل CSV یا XLSX</Label>
                                    <Input
                                        id="staged-stocktake-import-file"
                                        type="file"
                                        accept=".csv,.txt,.xlsx"
                                        onChange={(event) => {
                                            importForm.setData('file', event.target.files?.[0] ?? null);
                                            setPreviewReady(false);
                                        }}
                                        disabled={importForm.processing}
                                    />
                                    <InputError message={importForm.errors.file} />
                                </div>
                                <Button type="submit" variant="outline" disabled={importForm.processing || !importForm.data.file}>
                                    {importForm.processing ? 'در حال اعتبارسنجی...' : 'پیش‌نمایش و اعتبارسنجی فایل'}
                                </Button>
                            </form>
                            {previewReady && importPreview && (
                                <div className="space-y-3 rounded-xl border bg-background p-3" aria-live="polite">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="font-semibold">
                                                {importPreview.alreadyImported
                                                    ? 'این فایل قبلاً در همین دور ثبت شده است.'
                                                    : 'فایل آماده تأیید نهایی است.'}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                دور {importPreview.roundNumber} · {importPreview.count.toLocaleString('fa-IR')} قلم معتبر
                                            </p>
                                        </div>
                                        {!importPreview.alreadyImported && (
                                            <Button type="button" onClick={confirmImport} disabled={importForm.processing}>
                                                {importForm.processing ? 'در حال ثبت...' : 'تأیید و ثبت شمارش‌ها'}
                                            </Button>
                                        )}
                                    </div>
                                    {importPreview.items.length > 0 && (
                                        <div className="space-y-2">
                                            {importPreview.items.map((row) => (
                                                <div key={row.productId} className="grid gap-1 rounded-lg bg-muted/40 p-3 text-xs sm:grid-cols-[1.4fr_1fr_1fr]">
                                                    <div>
                                                        <p className="font-medium">{row.productName}</p>
                                                        <p className="mt-1 font-mono text-muted-foreground" dir="ltr">{row.sku || '—'}</p>
                                                    </div>
                                                    <p>ورودی: <strong className="font-mono" dir="ltr">{row.enteredQuantity}</strong> {row.unitSymbol || row.unitName}</p>
                                                    <p>مقدار واحد پایه: <strong className="font-mono" dir="ltr">{row.stockQuantity}</strong> {row.unitSymbol || row.unitName}</p>
                                                </div>
                                            ))}
                                            {importPreview.truncated && (
                                                <p className="text-xs text-muted-foreground">برای کوتاه ماندن پیش‌نمایش، فقط ۲۰ قلم نخست نمایش داده شده‌اند؛ اعتبارسنجی شامل تمام اقلام است.</p>
                                            )}
                                        </div>
                                    )}
                                    <p className="text-[11px] leading-5 text-muted-foreground">
                                        پیش‌نمایش هیچ رکورد شمارش یا تغییر موجودی ایجاد نمی‌کند. پس از تأیید، سرور فایل را دوباره از ابتدا بررسی می‌کند.
                                    </p>
                                </div>
                            )}
                            <p className="text-[11px] leading-5 text-muted-foreground">
                                ورود فقط وقتی انجام می‌شود که شناسه‌ها یکتا باشند و فایل دقیقاً همه اقلام شمارش‌نشده این دور را داشته باشد. هر خطا کل ورود را متوقف می‌کند.
                            </p>
                        </section>
                    )}
                    {session.status === 'review' && !canManage && (
                        <p className="rounded-xl border border-dashed p-3 text-xs text-muted-foreground">
                            جلسه در مرحله بازبینی است؛ مقادیر شمارش و مانده‌ها تا دسترسی مدیریتی نمایش داده نمی‌شوند.
                        </p>
                    )}
                    {canManage && session.status === 'counting' && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                            <p className="text-sm text-muted-foreground">شمارش ثبت‌شده در دور فعال: {session.activeRoundCount.toLocaleString('fa-IR')} از {session.itemCount.toLocaleString('fa-IR')}</p>
                            <Button onClick={completeRound} disabled={pendingCounts > 0 || roundForm.processing}>
                                بستن دور {session.activeRound} و ادامه
                            </Button>
                        </div>
                    )}
                    {canManage && session.status === 'review' && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                            <p className="text-sm text-muted-foreground">برای نهایی‌سازی، همه {session.itemCount.toLocaleString('fa-IR')} قلم باید تأیید شوند.</p>
                            <Button onClick={completeSession} disabled={pendingApproval > 0}>
                                نهایی‌سازی و اعمال اختلاف‌ها
                            </Button>
                        </div>
                    )}
                    {canManage && ['counting', 'review'].includes(session.status) && (
                        <form onSubmit={cancel} className="flex flex-wrap items-end gap-2 border-t pt-4">
                            <div className="min-w-0 flex-1 space-y-1">
                                <Label htmlFor="staged-stocktake-cancel">علت لغو جلسه</Label>
                                <Input id="staged-stocktake-cancel" value={cancelForm.data.reason} onChange={(event) => cancelForm.setData('reason', event.target.value)} maxLength={500} required />
                                <InputError message={cancelForm.errors.reason} />
                            </div>
                            <Button type="submit" variant="outline" disabled={cancelForm.processing || cancelForm.data.reason.trim().length < 3}>لغو جلسه</Button>
                        </form>
                    )}
                </header>

                {session.status === 'counting' && canManage && (
                    <section className="rounded-2xl border bg-card p-4">
                        <form onSubmit={submitBarcodeScan} className="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div className="min-w-0 flex-1 space-y-1.5">
                                <Label htmlFor="staged-stocktake-barcode-scan">اسکن بارکد یا ورود SKU</Label>
                                <Input
                                    id="staged-stocktake-barcode-scan"
                                    value={barcodeScan}
                                    onChange={(event) => setBarcodeScan(event.target.value)}
                                    maxLength={100}
                                    autoComplete="off"
                                    autoCapitalize="off"
                                    spellCheck={false}
                                    dir="ltr"
                                    placeholder="بارکدخوان را روی این فیلد متمرکز کنید و Enter بزنید"
                                />
                            </div>
                            <Button type="submit" variant="outline" disabled={!barcodeScan.trim()}>
                                یافتن کالا
                            </Button>
                        </form>
                        {scanQuery && (
                            <p className={`mt-2 text-xs ${scanFound ? 'text-muted-foreground' : 'text-destructive'}`} aria-live="polite">
                                {scanFound ? 'کالای منطبق پیدا شد؛ مقدار شمارش را وارد کنید.' : 'برای این بارکد یا SKU، قلمی در این جلسه پیدا نشد.'}
                            </p>
                        )}
                    </section>
                )}

                <section className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold">{session.status === 'review' || session.status === 'completed' ? 'نتایج دورهای شمارش' : 'فهرست اقلام برای شمارش'}</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {session.status === 'counting'
                                    ? 'مقدار واقعی را مستقل وارد کنید؛ مانده سیستم و شمارش‌های دیگر نمایش داده نمی‌شوند.'
                                    : 'نتایج با حفظ مقدار آغاز جلسه و هویت شمارش‌گر برای بازبینی ثبت شده‌اند.'}
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">صفحه {items.current_page.toLocaleString('fa-IR')} از {items.last_page.toLocaleString('fa-IR')} · {items.total.toLocaleString('fa-IR')} قلم</p>
                    </div>
                    {items.data.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">قلمی برای نمایش وجود ندارد.</div>
                    ) : (
                        <div className="grid gap-3 lg:grid-cols-2">
                            {items.data.map((item) => session.status === 'counting'
                                ? <CountItemCard key={session.activeRound + '-' + item.id} item={item} workspaceId={workspace.id} sessionId={session.id} activeRound={session.activeRound} canManage={canManage} focusCount={Boolean(scanQuery && items.data.length === 1)} />
                                : <ReviewItemCard key={item.id + '-' + item.revision} item={item} workspaceId={workspace.id} sessionId={session.id} canManage={canManage && session.status === 'review'} />
                            )}
                        </div>
                    )}
                    {items.links.length > 1 && (
                        <nav aria-label="صفحه‌بندی اقلام" className="flex flex-wrap justify-center gap-1">
                            {items.links.map((link, index) => link.url ? (
                                <Link key={index} href={link.url} className={`min-w-9 rounded-lg border px-3 py-2 text-center text-sm ${link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}>
                                    {link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}
                                </Link>
                            ) : <span key={index} className="min-w-9 rounded-lg border px-3 py-2 text-center text-sm text-muted-foreground">{link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}</span>)}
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
                                            {event.type === 'created' ? 'جلسه ایجاد شد' : event.type === 'item_counted' ? 'قلم شمارش شد' : event.type === 'round_completed' ? 'دور شمارش بسته شد' : event.type === 'counting_completed' ? 'شمارش کامل شد؛ بازبینی آغاز شد' : event.type === 'item_approved' ? 'مقدار نهایی یک قلم تأیید شد' : event.type === 'completed' ? 'موجودی‌برداری نهایی شد' : event.type === 'cancelled' ? 'جلسه لغو شد' : event.type}
                                        </span>
                                        <time className="text-xs text-muted-foreground">{new Date(event.createdAt).toLocaleString('fa-IR')}</time>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">بازبینی {event.revision} · {event.actorName}</p>
                                    {typeof event.payload.round_number === 'number' && <p className="mt-1 text-xs text-muted-foreground">دور {event.payload.round_number}</p>}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </main>
        </>
    );
}
