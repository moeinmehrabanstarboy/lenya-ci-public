import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';

type Warehouse = { id: number; name: string; branchName: string | null };
type Session = {
    id: number;
    warehouseId: number;
    warehouseName: string;
    reason: string;
    roundsRequired: number;
    countBasis: 'all_tracked' | 'non_zero_stock';
    varianceThresholdPercentage: string | null;
    activeRound: number;
    status: 'counting' | 'review' | 'completed' | 'cancelled';
    itemCount: number;
    approvedCount: number;
    createdAt: string;
    completedAt: string | null;
    creatorName: string;
    canManage: boolean;
};
type Props = {
    workspace: { id: number; name: string; currency: string; timezone: string };
    warehouses: Warehouse[];
    sessions: Session[];
    canCreate: boolean;
};

function keyFor(prefix: string): string {
    return `${prefix}.${Date.now()}.${Math.random().toString(16).slice(2, 12)}`;
}

const statusLabels: Record<Session['status'], string> = {
    counting: 'در حال شمارش',
    review: 'در انتظار بازبینی مدیر',
    completed: 'نهایی‌شده',
    cancelled: 'لغوشده',
};

export default function StagedStocktakeIndex({ workspace, warehouses, sessions, canCreate }: Props) {
    const form = useForm({
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        reason: 'موجودی‌برداری دوره‌ای',
        rounds_required: 2,
        count_basis: 'all_tracked' as 'all_tracked' | 'non_zero_stock',
        variance_threshold_percentage: '',
        idempotency_key: keyFor('stocktake.session.create'),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canCreate || form.processing || !form.data.warehouse_id) return;
        form.post('/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged', {
            preserveScroll: true,
            onSuccess: () => form.setData('idempotency_key', keyFor('stocktake.session.create')),
        });
    }

    return (
        <>
            <Head title={'موجودی‌برداری مرحله‌ای · ' + workspace.name} />
            <main dir="rtl" className="workspace-command-page mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="rounded-3xl border bg-card p-5 shadow-sm sm:p-7">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <Link href={'/workspaces/' + workspace.id + '/operations/inventory'} className="text-sm text-muted-foreground hover:text-foreground">
                                بازگشت به انبار و موجودی
                            </Link>
                            <h1 className="mt-3 text-2xl font-bold">موجودی‌برداری مرحله‌ای و کور</h1>
                            <p className="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">
                                مقدار مانده سیستم تا پایان شمارش و تأیید مدیر از شمارش‌گران مخفی می‌ماند. هیچ اختلافی تا نهایی‌سازی جلسه روی موجودی اثر نمی‌گذارد.
                            </p>
                        </div>
                        <Badge variant="outline">کنترل چندمرحله‌ای</Badge>
                    </div>
                </header>

                {canCreate && (
                    <section className="rounded-2xl border bg-card p-4 sm:p-6">
                        <div>
                            <h2 className="font-semibold">شروع جلسه جدید</h2>
                            <p className="mt-1 text-sm text-muted-foreground">تمام کالاهای فعال و دارای کنترل موجودی در snapshot اولیه قرار می‌گیرند؛ حداکثر ۵۰۰۰ قلم در هر انبار.</p>
                        </div>
                        <form onSubmit={submit} className="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-5">
                            <div className="space-y-1.5">
                                <Label htmlFor="staged-stocktake-warehouse">انبار</Label>
                                <select
                                    id="staged-stocktake-warehouse"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.warehouse_id}
                                    onChange={(event) => form.setData('warehouse_id', event.target.value)}
                                    disabled={form.processing || warehouses.length === 0}
                                    required
                                >
                                    <option value="">انتخاب انبار</option>
                                    {warehouses.map((warehouse) => (
                                        <option key={warehouse.id} value={warehouse.id}>
                                            {warehouse.name}{warehouse.branchName ? ' · ' + warehouse.branchName : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.warehouse_id} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staged-stocktake-reason">علت موجودی‌برداری</Label>
                                <Input
                                    id="staged-stocktake-reason"
                                    value={form.data.reason}
                                    onChange={(event) => form.setData('reason', event.target.value)}
                                    maxLength={255}
                                    required
                                />
                                <InputError message={form.errors.reason} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staged-stocktake-rounds">تعداد دورهای شمارش</Label>
                                <select
                                    id="staged-stocktake-rounds"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={String(form.data.rounds_required)}
                                    onChange={(event) => form.setData('rounds_required', Number(event.target.value))}
                                    disabled={form.processing}
                                >
                                    <option value="1">یک دور</option>
                                    <option value="2">دو دور مستقل</option>
                                    <option value="3">سه دور مستقل</option>
                                </select>
                                <InputError message={form.errors.rounds_required} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staged-stocktake-count-basis">دامنه اقلام</Label>
                                <select
                                    id="staged-stocktake-count-basis"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.count_basis}
                                    onChange={(event) => form.setData('count_basis', event.target.value as 'all_tracked' | 'non_zero_stock')}
                                    disabled={form.processing}
                                >
                                    <option value="all_tracked">تمام کالاهای فعال دارای کنترل موجودی</option>
                                    <option value="non_zero_stock">فقط کالاهای دارای مانده غیرصفر در این انبار</option>
                                </select>
                                <InputError message={form.errors.count_basis} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staged-stocktake-variance-threshold">آستانه هشدار اختلاف (%)</Label>
                                <Input
                                    id="staged-stocktake-variance-threshold"
                                    type="number"
                                    min="0"
                                    max="1000"
                                    step="0.01"
                                    inputMode="decimal"
                                    dir="ltr"
                                    value={form.data.variance_threshold_percentage}
                                    onChange={(event) => form.setData('variance_threshold_percentage', event.target.value)}
                                    placeholder="بدون آستانه"
                                    disabled={form.processing}
                                />
                                <InputError message={form.errors.variance_threshold_percentage} />
                                <p className="text-[11px] text-muted-foreground">اختلاف بیش از این حد، هنگام تأیید نهایی به توجیه مستند نیاز دارد.</p>
                            </div>
                            <div className="flex justify-end md:col-span-2 xl:col-span-5">
                                <Button type="submit" disabled={form.processing || !form.data.warehouse_id || !form.data.reason.trim()}>
                                    {form.processing ? 'در حال ایجاد...' : 'ایجاد جلسه و ثبت snapshot'}
                                </Button>
                            </div>
                        </form>
                        {warehouses.length === 0 && <p className="mt-3 text-sm text-muted-foreground">برای شروع شمارش، به دسترسی مدیریتی یک انبار فعال نیاز دارید.</p>}
                    </section>
                )}

                <section className="space-y-3">
                    <div>
                        <h2 className="text-lg font-bold">جلسات موجودی‌برداری</h2>
                        <p className="mt-1 text-sm text-muted-foreground">سوابق اخیر، دور فعال و وضعیت بازبینی مدیر.</p>
                    </div>
                    {sessions.length === 0 ? (
                        <div className="rounded-2xl border border-dashed p-8 text-center">
                            <h3 className="font-semibold">هنوز جلسه‌ای ثبت نشده است.</h3>
                            <p className="mt-1 text-sm text-muted-foreground">برای شمارش چندمرحله‌ای و جلوگیری از نمایش مانده سیستم به شمارش‌گر، یک جلسه ایجاد کنید.</p>
                        </div>
                    ) : (
                        <div className="grid gap-3 lg:grid-cols-2">
                            {sessions.map((session) => (
                                <article key={session.id} className="rounded-2xl border bg-card p-4 shadow-sm">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h3 className="font-semibold">جلسه #{session.id}</h3>
                                            <p className="mt-1 text-xs text-muted-foreground">{session.warehouseName} · {session.creatorName}</p>
                                            <p className="mt-1 text-sm">{session.reason}</p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {session.countBasis === 'all_tracked' ? 'همه کالاهای دارای کنترل موجودی' : 'فقط کالاهای با مانده غیرصفر'}
                                                {' · '}
                                                {session.varianceThresholdPercentage === null
                                                    ? 'بدون آستانه اختلاف'
                                                    : 'آستانه اختلاف '+session.varianceThresholdPercentage+'٪'}
                                            </p>
                                        </div>
                                        <Badge variant={session.status === 'completed' ? 'default' : session.status === 'cancelled' ? 'destructive' : session.status === 'review' ? 'secondary' : 'outline'}>
                                            {statusLabels[session.status]}
                                        </Badge>
                                    </div>
                                    <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">اقلام</p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">{session.itemCount.toLocaleString('fa-IR')}</p>
                                        </div>
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">دور شمارش</p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">{session.activeRound.toLocaleString('fa-IR')} / {session.roundsRequired.toLocaleString('fa-IR')}</p>
                                        </div>
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">تأیید مدیر</p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">{session.approvedCount.toLocaleString('fa-IR')}</p>
                                        </div>
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">وضعیت</p>
                                            <p className="mt-1 text-sm font-semibold">{statusLabels[session.status]}</p>
                                        </div>
                                    </div>
                                    <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-xs text-muted-foreground">{new Date(session.createdAt).toLocaleString('fa-IR')}</p>
                                        <Link href={'/workspaces/' + workspace.id + '/operations/inventory/stocktakes/staged/' + session.id} className="text-sm font-semibold text-primary hover:underline">
                                            مشاهده جلسه و ادامه کار
                                        </Link>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
