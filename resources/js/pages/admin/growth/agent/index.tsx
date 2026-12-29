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

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post('/admin/growth/agent', { preserveScroll: true });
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
                            placeholder="مثلاً: بر اساس وضعیت فعلی سرنخ‌ها، سه اقدام کم‌هزینه برای بهبود پیگیری پیشنهاد بده."
                            className="w-full rounded-xl border bg-background p-4 leading-8"
                        />
                        {form.errors.prompt && (
                            <p className="text-sm text-rose-600">
                                {form.errors.prompt}
                            </p>
                        )}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-xs text-muted-foreground">
                                Agent فقط پیشنهاد و پیش‌نویس تولید می‌کند؛ هیچ
                                پیام یا کمپینی منتشر نمی‌شود.
                            </p>
                            <button
                                disabled={
                                    form.processing ||
                                    form.data.prompt.trim().length < 5
                                }
                                className="rounded-xl bg-primary px-6 py-3 font-bold text-primary-foreground disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'در حال تحلیل…'
                                    : 'ارسال برای تحلیل'}
                            </button>
                        </div>
                    </form>
                </section>
                {response && (
                    <section className="rounded-2xl border border-emerald-500/20 bg-emerald-500/[.04] p-5 sm:p-7">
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
