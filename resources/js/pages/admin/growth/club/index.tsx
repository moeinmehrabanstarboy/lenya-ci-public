import { Head, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import {
    Award,
    BadgeCheck,
    Gamepad2,
    ImagePlus,
    QrCode,
    Save,
    ShieldCheck,
    Sparkles,
    Trophy,
    Users,
    Zap,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
type Level = {
    id: number;
    key: string;
    title: string;
    minXp: number;
    sortOrder: number;
    isActive: boolean;
};
type Badge = {
    id: number;
    key: string;
    title: string;
    description: string;
    icon: string;
    criteria: Record<string, number>;
    sortOrder: number;
    isActive: boolean;
    awardsCount: number;
};
type PosterTemplate = {
    id: number;
    key: string;
    title: string;
    description: string;
    accentColor: string;
    isActive: boolean;
    sortOrder: number;
    postersCount: number;
};
type GameScenario = {
    id: number;
    key: string;
    gameKey: 'inventory' | 'financial';
    difficulty: 'easy' | 'medium' | 'advanced';
    title: string;
    description: string;
    question: string;
    scenarioData: Record<string, unknown>;
    steps:
        | {
              key: string;
              title: string;
              question: string;
              scenario_data: Record<string, unknown>;
              options: { key: string; label: string }[];
              correct_option: string;
              explanation: string;
          }[]
        | null;
    scenarioVersion: number;
    rulesetVersion: number;
    options: { key: string; label: string }[];
    correctOption: string;
    explanation: string;
    xpReward: number;
    isActive: boolean;
    sortOrder: number;
    attemptsCount: number;
};
type AuditEvent = {
    id: number;
    actorUserId: number;
    eventKey: string;
    subjectType: string | null;
    subjectId: number | null;
    occurredAt: string | null;
};
type CampaignMission = {
    id: number;
    code: string;
    title: string;
    pointsReward: number;
    optional: boolean;
    participants: number;
    completed: number;
    submitted: number;
    available: number;
};
type CampaignReport = {
    key: string;
    title: string;
    goalPoints: number;
    maxPoints: number;
    missionCount: number;
    participants: number;
    participantsWithCompletedMission: number;
    pointsAwarded: number;
    missions: CampaignMission[];
    reward: {
        title: string | null;
        pointsCost: number;
        durationDays: number;
        redemptions: Record<string, number>;
        grants: Record<string, number>;
    };
};

type Props = {
    levels: Level[];
    badges: Badge[];
    posterTemplates: PosterTemplate[];
    gameScenarios: GameScenario[];
    campaign: CampaignReport;
    settings: {
        enabled: boolean;
        dailyXpCap: number;
        weeklyXpCap: number;
        flameLabEnabled: boolean;
        qrEnabled: boolean;
        posterEnabled: boolean;
        dailyFlameLabLimit: number;
        inventoryGameEnabled: boolean;
        financialGameEnabled: boolean;
    };
    stats: {
        activeUsers30d: number;
        xpDistributed: number;
        xpToday: number;
        activeMissions: number;
        completedMissions: number;
        gameScenarios: number;
        activeGameScenarios: number;
        badgesAwarded: number;
        gameAttempts: number;
        correctGameAttempts: number;
        qrCodesCreated: number;
        postersCreated: number;
        flameUsesToday: number;
    };
    recentEvents: AuditEvent[];
};
const number = (value: number) => value.toLocaleString('fa-IR');
const dateTime = (value: string | null) => formatPersianDateTime(value);
const eventLabels: Record<string, string> = {
    'club.settings.updated': 'تنظیمات باشگاه تغییر کرد',
    'club.level.created': 'سطح جدید ساخته شد',
    'club.level.updated': 'تنظیمات سطح تغییر کرد',
    'club.badge.created': 'نشان جدید ساخته شد',
    'club.badge.updated': 'نشان به‌روزرسانی شد',
    'club.poster_template.created': 'قالب پوستر ساخته شد',
    'club.poster_template.updated': 'قالب پوستر به‌روزرسانی شد',
    'club.game_scenario.created': 'سناریوی بازی ساخته شد',
    'club.game_scenario.updated': 'سناریوی بازی به‌روزرسانی شد',
};
function PosterTemplateEditor({ template }: { template: PosterTemplate }) {
    const form = useForm({
        title: template.title,
        description: template.description,
        accent_color: template.accentColor,
        sort_order: String(template.sortOrder),
        is_active: template.isActive,
    });
    return (
        <form
            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(
                    '/admin/growth/club/poster-templates/' + template.id,
                );
            }}
        >
            <div className="flex items-center justify-between gap-3 sm:col-span-2">
                <div className="flex items-center gap-2">
                    <span
                        className="size-4 rounded-full border"
                        style={{ backgroundColor: form.data.accent_color }}
                    />
                    <span className="text-xs font-semibold">
                        {template.key} ·{' '}
                        {template.postersCount.toLocaleString('fa-IR')} طرح
                        ذخیره‌شده
                    </span>
                </div>
                <label className="flex items-center gap-2 text-xs">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />{' '}
                    فعال
                </label>
            </div>
            <label className="grid gap-1 text-sm">
                عنوان قالب
                <input
                    value={form.data.title}
                    onChange={(event) =>
                        form.setData('title', event.target.value)
                    }
                    className="h-11 rounded-lg border bg-background px-3"
                />
            </label>
            <label className="grid gap-1 text-sm">
                رنگ تأکیدی
                <input
                    type="color"
                    value={form.data.accent_color}
                    onChange={(event) =>
                        form.setData('accent_color', event.target.value)
                    }
                    className="h-11 w-full rounded-lg border bg-background p-1"
                />
            </label>
            <label className="grid gap-1 text-sm sm:col-span-2">
                توضیحات
                <textarea
                    rows={2}
                    value={form.data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    className="rounded-lg border bg-background p-3"
                />
            </label>
            <label className="grid gap-1 text-sm">
                ترتیب نمایش
                <input
                    type="number"
                    min="0"
                    max="1000"
                    value={form.data.sort_order}
                    onChange={(event) =>
                        form.setData('sort_order', event.target.value)
                    }
                    className="h-11 rounded-lg border bg-background px-3"
                />
            </label>
            <div className="flex items-end">
                <Button size="sm" disabled={form.processing}>
                    <Save className="ml-2 size-4" /> ذخیره قالب
                </Button>
            </div>
            {Object.values(form.errors).map((error) => (
                <p
                    key={error}
                    className="text-xs text-destructive sm:col-span-2"
                >
                    {error}
                </p>
            ))}
        </form>
    );
}

function BadgeEditor({ badge }: { badge: Badge }) {
    const form = useForm({
        title: badge.title,
        description: badge.description,
        icon: badge.icon,
        criteria: JSON.stringify(badge.criteria, null, 2),
        sort_order: String(badge.sortOrder),
        is_active: badge.isActive,
    });

    return (
        <form
            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch('/admin/growth/club/badges/' + badge.id);
            }}
        >
            <div className="flex items-center justify-between gap-3 sm:col-span-2">
                <div className="flex items-center gap-2">
                    <BadgeCheck className="size-4 text-primary" />
                    <span className="text-xs font-semibold">
                        {badge.key} ·{' '}
                        {badge.awardsCount.toLocaleString('fa-IR')} دریافت
                    </span>
                </div>
                <label className="flex items-center gap-2 text-xs">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />
                    فعال
                </label>
            </div>
            <label className="grid gap-1 text-sm">
                عنوان نشان
                <input
                    value={form.data.title}
                    onChange={(event) =>
                        form.setData('title', event.target.value)
                    }
                    className="h-11 rounded-lg border bg-background px-3"
                />
            </label>
            <label className="grid gap-1 text-sm">
                نام آیکون Lucide
                <input
                    value={form.data.icon}
                    onChange={(event) =>
                        form.setData('icon', event.target.value)
                    }
                    className="h-11 rounded-lg border bg-background px-3"
                />
            </label>
            <label className="grid gap-1 text-sm sm:col-span-2">
                توضیحات
                <textarea
                    rows={2}
                    value={form.data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    className="rounded-lg border bg-background p-3"
                />
            </label>
            <label className="grid gap-1 text-sm sm:col-span-2">
                شرط دریافت (JSON)
                <textarea
                    dir="ltr"
                    rows={3}
                    value={form.data.criteria}
                    onChange={(event) =>
                        form.setData('criteria', event.target.value)
                    }
                    className="rounded-lg border bg-background p-3 font-mono text-xs"
                />
                <span className="text-[11px] leading-5 text-muted-foreground">
                    کلیدهای مجاز: min_xp، completed_missions، correct_games،
                    inventory_correct، financial_correct
                </span>
            </label>
            <label className="grid gap-1 text-sm">
                ترتیب نمایش
                <input
                    type="number"
                    min="0"
                    max="1000"
                    value={form.data.sort_order}
                    onChange={(event) =>
                        form.setData('sort_order', event.target.value)
                    }
                    className="h-11 rounded-lg border bg-background px-3"
                />
            </label>
            <div className="flex items-end">
                <Button size="sm" disabled={form.processing}>
                    <Save className="ml-2 size-4" /> ذخیره نشان
                </Button>
            </div>
            {Object.values(form.errors).map((error) => (
                <p
                    key={error}
                    className="text-xs text-destructive sm:col-span-2"
                >
                    {error}
                </p>
            ))}
        </form>
    );
}

