import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    ArrowRight,
    ArrowLeft,
    CheckCircle2,
    CircleHelp,
    XCircle,
    Zap,
} from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Option = { key: string; label: string };
type Attempt = {
    id: number;
    gameKey: string;
    status: 'in_progress' | 'completed';
    scenarioVersion: number;
    rulesetVersion: number;
    currentStepIndex: number;
    stepsCount: number;
    completedSteps: number;
    stepFeedback: {
        stepIndex: number;
        stepKey: string;
        correct: boolean;
        attemptNumber: number;
        explanation: string;
    } | null;
    scenario: {
        title: string;
        description: string;
        question: string;
        stepTitle: string;
        difficulty: string;
        scenarioData: Record<string, string | number>;
        options: Option[];
        xpReward: number;
    };
    result: {
        answerCode: string;
        correct: boolean;
        score: number;
        xpAwarded: number;
        correctOption: string;
        explanation: string;
    } | null;
};
type Game = { key: string; title: string };
type Props = { attempt: Attempt; game: Game };
const number = (value: number) => value.toLocaleString('fa-IR');

export default function LenyaClubGameAttempt({ attempt, game }: Props) {
    const form = useForm({
        answer_code: '',
        step_index: attempt.currentStepIndex,
    });
    const data = attempt.scenario.scenarioData;
    const result = attempt.result;
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'بازی‌ها', href: '/club/games' },
                { title: game.title, href: '/club/games/' + game.key },
                {
                    title: 'سناریو',
                    href: '/club/games/' + game.key + '/attempts/' + attempt.id,
                },
            ]}
        >
            <Head title={attempt.scenario.title} />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>{attempt.scenario.title}</>}
                    description={<>{attempt.scenario.description}</>}
                    backAction={
                        <>
                            <Link
                                href={'/club/games/' + game.key}
                                className="inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight className="size-4" /> بازگشت به بازی
                            </Link>
                        </>
                    }
                    eyebrow={
                        <>
                            {game.title} ·{' '}
                            {attempt.scenario.difficulty === 'easy'
                                ? 'آسان'
                                : attempt.scenario.difficulty === 'medium'
                                  ? 'متوسط'
                                  : 'پیشرفته'}
                        </>
                    }
                ></PageContextHeader>

                <Card className="overflow-hidden">
                    <CardHeader className="border-b bg-muted/20">
                        <CardTitle className="flex items-center gap-2">
                            <CircleHelp className="size-5 text-primary" /> صورت
                            مسئله
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-5 p-5">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {Object.entries(data).map(([key, value]) => (
                                <div
                                    key={key}
                                    className="rounded-xl border bg-background p-3"
                                >
                                    <p className="text-[11px] text-muted-foreground">
                                        {key}
                                    </p>
                                    <p className="mt-1 text-lg font-black tabular-nums">
                                        {typeof value === 'number'
                                            ? number(value)
                                            : value}
                                    </p>
                                </div>
                            ))}
                        </div>
                        {attempt.stepsCount > 1 && (
                            <div className="space-y-2 rounded-2xl border bg-muted/30 p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span className="font-bold">
                                        {attempt.scenario.stepTitle ||
                                            'مرحله آموزشی'}
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        مرحله{' '}
                                        {number(
                                            Math.min(
                                                attempt.currentStepIndex + 1,
                                                attempt.stepsCount,
                                            ),
                                        )}{' '}
                                        از {number(attempt.stepsCount)}
                                    </span>
                                </div>
                                <div
                                    className="h-2 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    aria-label="پیشرفت مراحل سناریو"
                                    aria-valuemin={0}
                                    aria-valuemax={attempt.stepsCount}
                                    aria-valuenow={
                                        attempt.status === 'completed'
                                            ? attempt.stepsCount
                                            : attempt.currentStepIndex
                                    }
                                >
                                    <div
                                        className="h-full rounded-full bg-primary transition-[width] duration-500 motion-reduce:transition-none"
                                        style={{
                                            width:
                                                ((attempt.status === 'completed'
                                                    ? attempt.stepsCount
                                                    : attempt.currentStepIndex) /
                                                    attempt.stepsCount) *
                                                    100 +
                                                '%',
                                        }}
                                    />
                                </div>
                                <p className="text-[11px] text-muted-foreground">
                                    {number(attempt.completedSteps)} مرحله با
                                    پاسخ درست ثبت شده است؛ خروج از صفحه پیشرفت
                                    را حذف نمی‌کند.
                                </p>
                            </div>
                        )}
                        <p className="text-sm leading-8">
                            {attempt.scenario.question}
                        </p>
                        {attempt.stepFeedback &&
                            attempt.status !== 'completed' && (
                                <div
                                    role="status"
                                    className={
                                        'rounded-2xl border p-4 ' +
                                        (attempt.stepFeedback.correct
                                            ? 'border-emerald-500/30 bg-emerald-500/5'
                                            : 'border-amber-500/30 bg-amber-500/5')
                                    }
                                >
                                    <p className="flex items-center gap-2 text-sm font-bold">
                                        {attempt.stepFeedback.correct ? (
                                            <CheckCircle2 className="size-5 text-emerald-600" />
                                        ) : (
                                            <XCircle className="size-5 text-amber-600" />
                                        )}
                                        {attempt.stepFeedback.correct
                                            ? 'مرحله با موفقیت ثبت شد؛ به مرحله بعد برو.'
                                            : 'این پاسخ درست نبود؛ می‌توانی همین مرحله را دوباره امتحان کنی.'}
                                    </p>
                                    <p className="mt-2 text-xs leading-6 text-muted-foreground">
                                        {attempt.stepFeedback.explanation}
                                    </p>
                                </div>
                            )}
                        {!result ? (
                            <form
                                className="space-y-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.transform((data) => ({
                                        ...data,
                                        step_index: attempt.currentStepIndex,
                                    }));
                                    form.post(
                                        '/club/games/' +
                                            game.key +
                                            '/attempts/' +
                                            attempt.id +
                                            '/submit',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                form.reset('answer_code'),
                                        },
                                    );
                                }}
                            >
                                <fieldset className="space-y-3">
                                    <legend className="mb-2 text-sm font-bold">
                                        بهترین تصمیم را انتخاب کن
                                    </legend>
                                    {attempt.scenario.options.map((option) => (
                                        <label
                                            key={option.key}
                                            className={
                                                'flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition focus-within:ring-2 focus-within:ring-ring hover:border-primary/40 ' +
                                                (form.data.answer_code ===
                                                option.key
                                                    ? 'border-primary bg-primary/5'
                                                    : 'bg-background')
                                            }
                                        >
                                            <input
                                                type="radio"
                                                name="answer_code"
                                                value={option.key}
                                                className="mt-1 size-4 accent-primary"
                                                checked={
                                                    form.data.answer_code ===
                                                    option.key
                                                }
                                                onChange={() =>
                                                    form.setData(
                                                        'answer_code',
                                                        option.key,
                                                    )
                                                }
                                            />
                                            <span className="text-sm leading-7">
                                                {option.label}
                                            </span>
                                        </label>
                                    ))}
                                </fieldset>
                                {form.errors.answer_code && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.answer_code}
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    disabled={
                                        !form.data.answer_code ||
                                        form.processing
                                    }
                                >
                                    ثبت تصمیم و مشاهده نتیجه{' '}
                                    <ArrowLeft className="mr-2 size-4" />
                                </Button>
                            </form>
                        ) : (
                            <div className="space-y-4">
                                <div
                                    className={
                                        'flex items-center gap-3 rounded-2xl border p-4 ' +
                                        (result.correct
                                            ? 'border-emerald-500/30 bg-emerald-500/5'
                                            : 'border-amber-500/30 bg-amber-500/5')
                                    }
                                >
                                    {result.correct ? (
                                        <CheckCircle2 className="size-7 text-emerald-600" />
                                    ) : (
                                        <XCircle className="size-7 text-amber-600" />
                                    )}
                                    <div>
                                        <p className="font-bold">
                                            {result.correct
                                                ? 'تصمیم درست بود!'
                                                : 'این بار انتخاب دقیق نبود.'}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            امتیاز تمرین: {number(result.score)}{' '}
                                            از ۱۰۰ · XP ثبت‌شده:{' '}
                                            {number(result.xpAwarded)}
                                        </p>
                                    </div>
                                </div>
                                <div className="rounded-2xl border bg-muted/30 p-4">
                                    <p className="font-bold">توضیح آموزشی</p>
                                    <p className="mt-2 text-sm leading-8 text-muted-foreground">
                                        {result.explanation}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-3">
                                    <Button asChild>
                                        <Link href={'/club/games/' + game.key}>
                                            سناریوی بعدی
                                        </Link>
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <Link href="/club">
                                            بازگشت به Lenya Club
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
                <div className="flex items-start gap-3 text-xs leading-6 text-muted-foreground">
                    <Zap className="mt-1 size-4 shrink-0 text-primary" /> پاداش
                    XP فقط پس از تکمیل همه مراحل و بررسی نهایی سرور ثبت می‌شود؛
                    تلاش دوباره برای یک مرحله، پیشرفت مراحل قبلی را از بین
                    نمی‌برد.
                    <span className="sr-only">
                        نسخه سناریو {attempt.scenarioVersion} و نسخه قواعد{' '}
                        {attempt.rulesetVersion}
                    </span>
                </div>
            </main>
        </AppLayout>
    );
}
