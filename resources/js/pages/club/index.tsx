import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import {
    ArrowLeft,
    Award,
    BadgeCheck,
    Boxes,
    Calculator,
    Crown,
    Flame,
    Footprints,
    Gamepad2,
    ImagePlus,
    QrCode,
    Sparkles,
    Star,
    Target,
    Trophy,
    Zap,
} from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

import '../../../css/lenya-club.css';

type Level = {
    key: string;
    title: string;
    minXp: number;
    isCurrent: boolean;
    isUnlocked: boolean;
};
type HistoryEntry = {
    id: number;
    xp: number;
    description: string;
    source: string;
    createdAt: string | null;
};
type Mission = {
    id: number;
    title: string;
    description: string | null;
    xpReward: number;
    status: string;
    recurrence: string;
    progressValue: number;
    targetValue: number;
    progressPercent: number;
};
type Badge = {
    id: number;
    key: string;
    title: string;
    description: string;
    icon: string;
    earned: boolean;
    earnedAt: string | null;
};
type Props = {
    enabled: boolean;
    profile: {
        totalXp: number;
        dailyXp: number;
        weeklyXp: number;
        dailyCap: number;
        weeklyCap: number;
        currentLevel: {
            key: string;
            title: string;
            minXp: number;
            sortOrder: number;
        } | null;
        nextLevel: { key: string; title: string; minXp: number } | null;
        remainingXp: number;
        progressPercent: number;
        activityStreakDays: number;
        levels: Level[];
    };
    history: HistoryEntry[];
    missions: Mission[];
    badges: Badge[];
    stats: { completedMissions: number; totalMissions: number };
    personalSpace: { exists: boolean };
};
const number = (value: number) => value.toLocaleString('fa-IR');
const recurrenceLabel = (value: string) =>
    ({ daily: 'روزانه', weekly: 'هفتگی', monthly: 'ماهانه', once: 'یک‌بار' })[
        value
    ] ?? 'ویژه';
const date = (value: string | null) => formatPersianDateTime(value);