function GameScenarioEditor({ scenario }: { scenario: GameScenario }) {
    const hasAttempts = scenario.attemptsCount > 0;
    const form = useForm({
        title: scenario.title,
        description: scenario.description,
        question: scenario.question,
        scenario_data: JSON.stringify(scenario.scenarioData, null, 2),
        steps: scenario.steps?.length
            ? JSON.stringify(scenario.steps, null, 2)
            : '',
        options: JSON.stringify(scenario.options, null, 2),
        correct_option: scenario.correctOption,
        explanation: scenario.explanation,
        xp_reward: String(scenario.xpReward),
        sort_order: String(scenario.sortOrder),
        is_active: scenario.isActive,
    });

    return (
        <form
            className="space-y-3 rounded-xl border p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch('/admin/growth/club/game-scenarios/' + scenario.id);
            }}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="font-bold">{scenario.title}</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {scenario.gameKey === 'inventory'
                            ? 'چالش انبار'
                            : 'هوش مالی'}{' '}
                        · {scenario.key} ·{' '}
                        {scenario.attemptsCount.toLocaleString('fa-IR')} اجرا ·
                        نسخه {scenario.scenarioVersion} · قواعد{' '}
                        {scenario.rulesetVersion}
                    </p>
                </div>
                <label className="flex items-center gap-2 text-xs font-semibold">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />
                    فعال
                </label>
            </div>

            {hasAttempts && (
                <p className="rounded-lg bg-amber-500/10 p-3 text-xs leading-6 text-amber-700">
                    ویرایش این سناریو نسخه تازه می‌سازد؛ تلاش‌های قبلی همچنان با
                    snapshot محتوا و قواعد همان زمان تفسیر می‌شوند.
                </p>
            )}

            <div className="grid gap-3 sm:grid-cols-2">
                <label className="grid gap-1 text-sm sm:col-span-2">
                    عنوان
                    <input
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        className="h-11 rounded-lg border bg-background px-3"
                    />
                </label>
                <label className="grid gap-1 text-sm sm:col-span-2">
                    توضیحات
                    <textarea
                        rows={2}
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        className="rounded-lg border bg-background p-3"
                    />
                </label>
                <label className="grid gap-1 text-sm sm:col-span-2">
                    صورت مسئله قدیمی / معرفی سناریو
                    <textarea
                        rows={3}
                        value={form.data.question}
                        onChange={(event) =>
                            form.setData('question', event.target.value)
                        }
                        className="rounded-lg border bg-background p-3 leading-7"
                    />
                </label>
                <label className="grid gap-1 text-sm">
                    کلید پاسخ صحیح تک‌مرحله‌ای
                    <input
                        value={form.data.correct_option}
                        onChange={(event) =>
                            form.setData('correct_option', event.target.value)
                        }
                        className="h-11 rounded-lg border bg-background px-3"
                    />
                </label>
                <label className="grid gap-1 text-sm">
                    پاداش XP
                    <input
                        type="number"
                        min="0"
                        max="500"
                        value={form.data.xp_reward}
                        onChange={(event) =>
                            form.setData('xp_reward', event.target.value)
                        }
                        className="h-11 rounded-lg border bg-background px-3"
                    />
                </label>
                <label className="grid gap-1 text-sm sm:col-span-2">
                    داده‌های تمرینی تک‌مرحله‌ای (JSON)
                    <textarea
                        rows={4}
                        dir="ltr"
                        value={form.data.scenario_data}
                        onChange={(event) =>
                            form.setData('scenario_data', event.target.value)
                        }
                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                    />
                </label>
                <label className="grid gap-1 text-sm sm:col-span-2">
                    گزینه‌های تک‌مرحله‌ای (JSON با کلید و متن)
                    <textarea
                        rows={5}
                        dir="ltr"
                        value={form.data.options}
                        onChange={(event) =>
                            form.setData('options', event.target.value)
                        }
                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                    />
                </label>
                <label className="grid gap-1 text-sm sm:col-span-2">
                    مراحل چندگانه (JSON Array؛ برای سناریوی تک‌مرحله‌ای خالی
                    بماند)
                    <textarea
                        rows={7}
                        dir="ltr"
                        value={form.data.steps}
                        onChange={(event) =>
                            form.setData('steps', event.target.value)
                        }
                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                        placeholder='[{"key":"step-1","title":"مرحله اول","question":"...","scenario_data":{},"options":[{"key":"a","label":"..."},{"key":"b","label":"..."}],"correct_option":"a","explanation":"..."}]'
                    />
                    <span className="text-xs leading-6 text-muted-foreground">
                        هر مرحله باید key، title، question، scenario_data،
                        options، correct_option و explanation داشته باشد. بین ۲
                        تا ۱۲ مرحله پذیرفته می‌شود.
                    </span>
                </label>
                <label className="grid gap-1 text-sm sm:col-span-2">
                    توضیح آموزشی پاسخ تک‌مرحله‌ای
                    <textarea
                        rows={3}
                        value={form.data.explanation}
                        onChange={(event) =>
                            form.setData('explanation', event.target.value)
                        }
                        className="rounded-lg border bg-background p-3 leading-7"
                    />
                </label>
                <label className="grid gap-1 text-sm">
                    ترتیب نمایش
                    <input
                        type="number"
                        min="0"
                        max="10000"
                        value={form.data.sort_order}
                        onChange={(event) =>
                            form.setData('sort_order', event.target.value)
                        }
                        className="h-11 rounded-lg border bg-background px-3"
                    />
                </label>
                <div className="flex items-end">
                    <Button size="sm" disabled={form.processing}>
                        <Save className="ml-2 size-4" /> ذخیره سناریو
                    </Button>
                </div>
                {Object.values(form.errors).map((error) => (
                    <p
                        key={error}
                        className="text-xs text-destructive sm:col-span-2"
                    >
                        {error}
                    </p>
                ))}
            </div>
        </form>
    );
}

