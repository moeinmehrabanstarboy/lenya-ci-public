import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    ArrowLeft,
    Boxes,
    ChartNoAxesCombined,
    Sparkles,
    Trophy,
    Zap,
} from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Game = {
    key: 'inventory' | 'financial';
    title: string;
    subtitle: string;
    description: string;
    activeScenarios: number;
    completedThisWeek: number;
    remainingThisWeek: number;
    activeAttempt: number | null;
};

type Props = { games: Game[] };
const number = (value: number) => value.toLocaleString('fa-IR');

export default function LenyaClubGamesIndex({ games }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'بازی‌های آموزشی', href: '/club/games' },
            ]}
        >
            <Head title="بازی‌های آموزشی Lenya Club" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>بازی‌های آموزشی</>}
                    description={
                        <>
                            همه سناریوها تمرینی و مستقل هستند؛ هیچ تصمیمی موجودی
                            واقعی، حسابداری یا اطلاعات Workspace تو را تغییر
                            نمی‌دهد.
                        </>
                    }
                    eyebrow={
                        <>
                            <Sparkles className="size-4" /> یادگیری در قالب
                            تجربه
                        </>
                    }
                ></PageContextHeader>

                <section className="grid gap-4 lg:grid-cols-2">
                    {games.map((game) => {
                        const inventory = game.key === 'inventory';
                        const Icon = inventory ? Boxes : ChartNoAxesCombined;
                        return (
                            <Card
                                key={game.key}
                                className="overflow-hidden border-border/70 transition-shadow hover:shadow-md motion-reduce:transition-none"
                            >
                                <CardHeader className="pb-3">
                                    <div className="flex items-start justify-between gap-4">
                                        <span className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                            <Icon className="size-7" />
                                        </span>
                                        <span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold">
                                            {inventory
                                                ? 'عملیات و انبار'
                                                : 'مدیریت مالی'}
                                        </span>
                                    </div>
                                    <CardTitle className="pt-3 text-xl">
                                        {game.title}
                                    </CardTitle>
                                    <p className="text-sm font-medium text-primary">
                                        {game.subtitle}
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm leading-7 text-muted-foreground">
                                        {game.description}
                                    </p>
                                    <div className="mt-5 grid grid-cols-3 gap-2">
                                        <div className="rounded-xl bg-muted/50 p-3">
                                            <p className="text-lg font-black tabular-nums">
                                                {number(game.activeScenarios)}
                                            </p>
                                            <p className="mt-1 text-[11px] text-muted-foreground">
                                                سناریوی فعال
                                            </p>
                                        </div>
                                        <div className="rounded-xl bg-muted/50 p-3">
                                            <p className="text-lg font-black tabular-nums">
                                                {number(game.completedThisWeek)}
                                            </p>
                                            <p className="mt-1 text-[11px] text-muted-foreground">
                                                انجام این هفته
                                            </p>
                                        </div>
                                        <div className="rounded-xl bg-muted/50 p-3">
                                            <p className="text-lg font-black tabular-nums">
                                                {number(game.remainingThisWeek)}
                                            </p>
                                            <p className="mt-1 text-[11px] text-muted-foreground">
                                                باقی‌مانده
                                            </p>
                                        </div>
                                    </div>
                                    <Link
                                        href={'/club/games/' + game.key}
                                        className="mt-5 inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground transition hover:brightness-105 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        {game.activeAttempt
                                            ? 'ادامه بازی'
                                            : 'مشاهده مراحل'}
                                        <ArrowLeft className="size-4" />
                                    </Link>
                                </CardContent>
                            </Card>
                        );
                    })}
                </section>

                <div className="flex items-start gap-3 rounded-2xl border border-primary/15 bg-primary/[0.04] p-4">
                    <Trophy className="mt-0.5 size-5 shrink-0 text-primary" />
                    <p className="text-sm leading-7 text-muted-foreground">
                        XP فقط پس از بررسی پاسخ در سرور ثبت می‌شود. هر سناریو در
                        هر هفته برای هر کاربر یک‌بار پاداش دارد و سقف روزانه و
                        هفتگی باشگاه نیز اعمال می‌شود.
                    </p>
                    <Zap className="mt-0.5 size-5 shrink-0 text-primary" />
                </div>
            </main>
        </AppLayout>
    );
}
