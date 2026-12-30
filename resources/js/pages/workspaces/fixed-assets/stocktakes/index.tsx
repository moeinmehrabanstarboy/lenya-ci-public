import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Branch = { id: number; name: string };
type Stocktake = {
    id: number;
    title: string;
    branchId: number;
    branchName: string | null;
    status: 'in_progress' | 'completed' | 'cancelled';
    assetCount: number;
    countedCount: number;
    foundCount: number;
    missingCount: number;
    startedAt: string | null;
    completedAt: string | null;
    createdBy: string | null;
    canManage: boolean;
};
type Props = {
    workspace: { id: number; name: string };
    branches: Branch[];
    stocktakes: Stocktake[];
    canCreate: boolean;
};

const statusLabel: Record<Stocktake['status'], string> = {
    in_progress: 'در حال شمارش',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
};

export default function FixedAssetStocktakesIndex({
    workspace,
    branches,
    stocktakes,
    canCreate,
}: Props) {
    const form = useForm({
        branch_id: branches[0] ? String(branches[0].id) : '',
        title: 'موجودی‌برداری دوره‌ای',
        notes: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canCreate || form.processing || !form.data.branch_id) return;
        form.post('/workspaces/' + workspace.id + '/fixed-assets/stocktakes', {
            preserveScroll: true,
            onSuccess: () => form.reset('title', 'notes'),
        });
    }

    return (
        <>
            <Head title={'موجودی‌برداری دارایی‌ها ـ ' + workspace.name} />
            <main
                dir="rtl"
                className="workspace-command-page mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="space-y-3 rounded-3xl border bg-card p-5 shadow-sm sm:p-7">
                    <Link
                        href={'/workspaces/' + workspace.id + '/fixed-assets'}
                        className="text-sm text-muted-foreground hover:text-foreground"
                    >
                        بازگشت به دفتر دارایی‌های ثابت
                    </Link>
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-bold">
                                موجودی‌برداری فیزیکی
                            </h1>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {workspace.name} · ثبت snapshot و تطبیق فیزیکی
                                اموال هر شعبه
                            </p>
                        </div>
                        <Badge variant="outline">
                            کنترل عملیاتی · بدون سند مالی خودکار
                        </Badge>
                    </div>
                </header>

                {canCreate && (
                    <section className="rounded-2xl border bg-card p-4 sm:p-6">
                        <h2 className="font-semibold">شروع جلسه جدید</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            دارایی‌های غیر‌اسقاط‌شده شعبه در لحظه شروع snapshot
                            می‌شوند. پس از شروع، فهرست جلسه تغییر نمی‌کند.
                        </p>
                        <form
                            onSubmit={submit}
                            className="mt-4 grid gap-3 md:grid-cols-3"
                        >
                            <div className="space-y-1.5">
                                <Label htmlFor="stocktake-branch">شعبه</Label>
                                <select
                                    id="stocktake-branch"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.branch_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'branch_id',
                                            event.target.value,
                                        )
                                    }
                                    disabled={
                                        form.processing || branches.length === 0
                                    }
                                    required
                                >
                                    {branches.map((branch) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.branch_id} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="stocktake-title">
                                    عنوان جلسه
                                </Label>
                                <Input
                                    id="stocktake-title"
                                    value={form.data.title}
                                    onChange={(event) =>
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={160}
                                    required
                                />
                                <InputError message={form.errors.title} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="stocktake-notes">یادداشت</Label>
                                <Input
                                    id="stocktake-notes"
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={2000}
                                />
                                <InputError message={form.errors.notes} />
                            </div>
                            <div className="flex items-center justify-end md:col-span-3">
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        branches.length === 0 ||
                                        !form.data.branch_id
                                    }
                                >
                                    {form.processing
                                        ? 'در حال ایجاد...'
                                        : 'ایجاد جلسه و snapshot دارایی‌ها'}
                                </Button>
                            </div>
                        </form>
                        {branches.length === 0 && (
                            <p className="mt-3 text-sm text-muted-foreground">
                                برای شروع شمارش، شعبه‌ای با دسترسی مدیریتی لازم
                                است.
                            </p>
                        )}
                    </section>
                )}

                <section className="space-y-3">
                    <div>
                        <h2 className="text-lg font-bold">
                            جلسات موجودی‌برداری
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            جلسات اخیر و وضعیت تعیین تکلیف اقلام ثبت‌شده.
                        </p>
                    </div>
                    {stocktakes.length === 0 ? (
                        <div className="rounded-2xl border border-dashed p-8 text-center">
                            <h3 className="font-semibold">
                                هنوز جلسه‌ای ثبت نشده است.
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                برای مقایسه دفتر دارایی با شمارش فیزیکی، یک جلسه
                                در سطح شعبه ایجاد کنید.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3 lg:grid-cols-2">
                            {stocktakes.map((stocktake) => (
                                <article
                                    key={stocktake.id}
                                    className="rounded-2xl border bg-card p-4 shadow-sm"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h3 className="font-semibold">
                                                {stocktake.title}
                                            </h3>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {stocktake.branchName} ·{' '}
                                                {stocktake.createdBy ??
                                                    'سامانه'}
                                            </p>
                                        </div>
                                        <Badge
                                            variant={
                                                stocktake.status === 'completed'
                                                    ? 'default'
                                                    : stocktake.status ===
                                                        'cancelled'
                                                      ? 'destructive'
                                                      : 'secondary'
                                            }
                                        >
                                            {statusLabel[stocktake.status]}
                                        </Badge>
                                    </div>
                                    <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                کل اقلام
                                            </p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">
                                                {stocktake.assetCount.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                شمارش‌شده
                                            </p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">
                                                {stocktake.countedCount.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                پیدا‌شده
                                            </p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">
                                                {stocktake.foundCount.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-xl bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                پیدا‌نشده
                                            </p>
                                            <p className="mt-1 text-lg font-bold tabular-nums">
                                                {stocktake.missingCount.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-xs text-muted-foreground">
                                            {stocktake.startedAt
                                                ? new Date(
                                                      stocktake.startedAt,
                                                  ).toLocaleString('fa-IR')
                                                : 'زمان نامشخص'}
                                        </p>
                                        <Link
                                            href={
                                                '/workspaces/' +
                                                workspace.id +
                                                '/fixed-assets/stocktakes/' +
                                                stocktake.id
                                            }
                                            className="text-sm font-semibold text-primary hover:underline"
                                        >
                                            مشاهده و ادامه شمارش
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
