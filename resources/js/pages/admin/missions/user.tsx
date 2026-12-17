import { Head, useForm } from '@inertiajs/react';
import { Wallet } from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Ledger = {
    id: number;
    entry_type: string;
    points_delta: number;
    balance_after: number;
    reason: string | null;
    expires_at: string | null;
    occurred_at: string;
};

type Progress = {
    id: number;
    status: string;
    review_note: string | null;
    mission: { title: string; points_reward: number } | null;
};

type Redemption = {
    id: number;
    status: string;
    points_cost_snapshot: number;
    starts_at: string | null;
    ends_at: string | null;
    reward: { title: string } | null;
};

type Props = {
    operationKey: string;
    user: { id: number; name: string; email: string };
    balance: number;
    ledger: Ledger[];
    progress: Progress[];
    redemptions: Redemption[];
};

export default function MissionsUserDetail({
    user,
    balance,
    ledger,
    progress,
    redemptions,
    operationKey,
}: Props) {
    const form = useForm({
        points: '',
        reason: '',
        expires_at: '',
        operation_key: operationKey,
    });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'کاربران', href: '/admin/growth/missions/users' },
                {
                    title: user.name,
                    href: '/admin/growth/missions/users/' + user.id,
                },
            ]}
        >
            <Head title={'کیف امتیاز ' + user.name} />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header>
                    <p className="text-sm text-muted-foreground">
                        {user.email}
                    </p>
                    <h1 className="mt-1 text-3xl font-black">{user.name}</h1>
                </header>

                <Card>
                    <CardContent className="flex items-center gap-4 p-6">
                        <span className="rounded-2xl bg-primary/10 p-4 text-primary">
                            <Wallet className="size-7" />
                        </span>
                        <div>
                            <p className="text-sm text-muted-foreground">
                                موجودی قابل استفاده
                            </p>
                            <p className="text-3xl font-black tabular-nums">
                                {balance.toLocaleString('fa-IR')} امتیاز
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>افزایش یا کاهش دستی امتیاز</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="grid gap-3 sm:grid-cols-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.post(
                                    '/admin/growth/missions/users/' +
                                        user.id +
                                        '/points',
                                    {
                                        onSuccess: () => {
                                            form.reset(
                                                'points',
                                                'reason',
                                                'expires_at',
                                            );
                                            form.setData(
                                                'operation_key',
                                                'admin-adjust:' +
                                                    crypto.randomUUID(),
                                            );
                                        },
                                    },
                                );
                            }}
                        >
                            <label className="space-y-1 text-sm">
                                <span>مقدار امتیاز (منفی برای کسر)</span>
                                <input
                                    required
                                    type="number"
                                    min="-100000000"
                                    max="100000000"
                                    className="h-10 w-full rounded-xl border bg-background px-3"
                                    value={form.data.points}
                                    onChange={(event) =>
                                        form.setData(
                                            'points',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm sm:col-span-2">
                                <span>علت (الزامی)</span>
                                <input
                                    required
                                    minLength={5}
                                    maxLength={500}
                                    className="h-10 w-full rounded-xl border bg-background px-3"
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>انقضای امتیاز افزوده‌شده</span>
                                <Input
                                    type="datetime-local"
                                    value={form.data.expires_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'expires_at',
                                            event.target.value,
                                        )
                                    }
                                    className="h-10 w-full rounded-xl border bg-background px-3"
                                />
                            </label>
                            <div className="flex items-end">
                                <Button disabled={form.processing}>
                                    ثبت تراکنش
                                </Button>
                            </div>
                            {Object.entries(form.errors).map(([key, error]) => (
                                <p
                                    key={key}
                                    className="text-xs text-destructive sm:col-span-3"
                                >
                                    {error}
                                </p>
                            ))}
                        </form>
                    </CardContent>
                </Card>

                <section className="grid gap-6 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>تاریخچه تراکنش‌ها</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {ledger.map((entry) => (
                                <div
                                    key={entry.id}
                                    className="flex items-center justify-between gap-3 border-b pb-3 last:border-0"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">
                                            {entry.reason || entry.entry_type}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {new Intl.DateTimeFormat('fa-IR', {
                                                dateStyle: 'medium',
                                                timeZone: 'Asia/Tehran',
                                            }).format(
                                                new Date(entry.occurred_at),
                                            )}
                                        </p>
                                    </div>
                                    <span
                                        className={
                                            'font-bold ' +
                                            (entry.points_delta > 0
                                                ? 'text-emerald-600'
                                                : 'text-rose-600')
                                        }
                                    >
                                        {entry.points_delta > 0 ? '+' : ''}
                                        {entry.points_delta.toLocaleString(
                                            'fa-IR',
                                        )}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>مأموریت‌های کاربر</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {progress.map((item) => (
                                <div
                                    key={item.id}
                                    className="border-b pb-3 last:border-0"
                                >
                                    <p className="font-medium">
                                        {item.mission?.title || 'مأموریت'}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {item.status} ·{' '}
                                        {item.mission?.points_reward || 0}{' '}
                                        امتیاز
                                    </p>
                                    {item.review_note && (
                                        <p className="text-xs text-muted-foreground">
                                            {item.review_note}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>دریافت‌های پاداش</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {redemptions.map((item) => (
                            <div
                                key={item.id}
                                className="flex justify-between gap-3 border-b pb-3 last:border-0"
                            >
                                <div>
                                    <p className="font-medium">
                                        {item.reward?.title || 'پاداش'}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.points_cost_snapshot.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        امتیاز
                                    </p>
                                </div>
                                <span className="text-xs">{item.status}</span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </main>
        </AppLayout>
    );
}