function LevelEditor({ level }: { level: Level }) {
    const form = useForm({
        title: level.title,
        min_xp: String(level.minXp),
        sort_order: String(level.sortOrder),
        is_active: level.isActive,
    });
    return (
        <form
            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_140px_110px_auto] sm:items-end"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch('/admin/growth/club/levels/' + level.id);
            }}
        >
            <label className="space-y-1 text-sm">
                <span>عنوان سطح</span>
                <input
                    className="h-11 w-full rounded-lg border bg-background px-3"
                    value={form.data.title}
                    onChange={(event) =>
                        form.setData('title', event.target.value)
                    }
                />
            </label>
            <label className="space-y-1 text-sm">
                <span>حداقل XP</span>
                <input
                    type="number"
                    min="0"
                    className="h-11 w-full rounded-lg border bg-background px-3"
                    value={form.data.min_xp}
                    onChange={(event) =>
                        form.setData('min_xp', event.target.value)
                    }
                />
            </label>
            <label className="flex h-10 items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={form.data.is_active}
                    disabled={level.minXp === 0}
                    onChange={(event) =>
                        form.setData('is_active', event.target.checked)
                    }
                />{' '}
                فعال
            </label>
            <Button size="sm" disabled={form.processing}>
                <Save className="ml-2 size-4" /> ذخیره
            </Button>
            {Object.values(form.errors).map((error) => (
                <p
                    key={error}
                    className="text-xs text-destructive sm:col-span-4"
                >
                    {error}
                </p>
            ))}
        </form>
    );
}
export default function LenyaClubAdmin({
    levels,
    badges,
    posterTemplates,
    gameScenarios,
    campaign,
    settings,
    stats,
    recentEvents,
}: Props) {
    const settingForm = useForm({
        enabled: settings.enabled,
        daily_xp_cap: String(settings.dailyXpCap),
        weekly_xp_cap: String(settings.weeklyXpCap),
        flame_lab_enabled: settings.flameLabEnabled,
        qr_enabled: settings.qrEnabled,
        poster_enabled: settings.posterEnabled,
        daily_flame_lab_limit: String(settings.dailyFlameLabLimit),
        inventory_game_enabled: settings.inventoryGameEnabled,
        financial_game_enabled: settings.financialGameEnabled,
    });
    const newTemplate = useForm({
        key: '',
        title: '',
        description: '',
        accent_color: '#8B5CF6',
    });
    const newBadge = useForm({
        key: '',
        title: '',
        description: '',
        icon: 'award',
        criteria: '{"completed_missions":1}',
    });
    const newScenario = useForm({
        scenario_key: '',
        game_key: 'inventory',
        difficulty: 'easy',
        title: '',
        description: '',
        question: '',
        scenario_data:
            '{"product":"کالای نمونه","onHand":50,"dailyDemand":10,"leadTimeDays":3}',
        steps: '',
        options:
            '[{"key":"choice_a","label":"گزینه اول"},{"key":"choice_b","label":"گزینه دوم"},{"key":"choice_c","label":"گزینه سوم"}]',
        correct_option: 'choice_a',
        explanation: '',
        xp_reward: '35',
        sort_order: '100',
        is_active: true,
    });
    const newLevel = useForm({ key: '', title: '', min_xp: '' });
    return (
        <>
            <Head title="مدیریت Lenya Club" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>مرکز مدیریت Lenya Club</>}
                    description={
                        <>تنظیم سطح‌ها، سقف XP و مشاهده شاخص‌های تجمیعی باشگاه.</>
                    }
                    eyebrow={<>مدیریت پلتفرم لنیا</>}
                ></PageContextHeader>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    {[
                        {
                            label: 'کاربران فعال ۳۰ روزه',
                            value: stats.activeUsers30d,
                            icon: <Users />,
                        },
                        {
                            label: 'XP توزیع‌شده',
                            value: stats.xpDistributed,
                            icon: <Zap />,
                        },
                        {
                            label: 'XP امروز',
                            value: stats.xpToday,
                            icon: <Sparkles />,
                        },
                        {
                            label: 'مأموریت فعال',
                            value: stats.activeMissions,
                            icon: <Trophy />,
                        },
                        {
                            label: 'مأموریت تکمیل‌شده',
                            value: stats.completedMissions,
                            icon: <Award />,
                        },
                        {
                            label: 'نشان‌های دریافت‌شده',
                            value: stats.badgesAwarded,
                            icon: <BadgeCheck />,
                        },
                        {
                            label: 'تلاش‌های بازی',
                            value: stats.gameAttempts,
                            icon: <Gamepad2 />,
                        },
                        {
                            label: 'پاسخ‌های درست بازی',
                            value: stats.correctGameAttempts,
                            icon: <ShieldCheck />,
                        },
                        {
                            label: 'QR ساخته‌شده',
                            value: stats.qrCodesCreated,
                            icon: <QrCode />,
                        },
                        {
                            label: 'پوستر ساخته‌شده',
                            value: stats.postersCreated,
                            icon: <ImagePlus />,
                        },
                        {
                            label: 'استفاده امروز از شعله',
                            value: stats.flameUsesToday,
                            icon: <Sparkles />,
                        },
                    ].map((item) => (
                        <Card key={item.label}>
                            <CardContent className="flex items-center gap-3 p-4">
                                <span className="rounded-xl bg-primary/10 p-3 text-primary">
                                    {item.icon}
                                </span>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        {item.label}
                                    </p>
                                    <p className="text-2xl font-black tabular-nums">
                                        {number(item.value)}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </section>
                {campaign.missions.length > 0 && (
                    <Card>
                        <CardHeader className="gap-3">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <Trophy className="size-5 text-primary" />
                                    گزارش مسیر ۳۰ روز پلن Start
                                </CardTitle>
                                <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                    آمار تجمیعی مشارکت، تکمیل مأموریت‌ها و وضعیت
                                    جایزه؛ اطلاعات هویتی کاربران در این گزارش
                                    نمایش داده نمی‌شود.
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                {[
                                    {
                                        label: 'مشارکت‌کنندگان مسیر',
                                        value: campaign.participants,
                                    },
                                    {
                                        label: 'کاربران دارای مأموریت تکمیل‌شده',
                                        value: campaign.participantsWithCompletedMission,
                                    },
                                    {
                                        label: 'امتیاز توزیع‌شده در مسیر',
                                        value: campaign.pointsAwarded,
                                    },
                                    {
                                        label: 'مأموریت‌های مسیر',
                                        value: campaign.missionCount,
                                    },
                                ].map((item) => (
                                    <div
                                        key={item.label}
                                        className="rounded-xl border bg-muted/20 p-3"
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {item.label}
                                        </p>
                                        <p className="mt-1 text-xl font-black tabular-nums">
                                            {number(item.value)}
                                        </p>
                                    </div>
                                ))}
                            </div>
                            <div className="space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                    <span className="font-semibold">
                                        پیشرفت امتیازهای توزیع‌شده نسبت به هدف
                                    </span>
                                    <span className="font-black tabular-nums">
                                        {number(campaign.pointsAwarded)} /{' '}
                                        {number(campaign.goalPoints)}
                                    </span>
                                </div>
                                <div
                                    className="h-2.5 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    aria-label="پیشرفت امتیازهای توزیع‌شده مسیر Start"
                                    aria-valuemin={0}
                                    aria-valuemax={campaign.goalPoints}
                                    aria-valuenow={Math.min(
                                        campaign.pointsAwarded,
                                        campaign.goalPoints,
                                    )}
                                >
                                    <div
                                        className="h-full rounded-full bg-primary transition-[width] duration-500 motion-reduce:transition-none"
                                        style={{
                                            width:
                                                Math.min(
                                                    100,
                                                    Math.round(
                                                        (campaign.pointsAwarded /
                                                            Math.max(
                                                                1,
                                                                campaign.goalPoints,
                                                            )) *
                                                            100,
                                                    ),
                                                ) + '%',
                                        }}
                                    />
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    سقف امتیاز قابل کسب:{' '}
                                    {number(campaign.maxPoints)} · هدف جایزه:{' '}
                                    {number(campaign.goalPoints)}
                                </p>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[680px] text-sm">
                                    <thead>
                                        <tr className="border-b text-right text-xs text-muted-foreground">
                                            <th className="px-3 py-2 font-medium">
                                                مأموریت
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                امتیاز
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                شرکت‌کنندگان
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                تکمیل‌شده
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                در انتظار بررسی
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {campaign.missions.map((mission) => (
                                            <tr
                                                key={mission.id}
                                                className="border-b last:border-0"
                                            >
                                                <td className="px-3 py-3">
                                                    <span className="font-semibold">
                                                        {mission.title}
                                                    </span>
                                                    {mission.optional && (
                                                        <span className="mr-2 rounded-full border px-2 py-0.5 text-[10px] text-muted-foreground">
                                                            اختیاری
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {number(
                                                        mission.pointsReward,
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {number(
                                                        mission.participants,
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {number(mission.completed)}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {number(mission.submitted)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                                <div>
                                    <p className="font-semibold">
                                        جایزه:{' '}
                                        {campaign.reward.title ??
                                            '۳۰ روز پلن Start'}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {number(campaign.reward.pointsCost)}{' '}
                                        امتیاز ·{' '}
                                        {number(campaign.reward.durationDays)}{' '}
                                        روز
                                    </p>
                                </div>
                                <div className="grid grid-cols-2 gap-2 text-xs">
                                    <p>
                                        دریافت فعال:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.redemptions
                                                    .active,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        دریافت زمان‌بندی‌شده:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.redemptions
                                                    .scheduled,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        اعتبار آماده فعال‌سازی:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.redemptions
                                                    .voucher,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        سایر دریافت‌ها:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.redemptions
                                                    .other,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        Grant فعال:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.grants.active,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        Grant زمان‌بندی‌شده:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.grants
                                                    .scheduled,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        Grant آماده فعال‌سازی:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.grants.voucher,
                                            )}
                                        </strong>
                                    </p>
                                    <p>
                                        سایر Grantها:{' '}
                                        <strong className="tabular-nums">
                                            {number(
                                                campaign.reward.grants.other,
                                            )}
                                        </strong>
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <ShieldCheck className="size-5 text-primary" />{' '}
                            رویدادهای مدیریتی Lenya Club
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {recentEvents.length ? (
                            recentEvents.map((event) => (
                                <div
                                    key={event.id}
                                    className="flex flex-wrap items-center justify-between gap-2 border-b pb-3 last:border-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">
                                            {eventLabels[event.eventKey] ??
                                                event.eventKey}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            مدیر #{number(event.actorUserId)} ·{' '}
                                            {event.subjectType ?? 'رویداد'}
                                            {event.subjectId
                                                ? ' #' + number(event.subjectId)
                                                : ''}
                                        </p>
                                    </div>
                                    <time className="shrink-0 text-xs text-muted-foreground">
                                        {dateTime(event.occurredAt)}
                                    </time>
                                </div>
                            ))
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                هنوز رویداد مدیریتی ثبت نشده است.
                            </p>
                        )}
                    </CardContent>
                </Card>
                <section className="grid gap-6 xl:grid-cols-[1.2fr_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Trophy className="size-5 text-primary" />{' '}
                                مدیریت سطح‌ها
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {levels.map((level) => (
                                <LevelEditor key={level.id} level={level} />
                            ))}
                            <form
                                className="grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    newLevel.post('/admin/growth/club/levels', {
                                        onSuccess: () => newLevel.reset(),
                                    });
                                }}
                            >
                                <label className="space-y-1 text-sm">
                                    <span>شناسه انگلیسی</span>
                                    <input
                                        required
                                        pattern="[a-z][a-z0-9_]*"
                                        className="h-11 w-full rounded-lg border bg-background px-3"
                                        placeholder="innovator"
                                        value={newLevel.data.key}
                                        onChange={(event) =>
                                            newLevel.setData(
                                                'key',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>عنوان فارسی</span>
                                    <input
                                        required
                                        className="h-11 w-full rounded-lg border bg-background px-3"
                                        value={newLevel.data.title}
                                        onChange={(event) =>
                                            newLevel.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>XP لازم</span>
                                    <input
                                        required
                                        type="number"
                                        min="0"
                                        className="h-11 w-full rounded-lg border bg-background px-3"
                                        value={newLevel.data.min_xp}
                                        onChange={(event) =>
                                            newLevel.setData(
                                                'min_xp',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <div className="sm:col-span-3">
                                    <Button
                                        size="sm"
                                        disabled={newLevel.processing}
                                    >
                                        افزودن سطح
                                    </Button>
                                </div>
                                {Object.values(newLevel.errors).map((error) => (
                                    <p
                                        key={error}
                                        className="text-xs text-destructive sm:col-span-3"
                                    >
                                        {error}
                                    </p>
                                ))}
                            </form>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ShieldCheck className="size-5 text-primary" />{' '}
                                تنظیمات و کنترل مصرف
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="space-y-4"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    settingForm.patch(
                                        '/admin/growth/club/settings',
                                    );
                                }}
                            >
                                <label className="flex items-center gap-2 text-sm font-semibold">
                                    <input
                                        type="checkbox"
                                        checked={settingForm.data.enabled}
                                        onChange={(event) =>
                                            settingForm.setData(
                                                'enabled',
                                                event.target.checked,
                                            )
                                        }
                                    />{' '}
                                    فعال‌بودن Lenya Club برای کاربران
                                </label>
                                <div className="rounded-xl border p-3">
                                    <p className="mb-3 text-sm font-bold">
                                        دسترسی ابزارهای شخصی
                                    </p>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    settingForm.data
                                                        .flame_lab_enabled
                                                }
                                                onChange={(event) =>
                                                    settingForm.setData(
                                                        'flame_lab_enabled',
                                                        event.target.checked,
                                                    )
                                                }
                                            />{' '}
                                            آزمایشگاه شعله
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    settingForm.data.qr_enabled
                                                }
                                                onChange={(event) =>
                                                    settingForm.setData(
                                                        'qr_enabled',
                                                        event.target.checked,
                                                    )
                                                }
                                            />{' '}
                                            سازنده QR
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    settingForm.data
                                                        .poster_enabled
                                                }
                                                onChange={(event) =>
                                                    settingForm.setData(
                                                        'poster_enabled',
                                                        event.target.checked,
                                                    )
                                                }
                                            />{' '}
                                            استودیوی پوستر
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    settingForm.data
                                                        .inventory_game_enabled
                                                }
                                                onChange={(event) =>
                                                    settingForm.setData(
                                                        'inventory_game_enabled',
                                                        event.target.checked,
                                                    )
                                                }
                                            />{' '}
                                            چالش انبار
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    settingForm.data
                                                        .financial_game_enabled
                                                }
                                                onChange={(event) =>
                                                    settingForm.setData(
                                                        'financial_game_enabled',
                                                        event.target.checked,
                                                    )
                                                }
                                            />{' '}
                                            هوش مالی
                                        </label>
                                    </div>
                                </div>
                                <label className="block space-y-1 text-sm">
                                    <span>
                                        سقف درخواست روزانه آزمایشگاه شعله برای
                                        هر کاربر
                                    </span>
                                    <input
                                        type="number"
                                        min="0"
                                        max="500"
                                        className="h-11 w-full rounded-lg border bg-background px-3"
                                        value={
                                            settingForm.data
                                                .daily_flame_lab_limit
                                        }
                                        onChange={(event) =>
                                            settingForm.setData(
                                                'daily_flame_lab_limit',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>سقف XP روزانه هر کاربر</span>
                                    <input
                                        type="number"
                                        min="0"
                                        max="1000000"
                                        className="h-11 w-full rounded-lg border bg-background px-3"
                                        value={settingForm.data.daily_xp_cap}
                                        onChange={(event) =>
                                            settingForm.setData(
                                                'daily_xp_cap',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>سقف XP هفتگی هر کاربر</span>
                                    <input
                                        type="number"
                                        min="0"
                                        max="5000000"
                                        className="h-11 w-full rounded-lg border bg-background px-3"
                                        value={settingForm.data.weekly_xp_cap}
                                        onChange={(event) =>
                                            settingForm.setData(
                                                'weekly_xp_cap',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    XP ثبت‌شده در دفترکل تغییرناپذیر است. تغییر
                                    سقف‌ها فقط روی پاداش‌های بعدی اثر می‌گذارد و XP
                                    موجود را دست‌کاری نمی‌کند.
                                </p>
                                <Button disabled={settingForm.processing}>
                                    <Save className="ml-2 size-4" /> ذخیره
                                    تنظیمات
                                </Button>
                                {Object.values(settingForm.errors).map(
                                    (error) => (
                                        <p
                                            key={error}
                                            className="text-xs text-destructive"
                                        >
                                            {error}
                                        </p>
                                    ),
                                )}
                            </form>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <BadgeCheck className="size-5 text-primary" />{' '}
                                مدیریت نشان‌های افتخار
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {badges.map((badge) => (
                                <BadgeEditor key={badge.id} badge={badge} />
                            ))}
                            <form
                                className="grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    newBadge.post('/admin/growth/club/badges', {
                                        onSuccess: () => newBadge.reset(),
                                    });
                                }}
                            >
                                <p className="text-sm font-bold sm:col-span-2">
                                    تعریف نشان جدید
                                </p>
                                <label className="grid gap-1 text-sm">
                                    کلید انگلیسی
                                    <input
                                        required
                                        pattern="[a-z][a-z0-9_-]*"
                                        value={newBadge.data.key}
                                        onChange={(event) =>
                                            newBadge.setData(
                                                'key',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                        placeholder="daily-builder"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    عنوان نشان
                                    <input
                                        required
                                        value={newBadge.data.title}
                                        onChange={(event) =>
                                            newBadge.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    نام آیکون Lucide
                                    <input
                                        required
                                        value={newBadge.data.icon}
                                        onChange={(event) =>
                                            newBadge.setData(
                                                'icon',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    شرط دریافت (JSON)
                                    <textarea
                                        required
                                        dir="ltr"
                                        rows={3}
                                        value={newBadge.data.criteria}
                                        onChange={(event) =>
                                            newBadge.setData(
                                                'criteria',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    توضیحات
                                    <textarea
                                        required
                                        rows={2}
                                        value={newBadge.data.description}
                                        onChange={(event) =>
                                            newBadge.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3"
                                    />
                                </label>
                                <div className="sm:col-span-2">
                                    <Button
                                        size="sm"
                                        disabled={newBadge.processing}
                                    >
                                        افزودن نشان
                                    </Button>
                                </div>
                                {Object.values(newBadge.errors).map((error) => (
                                    <p
                                        key={error}
                                        className="text-xs text-destructive sm:col-span-2"
                                    >
                                        {error}
                                    </p>
                                ))}
                            </form>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Gamepad2 className="size-5 text-primary" />{' '}
                                مدیریت سناریوهای بازی
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                <span>
                                    {number(stats.gameScenarios)} سناریو
                                </span>
                                <span>
                                    {number(stats.activeGameScenarios)} سناریوی
                                    فعال
                                </span>
                                <span>
                                    سناریوهای استفاده‌شده برای حفظ تاریخچه قفل
                                    می‌شوند.
                                </span>
                            </div>
                            {gameScenarios.map((scenario) => (
                                <GameScenarioEditor
                                    key={scenario.id}
                                    scenario={scenario}
                                />
                            ))}
                            <form
                                className="grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    newScenario.post(
                                        '/admin/growth/club/game-scenarios',
                                        {
                                            onSuccess: () =>
                                                newScenario.reset(),
                                        },
                                    );
                                }}
                            >
                                <p className="text-sm font-bold sm:col-span-2">
                                    افزودن سناریوی جدید
                                </p>
                                <label className="grid gap-1 text-sm">
                                    کلید یکتا
                                    <input
                                        required
                                        pattern="[a-z0-9][a-z0-9_-]*"
                                        value={newScenario.data.scenario_key}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'scenario_key',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                        placeholder="inventory-seasonal-01"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    بازی
                                    <select
                                        value={newScenario.data.game_key}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'game_key',
                                                event.target.value as
                                                    | 'inventory'
                                                    | 'financial',
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    >
                                        <option value="inventory">
                                            چالش انبار
                                        </option>
                                        <option value="financial">
                                            هوش مالی
                                        </option>
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    درجه سختی
                                    <select
                                        value={newScenario.data.difficulty}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'difficulty',
                                                event.target.value as
                                                    | 'easy'
                                                    | 'medium'
                                                    | 'advanced',
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    >
                                        <option value="easy">آسان</option>
                                        <option value="medium">متوسط</option>
                                        <option value="advanced">
                                            پیشرفته
                                        </option>
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    پاداش XP
                                    <input
                                        type="number"
                                        min="0"
                                        max="500"
                                        value={newScenario.data.xp_reward}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'xp_reward',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    عنوان
                                    <input
                                        required
                                        value={newScenario.data.title}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    توضیحات
                                    <textarea
                                        required
                                        rows={2}
                                        value={newScenario.data.description}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    صورت مسئله
                                    <textarea
                                        required
                                        rows={3}
                                        value={newScenario.data.question}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'question',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3 leading-7"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    داده‌های سناریو (JSON object)
                                    <textarea
                                        required
                                        dir="ltr"
                                        rows={4}
                                        value={newScenario.data.scenario_data}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'scenario_data',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    گزینه‌ها (JSON array؛ کلید و متن)
                                    <textarea
                                        required
                                        dir="ltr"
                                        rows={5}
                                        value={newScenario.data.options}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'options',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    مراحل چندگانه (JSON Array؛ برای سناریوی
                                    تک‌مرحله‌ای خالی بماند)
                                    <textarea
                                        rows={7}
                                        dir="ltr"
                                        value={newScenario.data.steps}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'steps',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3 font-mono text-xs"
                                        placeholder='[{"key":"step-1","title":"مرحله اول","question":"...","scenario_data":{},"options":[{"key":"a","label":"..."},{"key":"b","label":"..."}],"correct_option":"a","explanation":"..."}]'
                                    />
                                    <span className="text-xs leading-6 text-muted-foreground">
                                        ۲ تا ۱۲ مرحله با پاسخ و توضیح مستقل.
                                        ارسال آرایه خالی یا فیلد خالی به معنی
                                        سناریوی تک‌مرحله‌ای فعلی است.
                                    </span>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    کلید پاسخ صحیح
                                    <input
                                        required
                                        value={newScenario.data.correct_option}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'correct_option',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    ترتیب نمایش
                                    <input
                                        type="number"
                                        min="0"
                                        max="10000"
                                        value={newScenario.data.sort_order}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'sort_order',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    توضیح آموزشی
                                    <textarea
                                        required
                                        rows={3}
                                        value={newScenario.data.explanation}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'explanation',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3 leading-7"
                                    />
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={newScenario.data.is_active}
                                        onChange={(event) =>
                                            newScenario.setData(
                                                'is_active',
                                                event.target.checked,
                                            )
                                        }
                                    />{' '}
                                    انتشار فعال
                                </label>
                                <div className="flex items-center">
                                    <Button
                                        size="sm"
                                        disabled={newScenario.processing}
                                    >
                                        ساخت سناریو
                                    </Button>
                                </div>
                                {Object.values(newScenario.errors).map(
                                    (error) => (
                                        <p
                                            key={error}
                                            className="text-xs text-destructive sm:col-span-2"
                                        >
                                            {error}
                                        </p>
                                    ),
                                )}
                            </form>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ImagePlus className="size-5 text-primary" />{' '}
                                کتابخانه قالب‌های پوستر
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {posterTemplates.map((template) => (
                                <PosterTemplateEditor
                                    key={template.id}
                                    template={template}
                                />
                            ))}
                            <form
                                className="grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    newTemplate.post(
                                        '/admin/growth/club/poster-templates',
                                        {
                                            onSuccess: () =>
                                                newTemplate.reset(),
                                        },
                                    );
                                }}
                            >
                                <p className="text-sm font-bold sm:col-span-2">
                                    افزودن قالب جدید
                                </p>
                                <label className="grid gap-1 text-sm">
                                    کلید انگلیسی
                                    <input
                                        required
                                        pattern="[a-z][a-z0-9_-]*"
                                        value={newTemplate.data.key}
                                        onChange={(event) =>
                                            newTemplate.setData(
                                                'key',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                        placeholder="seasonal"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    عنوان
                                    <input
                                        required
                                        value={newTemplate.data.title}
                                        onChange={(event) =>
                                            newTemplate.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    رنگ تأکیدی
                                    <input
                                        type="color"
                                        value={newTemplate.data.accent_color}
                                        onChange={(event) =>
                                            newTemplate.setData(
                                                'accent_color',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 w-full rounded-lg border bg-background p-1"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    توضیحات
                                    <textarea
                                        required
                                        rows={2}
                                        value={newTemplate.data.description}
                                        onChange={(event) =>
                                            newTemplate.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-lg border bg-background p-3"
                                    />
                                </label>
                                <div className="sm:col-span-2">
                                    <Button
                                        size="sm"
                                        disabled={newTemplate.processing}
                                    >
                                        افزودن قالب
                                    </Button>
                                </div>
                                {Object.values(newTemplate.errors).map(
                                    (error) => (
                                        <p
                                            key={error}
                                            className="text-xs text-destructive sm:col-span-2"
                                        >
                                            {error}
                                        </p>
                                    ),
                                )}
                            </form>
                        </CardContent>
                    </Card>
                </section>
            </main>
        </>
    );
}
