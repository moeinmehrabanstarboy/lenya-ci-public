import { useCallback, useState } from 'react';
import { Head } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowUpLeft,
    BadgeCheck,
    Lightbulb,
    Megaphone,
    MessageSquareText,
    Sparkles,
    WandSparkles,
} from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';
import FlameLivingAvatar from '@/components/ai/flame-living-avatar';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { AiFlameExpression } from '@/lib/ai/types';
import type { FlameAssistantStatus } from '@/components/ai/flame-avatar-state';

type Prompt = {
    key: string;
    title: string;
    description: string;
    prompt: string;
};
type Props = {
    dailySuggestion: Prompt;
    prompts: Prompt[];
    quota: { limit: number; used: number; remaining: number; resetsAt: string };
};
type PromptRequest = { id: string; content: string };

export default function LenyaClubFlameLab({
    dailySuggestion,
    prompts,
    quota: initialQuota,
}: Props) {
    const [promptRequest, setPromptRequest] = useState<PromptRequest | null>(
        null,
    );
    const [assistantStatus, setAssistantStatus] =
        useState<FlameAssistantStatus>('ready');
    const [assistantExpression, setAssistantExpression] =
        useState<AiFlameExpression | null>(null);
    const [quota, setQuota] = useState(initialQuota);
    const [quotaMessage, setQuotaMessage] = useState<string | null>(null);

    const requestPrompt = useCallback((prompt: string) => {
        setPromptRequest({
            id:
                'club-flame-' +
                Date.now() +
                '-' +
                Math.random().toString(36).slice(2, 8),
            content: prompt,
        });
    }, []);

    const completePrompt = useCallback((id: string) => {
        setPromptRequest((current) => (current?.id === id ? null : current));
    }, []);

    const reserveRequest = useCallback(async (): Promise<boolean> => {
        try {
            const csrfToken = document.querySelector<HTMLMetaElement>(
                'meta[name="csrf-token"]',
            )?.content;
            const requestKey = window.crypto?.randomUUID
                ? window.crypto.randomUUID()
                : 'club-flame-' +
                  Date.now() +
                  '-' +
                  Math.random().toString(36).slice(2, 12);
            const response = await fetch('/club/flame/reserve', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({ request_key: requestKey }),
            });
            const result = (await response.json()) as typeof initialQuota & {
                allowed: boolean;
            };
            setQuota({
                limit: result.limit,
                used: result.used,
                remaining: result.remaining,
                resetsAt: result.resetsAt,
            });

            if (!response.ok || !result.allowed) {
                setQuotaMessage(
                    'سهمیه روزانه آزمایشگاه شعله به پایان رسیده است. پس از شروع روز بعد دوباره می‌توانی درخواست بفرستی.',
                );
                return false;
            }

            setQuotaMessage(null);
            return true;
        } catch {
            setQuotaMessage(
                'ثبت سهمیه انجام نشد؛ برای جلوگیری از ارسال بدون کنترل مصرف، درخواست فعلاً ارسال نشد.',
            );
            return false;
        }
    }, []);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'آزمایشگاه شعله', href: '/club/flame' },
            ]}
        >
            <Head title="آزمایشگاه هوشمند شعله" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="flex flex-col gap-2">
                    <p className="inline-flex items-center gap-2 text-sm font-bold text-primary">
                        <Sparkles className="size-4" /> فضای شخصی ایده‌پردازی
                    </p>
                    <h1 className="text-3xl font-black tracking-tight">
                        آزمایشگاه هوشمند شعله
                    </h1>
                    <p className="max-w-3xl text-sm leading-7 text-muted-foreground">
                        برای تبلیغات، معرفی محصول، نام‌گذاری و تصمیم‌های روزمره
                        کسب‌وکار با شعله گفت‌وگو کن. مکالمه این بخش در محدوده
                        خصوصی حساب کاربری آغاز می‌شود.
                    </p>
                </header>

                <section className="grid gap-4 xl:grid-cols-[0.8fr_1.2fr]">
                    <div className="space-y-4">
                        <Card className="relative overflow-hidden border-primary/15 bg-gradient-to-br from-primary/10 via-card to-card">
                            <CardContent className="relative flex min-h-64 flex-col items-center justify-center gap-3 p-5 text-center">
                                <div className="pointer-events-none absolute -top-16 -left-12 size-48 rounded-full bg-primary/10 blur-3xl" />
                                <FlameLivingAvatar
                                    active
                                    status={assistantStatus}
                                    variant="hero"
                                    showMicrophone={false}
                                    expression={assistantExpression}
                                    label="شعله در آزمایشگاه هوشمند"
                                    onFlameClick={() =>
                                        setAssistantExpression(null)
                                    }
                                />
                                <div className="relative">
                                    <p className="font-bold">
                                        شعله آماده همکاری است
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        ایده‌ها را بررسی کن؛ تصمیم نهایی با توست.
                                    </p>
                                    <p className="mt-2 text-xs font-semibold text-primary">
                                        سهمیه امروز:{' '}
                                        {quota.remaining.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        از {quota.limit.toLocaleString('fa-IR')}{' '}
                                        درخواست
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-primary/15">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Lightbulb className="size-5 text-primary" />
                                    پیشنهاد روز
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <h2 className="font-bold">
                                    {dailySuggestion.title}
                                </h2>
                                <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                    {dailySuggestion.description}
                                </p>
                                <button
                                    type="button"
                                    onClick={() =>
                                        requestPrompt(dailySuggestion.prompt)
                                    }
                                    className="mt-4 inline-flex min-h-10 items-center gap-2 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:brightness-105 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    شروع با پیشنهاد روز{' '}
                                    <ArrowLeft className="size-4" />
                                </button>
                            </CardContent>
                        </Card>

                        <section className="space-y-3">
                            <div>
                                <h2 className="text-lg font-black">
                                    میان‌برهای هوشمند
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    یک مسیر را انتخاب کن تا پرسش آماده وارد
                                    گفت‌وگو شود.
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {prompts.map((prompt, index) => {
                                    const icons = [
                                        Megaphone,
                                        WandSparkles,
                                        MessageSquareText,
                                        BadgeCheck,
                                    ];
                                    const Icon = icons[index % icons.length];
                                    return (
                                        <button
                                            type="button"
                                            key={prompt.key}
                                            onClick={() =>
                                                requestPrompt(prompt.prompt)
                                            }
                                            className="group rounded-2xl border bg-card p-4 text-right transition hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transform-none motion-reduce:transition-none"
                                        >
                                            <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                                <Icon className="size-5" />
                                            </span>
                                            <span className="mt-3 block text-sm font-bold">
                                                {prompt.title}
                                            </span>
                                            <span className="mt-1 block text-xs leading-6 text-muted-foreground">
                                                {prompt.description}
                                            </span>
                                            <span className="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-primary">
                                                شروع گفت‌وگو{' '}
                                                <ArrowUpLeft className="size-3.5 transition-transform group-hover:-translate-x-0.5" />
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </section>
                    </div>

                    <Card className="min-h-[720px] overflow-hidden border-border/70">
                        <CardHeader className="border-b bg-muted/20 py-3">
                            <CardTitle className="flex items-center justify-between gap-3 text-base">
                                <span className="flex items-center gap-2">
                                    <Sparkles className="size-5 text-primary" />
                                    گفت‌وگوی خصوصی با شعله
                                </span>
                                <span className="rounded-full border bg-background px-2.5 py-1 text-[10px] font-semibold text-muted-foreground">
                                    فضای شخصی
                                </span>
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="h-[660px] p-0">
                            <AssistantChat
                                variant="panel"
                                lockPrivateScope
                                onBeforeSend={reserveRequest}
                                promptRequest={promptRequest}
                                onPromptRequestComplete={completePrompt}
                                onAssistantStatusChange={setAssistantStatus}
                                onAssistantExpressionChange={
                                    setAssistantExpression
                                }
                            />
                        </CardContent>
                    </Card>
                </section>

                <p className="text-xs leading-6 text-muted-foreground">
                    {quotaMessage && (
                        <span
                            role="alert"
                            className="block rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-amber-700"
                        >
                            {quotaMessage}
                        </span>
                    )}
                    گفت‌وگوهای متنی به‌تنهایی XP تولید نمی‌کنند. پاداش پیشرفت فقط
                    برای فعالیت‌های آموزشی و نتیجه‌های معتبرِ بررسی‌شده در سرور ثبت
                    خواهد شد.
                </p>
            </main>
        </AppLayout>
    );
}
