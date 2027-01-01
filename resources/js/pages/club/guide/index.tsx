import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import {
    ArrowRight,
    BookOpen,
    CheckCircle2,
    Lightbulb,
    LockKeyhole,
} from 'lucide-react';

type Completion = {
    id: number;
    correctAnswers: number;
    completedAt: string;
} | null;

type Props = {
    completion: Completion;
    guideVersion: string;
};

const questions = [
    {
        key: 'profit',
        title: '۱. سود خالص چگونه محاسبه می‌شود؟',
        hint: 'درآمد فروش را با مجموع هزینه‌های همان دوره مقایسه کن.',
        options: [
            { value: 'net-profit', label: 'درآمد منهای هزینه‌ها' },
            { value: 'revenue', label: 'فقط مجموع درآمد فروش' },
            { value: 'costs', label: 'فقط مجموع هزینه‌ها' },
        ],
    },
    {
        key: 'reorder',
        title: '۲. نقطه سفارش مجدد در این مثال چند است؟',
        hint: 'فروش روزانه ۱۲ عدد، زمان تأمین ۳ روز و موجودی اطمینان ۱۰ عدد است.',
        options: [
            { value: '46', label: '۴۶ عدد' },
            { value: '38', label: '۳۸ عدد' },
            { value: '12', label: '۱۲ عدد' },
        ],
    },
    {
        key: 'points',
        title: '۳. امتیازهای Lenya چه تفاوتی دارند؟',
        hint: 'پیشرفت شخصی، مأموریت‌های پلتفرم و وفاداری هر کسب‌وکار سه مفهوم جدا هستند.',
        options: [
            {
                value: 'separate',
                label: 'Club XP، امتیاز مأموریت و Loyalty جدا هستند.',
            },
            {
                value: 'shared',
                label: 'همه در یک کیف امتیاز مشترک ذخیره می‌شوند.',
            },
            {
                value: 'xp',
                label: 'فقط XP وجود دارد و بقیه نام‌های دیگر آن‌اند.',
            },
        ],
    },
] as const;

export default function LenyaClubGuide({ completion, guideVersion }: Props) {
    const form = useForm({
        answers: {
            profit: '',
            reorder: '',
            points: '',
        },
    });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'راهنمای تعاملی', href: '/club/guide' },
            ]}
        >
            <Head title="راهنمای تعاملی Lenya Club" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>راهنمای تعاملی باشگاه</>}
                    description={
                        <>
                            سه مفهوم کاربردی را مرور کن و یادگیری را با یک آزمون
                            کوتاه تثبیت کن. پاسخ‌ها در سرور بررسی می‌شوند.
                        </>
                    }
                    backAction={
                        <Link
                            href="/club"
                            className="inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                        >
                            <ArrowRight className="size-4" /> بازگشت به باشگاه
                        </Link>
                    }
                    eyebrow={<>یادگیری کوتاه · بدون محدودیت زمانی</>}
                >
                    <div className="relative overflow-hidden rounded-[2rem] border border-primary/15 bg-gradient-to-br from-primary/10 via-card to-card p-6 sm:p-8">
                        <div className="flex items-start gap-4">
                            <span className="flex size-14 shrink-0 items-center justify-center rounded-2xl border bg-background/80 text-primary">
                                <BookOpen className="size-7" />
                            </span>
                            <div className="space-y-2">
                                <h2 className="text-lg font-black">
                                    یادگیری با مثال‌های واقعی‌نما
                                </h2>
                                <p className="text-sm leading-7 text-muted-foreground">
                                    این راهنما فقط آموزشی است؛ هیچ تراکنش،
                                    موجودی یا اطلاعات مالی واقعی را تغییر نمی‌دهد.
                                    می‌توانی بدون عجله پاسخ بدهی و در صورت اشتباه
                                    دوباره تلاش کنی.
                                </p>
                            </div>
                        </div>
                    </div>
                </PageContextHeader>

                {completion ? (
                    <Card className="border-emerald-500/30">
                        <CardContent className="flex items-start gap-3 p-6">
                            <CheckCircle2 className="mt-1 size-6 shrink-0 text-emerald-600" />
                            <div>
                                <h2 className="font-bold">
                                    راهنما تکمیل شده است
                                </h2>
                                <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                    هر سه پاسخ درست ثبت شده‌اند. نتیجه به حساب
                                    کاربری تو متصل است و با ورود از دستگاه دیگر
                                    نیز باقی می‌ماند.
                                </p>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    نسخه راهنما: {guideVersion}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Lightbulb className="size-5 text-primary" />
                                آزمون سه‌مرحله‌ای
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="space-y-6"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.post('/club/guide/complete', {
                                        preserveScroll: true,
                                    });
                                }}
                            >
                                {questions.map((question) => (
                                    <fieldset
                                        key={question.key}
                                        className="space-y-3 rounded-2xl border bg-background/70 p-4"
                                    >
                                        <legend className="px-1 text-sm font-bold">
                                            {question.title}
                                        </legend>
                                        <p className="text-xs leading-6 text-muted-foreground">
                                            {question.hint}
                                        </p>
                                        <div className="space-y-2">
                                            {question.options.map((option) => (
                                                <label
                                                    key={option.value}
                                                    className="flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition focus-within:ring-2 focus-within:ring-ring hover:border-primary/40"
                                                >
                                                    <input
                                                        type="radio"
                                                        name={question.key}
                                                        value={option.value}
                                                        checked={
                                                            form.data.answers[
                                                                question.key
                                                            ] === option.value
                                                        }
                                                        onChange={() =>
                                                            form.setData(
                                                                'answers',
                                                                {
                                                                    ...form.data
                                                                        .answers,
                                                                    [question.key]:
                                                                        option.value,
                                                                },
                                                            )
                                                        }
                                                        className="size-4 accent-primary"
                                                    />
                                                    <span className="text-sm leading-6">
                                                        {option.label}
                                                    </span>
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                ))}
                                {form.errors.answers && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.answers}
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        Object.values(form.data.answers).some(
                                            (value) => !value,
                                        )
                                    }
                                >
                                    {form.processing
                                        ? 'در حال بررسی پاسخ‌ها…'
                                        : 'بررسی و ثبت تکمیل راهنما'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <div className="flex items-start gap-3 rounded-2xl border bg-muted/30 p-4 text-xs leading-6 text-muted-foreground">
                    <LockKeyhole className="mt-1 size-4 shrink-0" />
                    تکمیل راهنما فقط پس از بررسی پاسخ‌ها و ثبت نتیجه در سرور
                    پذیرفته می‌شود؛ ارسال تکراری پاداش اضافه ایجاد نمی‌کند.
                </div>
            </main>
        </AppLayout>
    );
}
