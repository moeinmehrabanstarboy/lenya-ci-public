import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Check,
    ChevronLeft,
    ChevronRight,
    CircleHelp,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type ContextualGuide = {
    id: string;
    title: string;
    description: string;
    tips: string[];
    steps: { title: string; description: string }[];
};

const GUIDES: Record<string, ContextualGuide> = {
    dashboard: {
        id: 'dashboard',
        title: 'داشبورد شخصی',
        description:
            'نمای کلی فضای کاری، فعالیت‌ها و میان‌برهای پرکاربردت را از اینجا مدیریت کن.',
        tips: [
            'کارت‌های مهم را برای دسترسی سریع در اولویت قرار بده.',
            'برای انجام کارهای پرتکرار از میان‌برها و جست‌وجوی فرمان استفاده کن.',
            'اطلاعات هر کارت را از صفحه مربوط به همان قابلیت بررسی کن.',
        ],
        steps: [
            {
                title: 'نمای کلی را مرور کن',
                description:
                    'وضعیت فعالیت‌ها، اعلان‌ها و خلاصه اطلاعات را از کارت‌های داشبورد بخوان.',
            },
            {
                title: 'مسیرهای سریع را پیدا کن',
                description:
                    'برای رسیدن به ابزارها از منوی ناوبری یا جست‌وجوی فرمان استفاده کن.',
            },
            {
                title: 'چیدمان را متناسب کن',
                description:
                    'در بخش‌هایی که شخصی‌سازی فعال است، کارت‌ها و ویجت‌ها را مطابق نیاز مرتب کن.',
            },
        ],
    },
    appearance: {
        id: 'appearance',
        title: 'شخصی‌سازی ظاهر',
        description: 'ظاهر لنیا را با ترجیح نمایش و رنگ‌بندی دلخواهت هماهنگ کن.',
        tips: [
            'حالت روشن، تاریک یا هماهنگ با دستگاه را جدا از رنگ‌بندی انتخاب کن.',
            'پالت رنگ فقط رنگ‌های تعاملی را تغییر می‌دهد و هویت اصلی لنیا را حفظ می‌کند.',
            'انتخاب رنگ پس از ذخیره در حساب، در دستگاه‌های دیگر هم بازیابی می‌شود.',
        ],
        steps: [
            {
                title: 'حالت نمایش را انتخاب کن',
                description:
                    'از بخش انتخاب ظاهر، روشن، تاریک یا حالت سیستم را فعال کن.',
            },
            {
                title: 'رنگ‌بندی را بررسی کن',
                description:
                    'یکی از پالت‌ها را انتخاب کن و اثر آن را روی دکمه‌ها و عناصر تعاملی ببین.',
            },
            {
                title: 'نتیجه را نگه دار',
                description:
                    'پس از تأیید ذخیره در حساب، تنظیمات در مراجعات بعدی قابل بازیابی است.',
            },
        ],
    },
    assistant: {
        id: 'assistant',
        title: 'دستیار هوشمند',
        description:
            'درخواستت را روشن بیان کن و قبل از اجرای کارهای مهم، جزئیات خروجی را بررسی کن.',
        tips: [
            'برای نتیجه دقیق‌تر، هدف، محدودیت‌ها و خروجی مورد انتظار را مشخص کن.',
            'پیشنهادهای هوش مصنوعی را قبل از ثبت یا ارسال بازبینی کن.',
            'برای عملیات حساس، پیش‌نمایش و تأیید نهایی را نادیده نگیر.',
        ],
        steps: [
            {
                title: 'هدف را تعریف کن',
                description: 'درخواست را به زبان طبیعی و با زمینه کافی بنویس.',
            },
            {
                title: 'مراحل را مرور کن',
                description:
                    'برنامه اقدام و مواردی را که نیاز به تأیید دارند بررسی کن.',
            },
            {
                title: 'خروجی را تأیید کن',
                description:
                    'نتیجه را ویرایش یا تأیید کن و در صورت نیاز از مسیر دستی استفاده کن.',
            },
        ],
    },
    finance: {
        id: 'finance',
        title: 'فضای مالی شخصی',
        description: 'اطلاعات مالی را با فیلترها و دسته‌بندی‌های موجود دنبال کن.',
        tips: [
            'پیش از ثبت تراکنش، مبلغ، تاریخ و دسته‌بندی را بازبینی کن.',
            'برای مقایسه، بازه زمانی و فیلترهای گزارش را یکسان نگه دار.',
            'مقادیر نهایی و داده‌های ذخیره‌شده را از صفحه جزئیات بررسی کن.',
        ],
        steps: [
            {
                title: 'نمای مالی را انتخاب کن',
                description: 'به بخش درآمد، هزینه یا گزارش موردنیازت برو.',
            },
            {
                title: 'بازه را تنظیم کن',
                description:
                    'فیلتر تاریخ و دسته‌بندی را برای بازه مورد بررسی تنظیم کن.',
            },
            {
                title: 'نتیجه را بررسی کن',
                description: 'جمع‌ها و جزئیات را قبل از تصمیم‌گیری بازبینی کن.',
            },
        ],
    },
    workspace: {
        id: 'workspace',
        title: 'فضای کاری',
        description:
            'پروژه‌ها، اعضا و ابزارهای فضای کاری را بر اساس نقش و مجوز مدیریت کن.',
        tips: [
            'دسترسی‌ها را فقط به افراد و نقش‌های موردنیاز بده.',
            'پیش از تغییر مالکیت یا حذف، پیامد عملیات را بررسی کن.',
            'وضعیت هر پروژه را از صفحه اختصاصی همان پروژه دنبال کن.',
        ],
        steps: [
            {
                title: 'فضای فعال را بررسی کن',
                description:
                    'از منوی فضای کاری، محیط فعال و بخش‌های مجاز را پیدا کن.',
            },
            {
                title: 'اعضا و وظایف را ببین',
                description: 'اعضا، نقش‌ها و فعالیت‌های قابل دسترس را بررسی کن.',
            },
            {
                title: 'تغییرات را بازبینی کن',
                description:
                    'پیش از ثبت تغییرات مهم، اطلاعات و سطح دسترسی را دوباره بررسی کن.',
            },
        ],
    },
    admin: {
        id: 'admin',
        title: 'مرکز مدیریت',
        description:
            'ابزارهای مدیریتی و گزارش‌های پلتفرم را فقط در محدوده مجوز خود استفاده کن.',
        tips: [
            'گزارش‌ها و فیلترها را با بازه زمانی و دامنه مشخص بررسی کن.',
            'اطلاعات کاربران را فقط در محدوده مجوز و هدف عملیاتی مشاهده کن.',
            'اقدامات حساس باید با تأیید و ثبت قابل پیگیری انجام شوند.',
        ],
        steps: [
            {
                title: 'دامنه را انتخاب کن',
                description:
                    'بخش مدیریتی موردنیاز و محدوده حساب یا فضای کاری را مشخص کن.',
            },
            {
                title: 'گزارش را فیلتر کن',
                description:
                    'بازه و شاخص‌های موردنیاز را پیش از تحلیل انتخاب کن.',
            },
            {
                title: 'اقدام را بازبینی کن',
                description:
                    'مجوز و پیامد تغییر را بررسی کن و سپس اقدام مجاز را انجام بده.',
            },
        ],
    },
    general: {
        id: 'general',
        title: 'راهنمای این صفحه',
        description:
            'برای پیدا کردن قابلیت‌ها و انجام امن‌تر عملیات از نکات این راهنما استفاده کن.',
        tips: [
            'عنوان صفحه و مسیر بالای آن، موقعیت فعلی را مشخص می‌کند.',
            'برای گزینه‌های بیشتر از منوهای زمینه‌ای و جست‌وجوی فرمان کمک بگیر.',
            'پیام‌های وضعیت، نتیجه عملیات و اقدام بعدی را نشان می‌دهند.',
        ],
        steps: [
            {
                title: 'ساختار صفحه را بشناس',
                description: 'عنوان، توضیحات و بخش‌های اصلی صفحه را مرور کن.',
            },
            {
                title: 'عملیات را انتخاب کن',
                description:
                    'از کنترل‌های موجود و دارای مجوز برای انجام کار استفاده کن.',
            },
            {
                title: 'نتیجه را تأیید کن',
                description:
                    'پیام موفقیت یا خطا را بخوان و در صورت نیاز عملیات را اصلاح کن.',
            },
        ],
    },
};

