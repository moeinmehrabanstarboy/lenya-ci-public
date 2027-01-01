import { Head, Link, router } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    ArrowLeft,
    Boxes,
    ChartNoAxesCombined,
    CircleHelp,
    Play,
    Trophy,
} from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Game = {
    key: string;
    title: string;
    subtitle: string;
    description: string;
};
type Attempt = { id: number; status: string };
type Props = {
    game: Game;
    activeAttempt: Attempt | null;
    recentAttempt: {
        id: number;
        status: string;
        result: { correct: boolean; score: number; xpAwarded: number } | null;
    } | null;
};

export default function LenyaClubGameShow({
    game,
    activeAttempt,
    recentAttempt,
}: Props) {
    const Icon = game.key === 'inventory' ? Boxes : ChartNoAxesCombined;
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'بازی‌ها', href: '/club/games' },
                { title: game.title, href: '/club/games/' + game.key },
            ]}
        >
            <Head title={game.title} />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <Link
                    href="/club/games"
                    className="inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" /> همه بازی‌ها
                </Link>
                <PageContextHeader
                    title={<>{game.title}</>}
                    description={<>{game.subtitle}</>}
                    backAction={
                        <>
                            <Link
                                href="/club/games"
                                className="inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                            >
                                <ArrowLeft className="size-4" /> همه بازی‌ها
                            </Link>
                        </>
                    }
                    eyebrow={<>تمرین تعاملی Lenya Club</>}
                >
                    <div className="relative overflow-hidden rounded-[2rem] border border-primary/15 bg-gradient-to-br from-primary/10 via-card to-card p-6 sm:p-8">
                        <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
                            <span className="flex size-16 items-center justify-center rounded-2xl border bg-background/80 text-primary">
                                <Icon className="size-8" />
                            </span>
                            <div>
                                <p className="mt-3 max-w-2xl text-sm leading-7 text-muted-foreground">
                                    {game.description}
                                </p>
                            </div>
                        </div>
                    </div>
                </PageContextHeader>

                {activeAttempt ? (
                    <Card>
                        <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="font-bold">
                                    یک چالش نیمه‌تمام داری
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    می‌توانی از همان مرحله ادامه بدهی.
                                </p>
                            </div>
                            <Button asChild>
                                <Link
                                    href={
                                        '/club/games/' +
                                        game.key +
                                        '/attempts/' +
                                        activeAttempt.id
                                    }
                                >
                                    <Play className="ml-2 size-4" /> ادامه چالش
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CircleHelp className="size-5 text-primary" />{' '}
                                آماده تصمیم‌گیری هستی؟
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm leading-7 text-muted-foreground">
                                یک سناریوی تصادفی از سطح‌های فعال انتخاب می‌شود.
                                پس از ثبت پاسخ، نتیجه و توضیح آموزشی نمایش داده
                                می‌شود.
                            </p>
                            <Button
                                disabled={false}
                                onClick={() =>
                                    router.post(
                                        '/club/games/' + game.key + '/start',
                                    )
                                }
                            >
                                <Play className="ml-2 size-4" /> شروع سناریو
                            </Button>
                            {recentAttempt?.result && (
                                <p className="text-xs text-muted-foreground">
                                    آخرین نتیجه:{' '}
                                    {recentAttempt.result.correct
                                        ? 'پاسخ درست'
                                        : 'نیاز به تمرین بیشتر'}{' '}
                                    · {recentAttempt.result.score} امتیاز ·{' '}
                                    {recentAttempt.result.xpAwarded} XP
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="flex items-start gap-3 rounded-2xl border bg-muted/30 p-4 text-sm leading-7 text-muted-foreground">
                    <Trophy className="mt-1 size-4 shrink-0 text-primary" />
                    این بازی فقط از داده‌های سناریوی آزمایشی استفاده می‌کند و هیچ
                    عملیات واقعی در انبار، فروش یا حسابداری انجام نمی‌دهد.
                </div>
            </main>
        </AppLayout>
    );
}