export default function LenyaClub({
    enabled,
    profile,
    history,
    missions,
    badges,
    stats,
    personalSpace,
}: Props) {
    const earnedBadgeCount = badges.filter((badge) => badge.earned).length;
    const heroProgressPercent = Math.min(
        100,
        Math.max(0, profile.progressPercent),
    );

    return (
        <AppLayout breadcrumbs={[{ title: 'Lenya Club', href: '/club' }]}>
            <Head title="Lenya Club" />
            <main
                dir="rtl"
                className="lenya-club-page mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>به Lenya Club خوش آمدی</>}
                    description={
                        <>
                            هر تجربه معتبر، یک قدم به سطح بعدی نزدیک‌ترت می‌کند.
                            پیشرفتت به حساب خودت متصل است و به اشتراک یا عضویت
                            در Workspace وابسته نیست.
                        </>
                    }
                >
                    <section
                        className="lenya-club-hero"
                        aria-labelledby="lenya-club-hero-title"
                    >
                        <div className="lenya-club-hero-layout">
                            <div className="lenya-club-hero-copy">
                                <div className="lenya-club-hero-kicker">
                                    <span className="lenya-club-hero-mark">
                                        <Sparkles
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </span>
                                    <span>فضای شخصی رشد و تجربه</span>
                                    <span
                                        className="lenya-club-hero-status"
                                        data-state={
                                            enabled ? 'active' : 'paused'
                                        }
                                    >
                                        <span aria-hidden="true" />
                                        {enabled
                                            ? 'باشگاه فعال'
                                            : 'موقتاً غیرفعال'}
                                    </span>
                                </div>
                                <h2
                                    id="lenya-club-hero-title"
                                    className="lenya-club-hero-title"
                                >
                                    رشدت را به دستاورد تبدیل کن
                                </h2>
                                <p className="lenya-club-hero-description">
                                    مأموریت انجام بده، XP جمع کن، سطح بعدی را
                                    باز کن و مسیر پیشرفت شخصی‌ات را قدم‌به‌قدم
                                    بساز.
                                </p>
                                <div className="lenya-club-hero-actions">
                                    <Link
                                        href="/club/missions"
                                        className="lenya-club-hero-action lenya-club-hero-action--primary"
                                    >
                                        مشاهده مأموریت‌ها{' '}
                                        <ArrowLeft
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </Link>
                                    <Link
                                        href="/club/guide"
                                        className="lenya-club-hero-action"
                                    >
                                        راهنمای تعاملی{' '}
                                        <Sparkles
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </Link>
                                    <Link
                                        href="/settings/avatar"
                                        className="lenya-club-hero-action"
                                    >
                                        شخصیت شعله{' '}
                                        <Flame
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </Link>
                                </div>
                            </div>
                            <div className="lenya-club-hero-overview">
                                <div className="lenya-club-hero-level-panel">
                                    <div className="lenya-club-hero-level-heading">
                                        <span className="lenya-club-hero-level-icon">
                                            <Trophy
                                                aria-hidden="true"
                                                className="size-5"
                                            />
                                        </span>
                                        <span className="lenya-club-hero-level-copy">
                                            <span>سطح فعلی</span>
                                            <strong>
                                                {profile.currentLevel?.title ??
                                                    'جوانه'}
                                            </strong>
                                        </span>
                                        <span className="lenya-club-hero-next-level">
                                            {profile.nextLevel
                                                ? 'هدف بعدی: ' +
                                                  profile.nextLevel.title
                                                : 'تمام سطح‌های فعلی باز شده‌اند'}
                                        </span>
                                    </div>
                                    <div className="lenya-club-hero-progress-meta">
                                        <span>پیشرفت تا سطح بعد</span>
                                        <strong>
                                            {number(heroProgressPercent)}٪
                                        </strong>
                                    </div>
                                    <div
                                        className="lenya-club-hero-progress-track"
                                        role="progressbar"
                                        aria-label="پیشرفت باشگاه تا سطح بعد"
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={heroProgressPercent}
                                    >
                                        <span
                                            style={{
                                                width:
                                                    heroProgressPercent + '%',
                                            }}
                                        />
                                    </div>
                                    <div className="lenya-club-hero-progress-foot">
                                        <span>
                                            {profile.nextLevel
                                                ? number(profile.remainingXp) +
                                                  ' XP تا سطح بعد'
                                                : 'به بالاترین سطح فعلی رسیده‌ای'}
                                        </span>
                                        <span>
                                            {profile.nextLevel
                                                ? number(
                                                      profile.nextLevel.minXp,
                                                  ) + ' XP'
                                                : 'MAX'}
                                        </span>
                                    </div>
                                </div>
                                <div className="lenya-club-hero-metrics">
                                    {[
                                        {
                                            label: 'مأموریت تکمیل‌شده',
                                            value:
                                                number(
                                                    stats.completedMissions,
                                                ) +
                                                ' / ' +
                                                number(stats.totalMissions),
                                            icon: (
                                                <Target
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            ),
                                        },
                                        {
                                            label: 'نشان دریافت‌شده',
                                            value:
                                                number(earnedBadgeCount) +
                                                ' / ' +
                                                number(badges.length),
                                            icon: (
                                                <BadgeCheck
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            ),
                                        },
                                        {
                                            label: 'XP امروز',
                                            value: number(profile.dailyXp),
                                            icon: (
                                                <Zap
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            ),
                                        },
                                        {
                                            label: 'روزهای پیاپی',
                                            value:
                                                number(
                                                    profile.activityStreakDays,
                                                ) + ' روز',
                                            icon: (
                                                <Flame
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            ),
                                        },
                                    ].map((item) => (
                                        <div
                                            key={item.label}
                                            className="lenya-club-hero-stat"
                                        >
                                            <span className="lenya-club-hero-stat-icon">
                                                {item.icon}
                                            </span>
                                            <span className="lenya-club-hero-stat-copy">
                                                <span>{item.label}</span>
                                                <strong dir="auto">
                                                    {item.value}
                                                </strong>
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </section>
                </PageContextHeader>
                {!enabled && (
                    <div
                        role="status"
                        className="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm"
                    >
                        مرکز Lenya Club موقتاً توسط مدیریت غیرفعال شده است.
                        اطلاعات پیشرفت قبلی تو حفظ شده‌اند.
                    </div>
                )}
                <section className="grid gap-4">
                    <Card className="lenya-club-progress-card overflow-hidden">
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between gap-3">
                                <span className="flex items-center gap-2">
                                    <Award className="size-5 text-primary" />{' '}
                                    مسیر پیشرفت
                                </span>
                                <span className="text-xs font-medium text-muted-foreground">
                                    {profile.nextLevel
                                        ? 'تا ' + profile.nextLevel.title
                                        : 'بالاترین سطح فعلی'}
                                </span>
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-2xl font-black">
                                        {number(profile.totalXp)}{' '}
                                        <span className="text-sm font-semibold text-muted-foreground">
                                            XP
                                        </span>
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {profile.currentLevel?.title ?? 'جوانه'}
                                    </p>
                                </div>
                                <p className="text-sm font-bold text-primary tabular-nums">
                                    {number(profile.progressPercent)}٪
                                </p>
                            </div>
                            <div
                                className="mt-4 h-3 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label="پیشرفت تا سطح بعد"
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-valuenow={profile.progressPercent}
                            >
                                <div
                                    className="h-full rounded-full bg-gradient-to-l from-primary/70 to-primary transition-[width] duration-700 motion-reduce:transition-none"
                                    style={{
                                        width: profile.progressPercent + '%',
                                    }}
                                />
                            </div>
                            <div className="mt-3 flex justify-between gap-3 text-xs text-muted-foreground">
                                <span>
                                    {profile.nextLevel
                                        ? number(profile.remainingXp) +
                                          ' XP تا سطح بعد'
                                        : 'همه سطح‌های فعلی باز شده‌اند'}
                                </span>
                                <span>
                                    {profile.nextLevel
                                        ? number(profile.nextLevel.minXp) +
                                          ' XP'
                                        : 'MAX'}
                                </span>
                            </div>
                            <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                {[
                                    {
                                        label: 'مأموریت‌های تکمیل‌شده',
                                        value: stats.completedMissions,
                                        icon: <Target className="size-5" />,
                                    },
                                    {
                                        label: 'XP امروز',
                                        value: profile.dailyXp,
                                        icon: <Zap className="size-5" />,
                                    },
                                    {
                                        label: 'XP این هفته',
                                        value: profile.weeklyXp,
                                        icon: <Sparkles className="size-5" />,
                                    },
                                    {
                                        label: 'روزهای پیاپی کسب XP',
                                        value:
                                            profile.activityStreakDays + ' روز',
                                        icon: <Flame className="size-5" />,
                                    },
                                    {
                                        label: 'فضای شخصی',
                                        value: personalSpace.exists
                                            ? 'فعال'
                                            : 'در انتظار ایجاد',
                                        icon: <Flame className="size-5" />,
                                    },
                                ].map((item) => (
                                    <Card
                                        key={item.label}
                                        className="lenya-club-stat-card"
                                    >
                                        <CardContent className="flex h-full min-h-28 flex-col justify-between p-4">
                                            <span className="text-primary">
                                                {item.icon}
                                            </span>
                                            <div>
                                                <p className="text-lg font-black tabular-nums">
                                                    {typeof item.value ===
                                                    'number'
                                                        ? number(item.value)
                                                        : item.value}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {item.label}
                                                </p>
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                </section>
                <section className="space-y-3">
                    <div className="flex items-end justify-between gap-3">
                        <div>
                            <h2 className="text-xl font-black">مسیر سطح‌ها</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                سطح‌ها با ثبت XP واقعی در سرور باز می‌شوند.
                            </p>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {
                                profile.levels.filter(
                                    (level) => level.isUnlocked,
                                ).length
                            }{' '}
                            از {profile.levels.length} سطح
                        </span>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        {profile.levels.map((level) => (
                            <Card
                                key={level.key}
                                className={
                                    'lenya-club-level-card' +
                                    (level.isCurrent ? ' is-current' : '') +
                                    (!level.isUnlocked ? ' is-locked' : '')
                                }
                            >
                                <CardContent className="p-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <span
                                            className={
                                                'lenya-club-icon-tile flex size-10 items-center justify-center rounded-xl ' +
                                                (level.isUnlocked
                                                    ? 'is-unlocked'
                                                    : 'is-locked')
                                            }
                                        >
                                            <Trophy className="size-5" />
                                        </span>
                                        {level.isCurrent && (
                                            <span className="text-[11px] font-bold text-primary">
                                                سطح فعلی
                                            </span>
                                        )}
                                        {!level.isUnlocked && (
                                            <span className="text-[11px] text-muted-foreground">
                                                قفل
                                            </span>
                                        )}
                                    </div>
                                    <h3 className="mt-3 font-bold">
                                        {level.title}
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {number(level.minXp)} XP
                                    </p>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                </section>

                <section className="grid gap-6 lg:grid-cols-2">
                    <Card className="lenya-club-section-card">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Target className="size-5 text-primary" />{' '}
                                مأموریت‌های پیشنهادی
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {missions.length ? (
                                missions.map((mission) => (
                                    <div
                                        key={mission.id}
                                        className="lenya-club-mission flex items-center justify-between gap-3 rounded-xl border p-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-bold">
                                                {mission.title}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {mission.description ||
                                                    'یک قدم کوچک برای رشد بردار.'}
                                            </p>
                                            <p className="mt-1 text-xs text-primary">
                                                +{number(mission.xpReward)} XP ·{' '}
                                                {recurrenceLabel(
                                                    mission.recurrence,
                                                )}{' '}
                                                ·{' '}
                                                {mission.status === 'completed'
                                                    ? 'تکمیل‌شده'
                                                    : mission.status ===
                                                        'submitted'
                                                      ? 'در انتظار بررسی'
                                                      : 'قابل انجام'}
                                            </p>
                                            <div className="mt-2 flex items-center gap-2">
                                                <div
                                                    className="h-1.5 min-w-0 flex-1 overflow-hidden rounded-full bg-muted"
                                                    role="progressbar"
                                                    aria-label={
                                                        'پیشرفت مأموریت ' +
                                                        mission.title
                                                    }
                                                    aria-valuemin={0}
                                                    aria-valuemax={100}
                                                    aria-valuenow={
                                                        mission.progressPercent
                                                    }
                                                >
                                                    <div
                                                        className="h-full rounded-full bg-primary transition-[width] motion-reduce:transition-none"
                                                        style={{
                                                            width:
                                                                mission.progressPercent +
                                                                '%',
                                                        }}
                                                    />
                                                </div>
                                                <span className="shrink-0 text-[10px] text-muted-foreground tabular-nums">
                                                    {number(
                                                        mission.progressValue,
                                                    )}{' '}
                                                    /{' '}
                                                    {number(
                                                        mission.targetValue,
                                                    )}
                                                </span>
                                            </div>
                                        </div>
                                        <Link
                                            href="/missions"
                                            aria-label={
                                                'مشاهده مأموریت ' +
                                                mission.title
                                            }
                                            className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >
                                            <ArrowLeft className="size-4" />
                                        </Link>
                                    </div>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    در حال حاضر مأموریت فعالی وجود ندارد.
                                </p>
                            )}
                            <Link
                                href="/missions"
                                className="inline-flex items-center gap-2 pt-1 text-sm font-bold text-primary"
                            >
                                همه مأموریت‌ها <ArrowLeft className="size-4" />
                            </Link>
                        </CardContent>
                    </Card>
                    <Card className="lenya-club-section-card">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Gamepad2 className="size-5 text-primary" />{' '}
                                فعالیت‌های باشگاه
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="lenya-club-activity rounded-xl border p-4">
                                <p className="font-bold">
                                    چالش انبار و هوش مالی
                                </p>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    تصمیم‌های تمرینی را در محیط جداگانه بررسی کن؛
                                    اطلاعات واقعی کسب‌وکارت تغییر نمی‌کند.
                                </p>
                                <Link
                                    href="/club/games"
                                    className="mt-3 inline-flex items-center gap-2 text-sm font-semibold text-primary"
                                >
                                    ورود به مرکز بازی‌ها{' '}
                                    <ArrowLeft className="size-4" />
                                </Link>
                            </div>
                            <div className="lenya-club-activity rounded-xl border p-4">
                                <p className="font-bold">
                                    آزمایشگاه هوشمند شعله
                                </p>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    برای ایده‌پردازی، تبلیغات، معرفی محصول و حل
                                    مسئله با شعله گفت‌وگو کن.
                                </p>
                                <div className="mt-3 flex flex-wrap gap-3">
                                    <Link
                                        href="/club/flame"
                                        className="inline-flex items-center gap-1 text-sm font-semibold text-primary"
                                    >
                                        ورود به آزمایشگاه{' '}
                                        <ArrowLeft className="size-4" />
                                    </Link>
                                    <Link
                                        href="/settings/avatar"
                                        className="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                    >
                                        شخصی‌سازی آواتار
                                    </Link>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </section>
                <section className="grid gap-3 sm:grid-cols-2">
                    <Link
                        href="/club/qr"
                        className="lenya-club-tool-link group flex items-center gap-4 rounded-2xl border bg-card p-4 transition hover:border-primary/40 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <QrCode className="size-5" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block font-bold">سازنده QR</span>
                            <span className="mt-1 block text-xs text-muted-foreground">
                                ساخت، شخصی‌سازی و دریافت خروجی برداری
                            </span>
                        </span>
                        <ArrowLeft className="size-4 text-muted-foreground transition-transform group-hover:-translate-x-1" />
                    </Link>
                    <Link
                        href="/club/posters"
                        className="lenya-club-tool-link group flex items-center gap-4 rounded-2xl border bg-card p-4 transition hover:border-primary/40 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <ImagePlus className="size-5" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block font-bold">
                                استودیوی پوستر
                            </span>
                            <span className="mt-1 block text-xs text-muted-foreground">
                                طراحی قالب و خروجی PNG یا SVG
                            </span>
                        </span>
                        <ArrowLeft className="size-4 text-muted-foreground transition-transform group-hover:-translate-x-1" />
                    </Link>
                </section>

                <section className="space-y-3">
                    <div className="flex items-end justify-between gap-3">
                        <div>
                            <h2 className="text-xl font-black">
                                نشان‌های افتخار
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                نشان‌ها پس از ثبت فعالیت معتبر در سرور باز
                                می‌شوند.
                            </p>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {badges
                                .filter((badge) => badge.earned)
                                .length.toLocaleString('fa-IR')}{' '}
                            از {badges.length.toLocaleString('fa-IR')} نشان
                        </span>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {badges.map((badge) => {
                            const icons: Record<string, typeof Award> = {
                                award: Award,
                                footprints: Footprints,
                                target: Target,
                                boxes: Boxes,
                                calculator: Calculator,
                                'gamepad-2': Gamepad2,
                                star: Star,
                                crown: Crown,
                            };
                            const Icon = icons[badge.icon] ?? BadgeCheck;
                            return (
                                <Card
                                    key={badge.key}
                                    className={
                                        'lenya-club-badge-card' +
                                        (badge.earned
                                            ? ' is-earned'
                                            : ' is-locked')
                                    }
                                >
                                    <CardContent className="flex min-h-32 gap-3 p-4">
                                        <span
                                            className={
                                                'lenya-club-icon-tile flex size-11 shrink-0 items-center justify-center rounded-xl ' +
                                                (badge.earned
                                                    ? 'is-unlocked'
                                                    : 'is-locked')
                                            }
                                        >
                                            <Icon className="size-5" />
                                        </span>
                                        <div className="min-w-0">
                                            <p className="font-bold">
                                                {badge.title}
                                            </p>
                                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                                {badge.description}
                                            </p>
                                            <p className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold">
                                                {badge.earned ? (
                                                    <>
                                                        <BadgeCheck className="size-3.5 text-primary" />{' '}
                                                        دریافت‌شده
                                                    </>
                                                ) : (
                                                    'هنوز باز نشده'
                                                )}
                                            </p>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                </section>
                <Card className="lenya-club-history-card">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Zap className="size-5 text-primary" /> تاریخچه XP
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {history.length ? (
                            history.map((entry) => (
                                <div
                                    key={entry.id}
                                    className="lenya-club-history-row flex items-center justify-between gap-3 border-b pb-3 last:border-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-semibold">
                                            {entry.description}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {date(entry.createdAt)}
                                        </p>
                                    </div>
                                    <span className="shrink-0 rounded-full bg-primary/10 px-3 py-1 text-sm font-black text-primary">
                                        +{number(entry.xp)} XP
                                    </span>
                                </div>
                            ))
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                هنوز XP ثبت نشده است. با تکمیل یک مأموریت شروع
                                کن.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </main>
        </AppLayout>
    );
}
LenyaClub.layout = { breadcrumbs: [{ title: 'Lenya Club' }] };
