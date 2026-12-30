import { useEffect, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

type Props = {
    prompt: string;
    response: string | null;
    runtime_status: string;
    data_window: { from: string; to: string } | null;
};

export default function GrowthAgent({
    prompt,
    response,
    runtime_status,
    data_window,
}: Props) {
    const form = useForm({ prompt });
    const [elapsedSeconds, setElapsedSeconds] = useState(0);

    useEffect(() => {
        if (!form.processing) {
            return;
        }

        const startedAt = Date.now();
        const interval = window.setInterval(() => {
            setElapsedSeconds(Math.floor((Date.now() - startedAt) / 1000));
        }, 1000);

        return () => window.clearInterval(interval);
    }, [form.processing]);

    const elapsedLabel = `${String(Math.floor(elapsedSeconds / 60)).padStart(2, '0')}:${String(elapsedSeconds % 60).padStart(2, '0')}`;

    function submit(event: React.FormEvent) {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.post('/admin/growth/agent', {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setElapsedSeconds(0),
        });
    }

    return (
        <>
            <Head title="دستیار هوشمند رشد | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--agent mx-auto max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-4"
                    data-lenya-tour-target="admin-growth-agent-overview"
                >
                    <div>
                        <p className="text-sm font-bold text-emerald-700 dark:text-emerald-300">
                            LENYA GROWTH / AI STUDIO
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            دستیار هوشمند بازاریابی
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            تحلیل داده‌های تجمیعی Growth و تولید پیش‌نویس؛ بدون
                            اجرای عملیات خارجی.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                <section
                    className="rounded-2xl border bg-card p-5 sm:p-7"
                    data-lenya-tour-target="admin-growth-agent-data"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-black">
                                داده‌های مجاز Agent
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                فقط آمار تجمیعی سرنخ‌ها، صنایع و کمپین‌ها؛ بدون
                                اطلاعات تماس یا داده Tenantها.
                            </p>
                        </div>
                        <span
                            className={
                                'rounded-full px-3 py-1 text-xs ' +
                                (runtime_status === 'ready'
                                    ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300'
                                    : 'bg-amber-500/10 text-amber-800 dark:text-amber-300')
                            }
                        >
                            {runtime_status === 'ready'
                                ? 'Runtime آماده'
                                : runtime_status === 'idle'
                                  ? 'آماده درخواست'
                                  : 'Runtime در دسترس نیست'}
                        </span>
                    </div>
                    {data_window && (
                        <p className="mt-4 text-xs text-muted-foreground">
                            بازه داده: {data_window.from} تا {data_window.to}
                        </p>
                    )}
                    <form
                        onSubmit={submit}
                        data-lenya-tour-target="admin-growth-agent-prompt"
                        className="mt-6 space-y-3"
                    >
                        <label
                            htmlFor="growth-agent-prompt"
                            className="text-sm font-bold"
                        >
                            درخواست تحلیل یا تولید محتوا
                        </label>
                        <textarea
                            id="growth-agent-prompt"
                            rows={5}
                            maxLength={4000}
                            value={form.data.prompt}
                            onChange={(event) =>
                                form.setData('prompt', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.prompt)}
                            aria-describedby={
                                form.errors.prompt
                                    ? 'growth-agent-prompt-error'
                                    : undefined
                            }
                            placeholder="مثلاً: بر اساس وضعیت فعلی سرنخ‌ها، سه اقدام کم‌هزینه برای بهبود پیگیری پیشنهاد بده."
                            className="w-full rounded-xl border bg-background p-4 leading-8"
                        />
                        {form.errors.prompt && (
                            <p
                                id="growth-agent-prompt-error"
                                role="alert"
                                className="text-sm text-rose-600"
                            >
                                {form.errors.prompt}
                            </p>
                        )}

                        {form.processing && (
                            <>
                                <section
                                    className="growth-agent-thinking-panel"
                                    aria-busy={form.processing}
                                >
                                    <div
                                        className="growth-agent-orbit"
                                        aria-hidden="true"
                                    >
                                        <span className="growth-agent-orbit__ring growth-agent-orbit__ring--outer" />
                                        <span className="growth-agent-orbit__ring growth-agent-orbit__ring--inner" />
                                        <span className="growth-agent-orbit__core" />
                                    </div>
                                    <div className="growth-agent-thinking-copy">
                                        <p className="growth-agent-thinking-eyebrow">
                                            LENYA / THINKING
                                        </p>
                                        <h3 className="text-base font-black sm:text-lg">
                                            درخواست شما در حال پردازش است
                                        </h3>
                                        <p className="mt-1 text-sm leading-7 text-muted-foreground">
                                            دستیار مشغول آماده‌کردن پاسخ است.
                                            این نشانگر زنده است و درصد پیشرفت
                                            غیرواقعی نمایش نمی‌دهد.
                                        </p>
                                        <div
                                            className="growth-agent-thinking-wave"
                                            aria-hidden="true"
                                        >
                                            <span />
                                            <span />
                                            <span />
                                            <span />
                                            <span />
                                            <span />
                                            <span />
                                        </div>
                                    </div>
                                    <div className="growth-agent-elapsed">
                                        <span>زمان سپری‌شده</span>
                                        <output aria-label="زمان سپری‌شده" aria-live="off">
                                            {elapsedLabel}
                                        </output>
                                    </div>
                                </section>
                                <p
                                    role="status"
                                    aria-live="polite"
                                    aria-atomic="true"
                                    className="sr-only"
                                >
                                    درخواست تحلیل در حال پردازش است. فرم همچنان
                                    قابل ویرایش است و صفحه قفل نشده است.
                                </p>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    در همین صفحه می‌توانید اسکرول کنید و متن
                                    درخواست بعدی را آماده کنید. فقط ارسال مجدد
                                    تا پایان این تحلیل متوقف است.
                                </p>
                            </>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-xs text-muted-foreground">
                                Agent فقط پیشنهاد و پیش‌نویس تولید می‌کند؛ هیچ
                                پیام یا کمپینی منتشر نمی‌شود.
                            </p>
                            <button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.prompt.trim().length < 5
                                }
                                className="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-6 py-3 font-bold text-primary-foreground transition-[transform,opacity,box-shadow] duration-200 hover:-translate-y-0.5 hover:shadow-lg disabled:translate-y-0 disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transform-none motion-reduce:transition-none"
                            >
                                {form.processing && (
                                    <span
                                        className="growth-agent-button-spinner"
                                        aria-hidden="true"
                                    />
                                )}
                                {form.processing
                                    ? 'در حال تحلیل…'
                                    : 'ارسال برای تحلیل'}
                            </button>
                        </div>
                    </form>
                </section>
                {response && (
                    <section className="growth-agent-response-panel rounded-2xl border border-emerald-500/20 bg-emerald-500/[.04] p-5 sm:p-7">
                        <div className="flex items-center gap-2">
                            <span className="size-2 rounded-full bg-emerald-500" />
                            <h2 className="font-black">پاسخ دستیار</h2>
                        </div>
                        <div className="mt-5 text-sm leading-9 whitespace-pre-wrap">
                            {response}
                        </div>
                    </section>
                )}
                {runtime_status === 'unavailable' && (
                    <section
                        role="status"
                        className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm leading-7"
                    >
                        Runtime هوش مصنوعی در دسترس نیست یا خروجی معتبر تولید
                        نکرد. اتصال واقعی بررسی شود؛ این صفحه پاسخ ساختگی نمایش
                        نمی‌دهد.
                    </section>
                )}
                {runtime_status === 'unconfigured' && (
                    <section
                        role="status"
                        className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm leading-7"
                    >
                        هیچ Runtime پیکربندی‌شده‌ای در دسترس نیست. پس از تنظیم
                        سرویس AI و مجوز پردازش داده، Agent فعال می‌شود.
                    </section>
                )}
            </div>
        </>
    );
}