function resolveGuide(url: string): ContextualGuide {
    const path = url.split(/[?#]/, 1)[0].replace(/\/+$/, '') || '/';

    if (path === '/dashboard' || path.startsWith('/dashboard/')) {
        return GUIDES.dashboard;
    }

    if (path.startsWith('/settings/appearance')) {
        return GUIDES.appearance;
    }

    if (path.startsWith('/ai') || path.startsWith('/assistant')) {
        return GUIDES.assistant;
    }

    if (path.startsWith('/personal-finance')) {
        return GUIDES.finance;
    }

    if (path.startsWith('/admin')) {
        return GUIDES.admin;
    }

    if (
        path.startsWith('/workspace') ||
        path.startsWith('/workspaces') ||
        path === '/branches' ||
        path.startsWith('/branches/') ||
        path.startsWith('/organizations/') ||
        path.startsWith('/invitations/') ||
        path.startsWith('/workspace-ownership-transfers/') ||
        path.startsWith('/projects')
    ) {
        return GUIDES.workspace;
    }

    return GUIDES.general;
}

type ContextualHelpProps = {
    uxPreferences?: {
        contextualHelpDismissed?: string[];
    };
};

export default function ContextualHelp() {
    const { url, props } = usePage();
    const preferences = props.uxPreferences as
        | ContextualHelpProps['uxPreferences']
        | undefined;
    const guide = resolveGuide(url);
    const serverDismissed = Array.isArray(preferences?.contextualHelpDismissed)
        ? preferences.contextualHelpDismissed
        : [];
    const [sessionDismissed, setSessionDismissed] = useState<string[]>([]);
    const [open, setOpen] = useState(false);
    const [step, setStep] = useState(0);
    const [syncStatus, setSyncStatus] = useState<'saved' | 'local' | null>(
        null,
    );
    const dismissed =
        serverDismissed.includes(guide.id) ||
        sessionDismissed.includes(guide.id);
    const currentStep = guide.steps[step];

    useEffect(() => {
        setStep(0);
        setOpen(false);

        if (guide.id !== 'dashboard' || dismissed) {
            return;
        }

        const key = `lenya-contextual-guide-seen:${guide.id}`;

        try {
            if (window.sessionStorage.getItem(key)) {
                return;
            }

            window.sessionStorage.setItem(key, '1');
            setOpen(true);
        } catch {
            setOpen(true);
        }
    }, [guide.id, dismissed]);

    useEffect(() => {
        if (open) {
            recordPlatformFeatureUse(
                'experience',
                'experience.contextual_help.view',
            );
        }
    }, [open, guide.id]);

    const saveDismissal = async (): Promise<void> => {
        setSessionDismissed((current) =>
            current.includes(guide.id) ? current : [...current, guide.id],
        );
        setOpen(false);

        const csrfToken = document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content');

        if (!csrfToken) {
            setSyncStatus('local');
            return;
        }

        try {
            const response = await window.fetch(
                '/settings/preferences/contextual-help',
                {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        guide: guide.id,
                        dismissed: true,
                    }),
                },
            );

            setSyncStatus(response.ok ? 'saved' : 'local');
            if (response.ok) {
                recordPlatformFeatureUse(
                    'experience',
                    'experience.contextual_help.dismiss',
                );
            }
        } catch {
            setSyncStatus('local');
        }
    };

    return (
        <>
            <Button
                type="button"
                variant="outline"
                className="fixed bottom-24 left-4 z-40 h-12 rounded-full px-4 shadow-lg sm:bottom-6"
                aria-label="راهنما؛ باز کردن راهنمای هوشمند این صفحه"
                onClick={() => setOpen(true)}
            >
                <CircleHelp className="size-4" aria-hidden="true" />
                <span>راهنما</span>
            </Button>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent
                    side="left"
                    dir="rtl"
                    className="w-full overflow-y-auto p-0 sm:max-w-md"
                >
                    <SheetHeader className="border-b border-border p-6 pt-10 text-right">
                        <div className="mb-2 flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <Sparkles className="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle>{guide.title}</SheetTitle>
                        <SheetDescription>{guide.description}</SheetDescription>
                    </SheetHeader>

                    <div className="space-y-6 p-6">
                        <section aria-labelledby="contextual-help-tips">
                            <h3
                                id="contextual-help-tips"
                                className="mb-3 text-sm font-semibold"
                            >
                                نکات کاربردی
                            </h3>
                            <ul className="space-y-3">
                                {guide.tips.map((tip) => (
                                    <li
                                        key={tip}
                                        className="flex gap-2 text-sm leading-7 text-muted-foreground"
                                    >
                                        <Check
                                            className="mt-1 size-4 shrink-0 text-primary"
                                            aria-hidden="true"
                                        />
                                        <span>{tip}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>

                        <section aria-labelledby="contextual-help-tour">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <h3
                                    id="contextual-help-tour"
                                    className="text-sm font-semibold"
                                >
                                    راهنمای مرحله‌ای
                                </h3>
                                <span className="text-xs text-muted-foreground">
                                    {step + 1} از {guide.steps.length}
                                </span>
                            </div>
                            <div
                                className="mb-4 h-1.5 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label="پیشرفت راهنمای صفحه"
                                aria-valuemin={0}
                                aria-valuemax={guide.steps.length}
                                aria-valuenow={step + 1}
                            >
                                <div
                                    className="h-full rounded-full bg-primary transition-[width]"
                                    style={{
                                        width: `${((step + 1) / guide.steps.length) * 100}%`,
                                    }}
                                />
                            </div>
                            <div className="rounded-xl border border-border bg-muted/30 p-4">
                                <p className="mb-1 text-sm font-semibold">
                                    {currentStep.title}
                                </p>
                                <p className="text-sm leading-7 text-muted-foreground">
                                    {currentStep.description}
                                </p>
                            </div>
                            <div className="mt-4 flex items-center justify-between gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={step === 0}
                                    onClick={() =>
                                        setStep((current) =>
                                            Math.max(0, current - 1),
                                        )
                                    }
                                >
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    قبلی
                                </Button>
                                {step < guide.steps.length - 1 ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() =>
                                            setStep((current) =>
                                                Math.min(
                                                    guide.steps.length - 1,
                                                    current + 1,
                                                ),
                                            )
                                        }
                                    >
                                        بعدی
                                        <ChevronLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => void saveDismissal()}
                                    >
                                        پایان راهنما
                                        <Check
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                )}
                            </div>
                        </section>

                        <div className="space-y-3 border-t border-border pt-4">
                            <Button
                                type="button"
                                variant="ghost"
                                className="w-full justify-start"
                                onClick={() => void saveDismissal()}
                            >
                                دیگر این راهنما را خودکار نمایش نده
                            </Button>
                            <Link
                                href="/docs"
                                className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary underline-offset-4 hover:underline"
                            >
                                <BookOpen
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                مشاهده مرکز آموزش
                            </Link>
                            <p
                                className="min-h-5 text-xs text-muted-foreground"
                                role="status"
                                aria-live="polite"
                            >
                                {syncStatus === 'saved'
                                    ? 'ترجیح نمایش راهنما در حساب ذخیره شد.'
                                    : syncStatus === 'local'
                                      ? 'ذخیره حساب در دسترس نبود؛ این راهنما در همین نشست پنهان می‌ماند.'
                                      : ''}
                            </p>
                        </div>
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
