import { Link, usePage } from '@inertiajs/react';
import {
    ArrowUpLeft,
    Check,
    Circle,
    CircleCheck,
    Clock3,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

type StepId = 'profile' | 'appearance' | 'workspace' | 'learning';
type StepState = 'completed' | 'skipped';
type StepStatus = Partial<Record<StepId, StepState>>;

type PreferencePageProps = {
    uxPreferences?: {
        onboardingChecklist?: StepStatus;
    };
};

const STEPS: {
    id: StepId;
    title: string;
    description: string;
    href: string;
    action: string;
}[] = [
    {
        id: 'profile',
        title: 'تکمیل پروفایل حساب',
        description: 'اطلاعات پایه و راه‌های ارتباطی حساب را بازبینی کن.',
        href: '/settings/profile',
        action: 'مشاهده پروفایل',
    },
    {
        id: 'appearance',
        title: 'شخصی‌سازی ظاهر',
        description: 'حالت نمایش و رنگ‌بندی دلخواهت را انتخاب کن.',
        href: '/settings/appearance',
        action: 'تنظیم ظاهر',
    },
    {
        id: 'workspace',
        title: 'آشنایی با فضای کاری',
        description: 'فضاهای شخصی یا کاری در دسترس خودت را بشناس.',
        href: '/workspaces',
        action: 'مشاهده فضاها',
    },
    {
        id: 'learning',
        title: 'کشف مرکز آموزش',
        description: 'راهنماها و آموزش قابلیت‌های اصلی لنیا را مرور کن.',
        href: '/docs',
        action: 'رفتن به آموزش',
    },
];

export default function ProgressiveOnboardingChecklist() {
    const { props } = usePage<PreferencePageProps>();
    const serverStatuses = props.uxPreferences?.onboardingChecklist ?? {};
    const [statuses, setStatuses] = useState<StepStatus>(serverStatuses);
    const [pendingStep, setPendingStep] = useState<StepId | null>(null);
    const [message, setMessage] = useState('');

    const completedCount = STEPS.filter(
        (step) => statuses[step.id] === 'completed',
    ).length;
    const resolvedCount = STEPS.filter(
        (step) => statuses[step.id] !== undefined,
    ).length;
    const progress = Math.round((resolvedCount / STEPS.length) * 100);

    const updateStep = async (
        step: StepId,
        state: StepState | 'pending',
    ): Promise<void> => {
        if (pendingStep !== null) {
            return;
        }

        const previous = statuses[step];
        const next = { ...statuses };

        if (state === 'pending') {
            delete next[step];
        } else {
            next[step] = state;
        }

        setStatuses(next);
        setPendingStep(step);
        setMessage('');

        const csrfToken = document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content');

        if (!csrfToken) {
            setStatuses((current) => ({ ...current, [step]: previous }));
            setPendingStep(null);
            setMessage('ذخیره پیشرفت در دسترس نیست؛ دوباره تلاش کن.');
            return;
        }

        try {
            const response = await window.fetch(
                '/settings/preferences/onboarding',
                {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ step, state }),
                },
            );

            if (!response.ok) {
                throw new Error('Unable to persist onboarding progress.');
            }

            setMessage('پیشرفت این مرحله در حساب ذخیره شد.');
        } catch {
            setStatuses((current) => {
                const restored = { ...current };

                if (previous === undefined) {
                    delete restored[step];
                } else {
                    restored[step] = previous;
                }

                return restored;
            });
            setMessage('ذخیره انجام نشد؛ وضعیت قبلی حفظ شد.');
        } finally {
            setPendingStep(null);
        }
    };

    return (
        <section
            className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            aria-labelledby="onboarding-checklist-title"
            data-dashboard-reveal
        >
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="flex items-start gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Sparkles className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <h2
                            id="onboarding-checklist-title"
                            className="text-base font-bold tracking-tight"
                        >
                            شروع هوشمند با لنیا
                        </h2>
                        <p className="mt-1 text-sm leading-6 text-muted-foreground">
                            چند قدم کوتاه برای آشنایی با فضای شخصی‌ات؛ می‌توانی هر
                            مرحله را انجام بدهی یا به بعد موکول کنی.
                        </p>
                    </div>
                </div>
                <span className="shrink-0 rounded-full bg-primary/10 px-3 py-1 text-sm font-semibold text-primary">
                    {completedCount.toLocaleString('fa-IR')} از{' '}
                    {STEPS.length.toLocaleString('fa-IR')} تکمیل
                </span>
            </div>

            <div className="mt-5">
                <div className="mb-2 flex items-center justify-between text-xs text-muted-foreground">
                    <span>پیشرفت راه‌اندازی</span>
                    <span>{progress.toLocaleString('fa-IR')}٪</span>
                </div>
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label="پیشرفت راه‌اندازی حساب"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={progress}
                >
                    <div
                        className="h-full rounded-full bg-primary transition-[width]"
                        style={{ width: `${progress}%` }}
                    />
                </div>
            </div>

            <div className="mt-5 grid gap-3 sm:grid-cols-2">
                {STEPS.map((step) => {
                    const state = statuses[step.id];
                    const isPending = pendingStep === step.id;

                    return (
                        <article
                            key={step.id}
                            className="min-w-0 rounded-xl border border-border bg-background/70 p-4"
                        >
                            <div className="flex items-start gap-3">
                                <span
                                    className={
                                        state === 'completed'
                                            ? 'mt-0.5 text-primary'
                                            : 'mt-0.5 text-muted-foreground'
                                    }
                                    aria-hidden="true"
                                >
                                    {state === 'completed' ? (
                                        <CircleCheck className="size-5" />
                                    ) : state === 'skipped' ? (
                                        <Clock3 className="size-5" />
                                    ) : (
                                        <Circle className="size-5" />
                                    )}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <h3 className="text-sm font-semibold">
                                        {step.title}
                                    </h3>
                                    <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                        {step.description}
                                    </p>
                                    <Link
                                        href={step.href}
                                        className="mt-2 inline-flex min-h-10 items-center gap-1 text-xs font-semibold text-primary underline-offset-4 hover:underline"
                                    >
                                        {step.action}
                                        <ArrowUpLeft
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </div>
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                {state !== 'completed' && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        disabled={pendingStep !== null}
                                        onClick={() =>
                                            void updateStep(
                                                step.id,
                                                'completed',
                                            )
                                        }
                                    >
                                        <Check
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        انجام شد
                                    </Button>
                                )}
                                {state === undefined && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        disabled={pendingStep !== null}
                                        onClick={() =>
                                            void updateStep(step.id, 'skipped')
                                        }
                                    >
                                        بعداً
                                    </Button>
                                )}
                                {state !== undefined && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        disabled={pendingStep !== null}
                                        onClick={() =>
                                            void updateStep(step.id, 'pending')
                                        }
                                    >
                                        بازگردانی
                                    </Button>
                                )}
                                {isPending && (
                                    <span className="text-xs text-muted-foreground">
                                        در حال ذخیره…
                                    </span>
                                )}
                                {state === 'skipped' && (
                                    <span className="text-xs text-muted-foreground">
                                        موکول‌شده
                                    </span>
                                )}
                            </div>
                        </article>
                    );
                })}
            </div>

            <p
                className="mt-4 min-h-5 text-xs text-muted-foreground"
                role="status"
                aria-live="polite"
            >
                {message}
            </p>
        </section>
    );
}
