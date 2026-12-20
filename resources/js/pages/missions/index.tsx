import { Head, useForm } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpLeft,
    Award,
    Clock3,
    Gift,
    Sparkles,
    Trophy,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Mission = {
    id: number;
    mission_type: 'manual' | 'event';
    title: string;
    description: string | null;
    requirements: {
        instructions?: string | null;
        evidence_title?: string | null;
        evidence_hint?: string | null;
        evidence_types?: string[];
    } | null;
    evidence_retention_days: number;
    category: string;
    points_reward: number;
    xp_reward: number;
    recurrence: string;
    evidence_required: boolean;
    ends_at: string | null;
    status: string;
    review_note: string | null;
};
type Reward = {
    id: number;
    idempotency_key: string;
    title: string;
    description: string | null;
    points_cost: number;
    duration_days: number;
    plan_name: string | null;
    remaining_points: number;
};
type LedgerEntry = {
    id: number;
    entry_type: string;
    points_delta: number;
    balance_after: number;
    reason: string | null;
    expires_at: string | null;
    occurred_at: string;
};
type Redemption = {
    id: number;
    title: string | null;
    points_cost: number;
    status: string;
    starts_at: string | null;
    ends_at: string | null;
};
type MissionHistory = {
    id: number;
    title: string | null;
    points_reward: number;
    status: string;
    review_note: string | null;
    updated_at: string | null;
};
type Props = {
    missionHistory: MissionHistory[];
    wallet: {
        balance: number;
        earned: number;
        spent: number;
        expired: number;
        expiring: number;
        next_expiry: string | null;
    };
    missions: Mission[];
    rewards: Reward[];
    ledger: LedgerEntry[];
    redemptions: Redemption[];
};

const number = (value: number) => value.toLocaleString('fa-IR');
const date = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
              dateStyle: 'medium',
              timeZone: 'Asia/Tehran',
          }).format(new Date(value))
        : '—';

function MissionCard({ mission }: { mission: Mission }) {
    const [expanded, setExpanded] = useState(false);
    const evidenceTypes = mission.requirements?.evidence_types?.length
        ? mission.requirements.evidence_types
        : ['image', 'video', 'document', 'text'];
    const acceptsText = evidenceTypes.includes('text');
    const acceptsFile = evidenceTypes.some((type) =>
        ['image', 'video', 'document'].includes(type),
    );
    const fileAccept = [
        ...(evidenceTypes.includes('image') ? ['.jpg', '.jpeg', '.png'] : []),
        ...(evidenceTypes.includes('video') ? ['.mp4', '.webm', '.mov'] : []),
        ...(evidenceTypes.includes('document') ? ['.pdf'] : []),
    ].join(',');
    const evidenceTypeLabels: Record<string, string> = {
        image: 'تصویر یا اسکرین‌شات',
        video: 'ویدئو',
        document: 'فایل PDF',
        text: 'توضیح متنی',
    };
    const form = useForm<{
        evidence_text: string;
        evidence_file: File | null;
        evidence_consent: boolean;
    }>({ evidence_text: '', evidence_file: null, evidence_consent: false });
    const canSubmit =
        mission.mission_type !== 'event' &&
        ['available', 'rejected'].includes(mission.status);

    return (
        <Card className="overflow-hidden border-border/70 transition-shadow hover:shadow-md">
            <CardContent className="p-5">
                <div className="flex items-start justify-between gap-4">
                    <div className="flex min-w-0 items-start gap-3">
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                            <Trophy className="size-5" />
                        </span>
                        <div className="min-w-0">
                            <h3 className="font-bold">{mission.title}</h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {mission.description ||
                                    'جزئیات این مأموریت توسط مدیر اعلام می‌شود.'}
                            </p>
                            {mission.requirements?.instructions && (
                                <div className="mt-3 rounded-xl bg-muted/50 p-3">
                                    <p className="mb-2 text-xs font-bold text-foreground">
                                        روش انجام مأموریت
                                    </p>
                                    <ol className="list-inside list-decimal space-y-1 text-sm leading-6 text-muted-foreground">
                                        {mission.requirements.instructions
                                            .split(/\r?\n/)
                                            .map((step) => step.trim())
                                            .filter(Boolean)
                                            .map((step, index) => (
                                                <li key={index}>{step}</li>
                                            ))}
                                    </ol>
                                </div>
                            )}
                        </div>
                    </div>
                    <div className="flex shrink-0 flex-col items-end gap-1">
                        <span className="rounded-full bg-amber-500/10 px-3 py-1 text-sm font-bold text-amber-700">
                            +{number(mission.points_reward)} امتیاز
                        </span>
                        {mission.xp_reward > 0 && (
                            <span className="rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                                +{number(mission.xp_reward)} XP
                            </span>
                        )}
                    </div>
                </div>
                <div className="mt-4 flex flex-wrap gap-3 text-xs text-muted-foreground">
                    <span>
                        {mission.recurrence === 'once'
                            ? 'یک‌بار'
                            : mission.recurrence === 'daily'
                              ? 'روزانه'
                              : mission.recurrence === 'weekly'
                                ? 'هفتگی'
                                : 'ماهانه'}
                    </span>
                    <span>•</span>
                    <span>
                        {mission.evidence_required
                            ? 'نیازمند مدرک'
                            : 'بدون مدرک'}
                    </span>
                    <span>•</span>
                    <span>
                        {mission.ends_at
                            ? 'پایان: ' + date(mission.ends_at)
                            : 'بدون مهلت پایان'}
                    </span>
                </div>
                <div className="mt-4 flex items-center justify-between gap-3">
                    <span
                        className={
                            'rounded-full px-3 py-1 text-xs font-semibold ' +
                            (mission.status === 'completed'
                                ? 'bg-emerald-500/10 text-emerald-700'
                                : mission.status === 'submitted'
                                  ? 'bg-blue-500/10 text-blue-700'
                                  : mission.status === 'rejected'
                                    ? 'bg-rose-500/10 text-rose-700'
                                    : 'bg-muted text-muted-foreground')
                        }
                    >
                        {mission.status === 'completed'
                            ? 'تکمیل‌شده'
                            : mission.status === 'submitted'
                              ? 'در انتظار بررسی'
                              : mission.status === 'rejected'
                                ? 'نیازمند اصلاح'
                                : 'قابل انجام'}
                    </span>
                    {canSubmit && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setExpanded(!expanded)}
                        >
                            {expanded ? 'بستن' : 'انجام مأموریت'}
                        </Button>
                    )}
                </div>
                {mission.review_note && (
                    <p className="mt-3 rounded-xl bg-rose-500/5 p-3 text-sm text-rose-700">
                        {mission.review_note}
                    </p>
                )}
                {expanded && canSubmit && (
                    <form
                        className="mt-4 space-y-3 rounded-2xl bg-muted/40 p-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(
                                '/missions/' + mission.id + '/submissions',
                                {
                                    forceFormData: true,
                                    onSuccess: () => setExpanded(false),
                                },
                            );
                        }}
                    >
                        {mission.evidence_required && (
                            <div className="rounded-xl border border-primary/20 bg-primary/5 p-3">
                                <p className="text-sm font-semibold">
                                    {mission.requirements?.evidence_title ||
                                        'مدرک موردنیاز مأموریت'}
                                </p>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    {mission.requirements?.evidence_hint ||
                                        'مدرکی ارسال کنید که انجام این مأموریت را به‌روشنی نشان دهد.'}
                                </p>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    برای اثبات انجام، دست‌کم یکی از روش‌های مجاز
                                    زیر را ارسال کنید.
                                </p>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    روش‌های پذیرفته‌شده:{' '}
                                    {evidenceTypes
                                        .map(
                                            (type) =>
                                                evidenceTypeLabels[type] ||
                                                type,
                                        )
                                        .join('، ')}
                                </p>
                            </div>
                        )}
                        {acceptsText && (
                            <label className="block space-y-1 text-sm">
                                <span>
                                    شرح انجام یا نتیجه کار{' '}
                                    {mission.evidence_required
                                        ? '(در صورت انتخاب توضیح متنی)'
                                        : '(اختیاری)'}
                                </span>
                                <textarea
                                    className="min-h-24 w-full rounded-xl border bg-background p-3"
                                    value={form.data.evidence_text}
                                    onChange={(event) =>
                                        form.setData(
                                            'evidence_text',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={5000}
                                    required={
                                        mission.evidence_required &&
                                        !acceptsFile
                                    }
                                    placeholder="بنویسید چه کاری انجام دادید و چه نتیجه‌ای گرفتید."
                                />
                            </label>
                        )}
                        {acceptsFile && (
                            <label className="block space-y-1 text-sm">
                                <span>
                                    {mission.requirements?.evidence_title ||
                                        'بارگذاری مدرک'}
                                    {mission.evidence_required && !acceptsText
                                        ? ' (الزامی)'
                                        : ' (اختیاری)'}
                                </span>
                                <input
                                    type="file"
                                    accept={fileAccept}
                                    required={
                                        mission.evidence_required &&
                                        !acceptsText
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'evidence_file',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                <span className="block text-xs leading-6 text-muted-foreground">
                                    تصویر و PDF تا ۵ مگابایت؛ ویدئو تا ۲۰
                                    مگابایت. اطلاعات محرمانه مثل رمز عبور یا
                                    کدهای یک‌بارمصرف را در تصویر قرار ندهید.
                                </span>
                            </label>
                        )}
                        {mission.evidence_required && (
                            <p className="text-xs leading-6 text-muted-foreground">
                                مدرک ارسالی فقط برای بررسی همین مأموریت در فضای
                                خصوصی نگهداری می‌شود و پس از{' '}
                                {number(mission.evidence_retention_days)} روز از
                                زمان بررسی طبق سیاست نگهداری حذف خواهد شد.
                            </p>
                        )}
                        {(mission.evidence_required ||
                            form.data.evidence_file !== null ||
                            form.data.evidence_text.trim().length > 0) && (
                            <label className="flex items-start gap-2 text-xs leading-6 text-muted-foreground">
                                <input
                                    type="checkbox"
                                    required
                                    checked={form.data.evidence_consent}
                                    onChange={(event) =>
                                        form.setData(
                                            'evidence_consent',
                                            event.target.checked,
                                        )
                                    }
                                />
                                با نگهداری امن توضیح یا فایل ارسالی برای بررسی
                                این مأموریت و حذف آن طبق دوره اعلام‌شده موافقم.
                            </label>
                        )}
                        {Object.entries(form.errors).map(([key, error]) => (
                            <p key={key} className="text-sm text-destructive">
                                {error}
                            </p>
                        ))}
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'در حال ارسال…'
                                : 'ارسال برای بررسی'}
                        </Button>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

function RewardCard({ reward, balance }: { reward: Reward; balance: number }) {
    const [confirm, setConfirm] = useState(false);
    const form = useForm({ idempotency_key: reward.idempotency_key });
    const eligible = balance >= reward.points_cost;
    return (
        <Card className="border-border/70">
            <CardContent className="p-5">
                <div className="flex items-start gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-violet-500/10 text-violet-600">
                        <Gift className="size-5" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <h3 className="font-bold">{reward.title}</h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {reward.description ||
                                reward.plan_name ||
                                'دسترسی موقت به امکانات Lenya'}
                        </p>
                    </div>
                </div>
                <div className="mt-4 flex items-end justify-between gap-3">
                    <div>
                        <p className="text-xl font-black tabular-nums">
                            {number(reward.points_cost)}{' '}
                            <span className="text-xs font-medium text-muted-foreground">
                                امتیاز
                            </span>
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {number(reward.duration_days)} روز اعتبار
                        </p>
                    </div>
                    <Button
                        size="sm"
                        disabled={!eligible || form.processing}
                        onClick={() => {
                            if (!confirm) {
                                setConfirm(true);
                                return;
                            }
                            form.post(
                                '/rewards/' + reward.id + '/redemptions',
                                {
                                    onSuccess: () => {
                                        form.setData(
                                            'idempotency_key',
                                            crypto.randomUUID(),
                                        );
                                        setConfirm(false);
                                    },
                                },
                            );
                        }}
                    >
                        {confirm
                            ? 'تأیید دریافت'
                            : eligible
                              ? 'دریافت پاداش'
                              : number(reward.remaining_points) +
                                ' امتیاز کم داری'}
                    </Button>
                </div>
                {confirm && (
                    <p className="mt-3 text-xs text-muted-foreground">
                        با تأیید، امتیاز لازم از موجودی شما کسر و دسترسی پاداش
                        فعال می‌شود.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

export default function MissionsIndex({
    wallet,
    missions,
    rewards,
    ledger,
    redemptions,
    missionHistory,
}: Props) {
    return (
        <AppLayout
            breadcrumbs={[{ title: 'مأموریت‌ها و پاداش‌ها', href: '/missions' }]}
        >
            <Head title="مأموریت‌ها و پاداش‌ها" />
            <main
                className="mx-auto w-full max-w-7xl space-y-8 p-4 sm:p-6 lg:p-8"
                dir="rtl"
            >
                <section className="relative overflow-hidden rounded-[2rem] bg-gradient-to-br from-slate-950 via-indigo-950 to-violet-950 p-6 text-white shadow-xl sm:p-9">
                    <div className="pointer-events-none absolute -top-20 -left-12 size-64 rounded-full bg-violet-500/20 blur-3xl" />
                    <div className="relative flex flex-col justify-between gap-8 lg:flex-row lg:items-end">
                        <div className="max-w-2xl">
                            <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs text-violet-100">
                                <Sparkles className="size-3.5" />
                                باشگاه امتیاز لنیا
                            </span>
                            <h1 className="mt-4 text-3xl font-black tracking-tight sm:text-4xl">
                                هر قدم، یک امتیاز تازه.
                            </h1>
                            <p className="mt-3 max-w-xl text-sm leading-7 text-slate-300">
                                مأموریت‌ها را انجام بده، امتیاز جمع کن و آن را به
                                امکانات واقعی Lenya تبدیل کن.
                            </p>
                        </div>
                        <div className="min-w-56 rounded-3xl border border-white/15 bg-white/10 p-5 backdrop-blur">
                            <p className="text-sm text-violet-100">
                                موجودی قابل استفاده
                            </p>
                            <p className="mt-2 text-4xl font-black tabular-nums">
                                {number(wallet.balance)}
                            </p>
                            <p className="mt-1 text-xs text-slate-300">
                                امتیاز
                            </p>
                        </div>
                    </div>
                </section>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        {
                            label: 'کل امتیاز کسب‌شده',
                            value: wallet.earned,
                            icon: <ArrowDownLeft className="size-5" />,
                        },
                        {
                            label: 'امتیاز مصرف‌شده',
                            value: wallet.spent,
                            icon: <ArrowUpLeft className="size-5" />,
                        },
                        {
                            label: 'نزدیک به انقضا',
                            value: wallet.expiring,
                            icon: <Clock3 className="size-5" />,
                        },
                        {
                            label: 'منقضی‌شده',
                            value: wallet.expired,
                            icon: <Clock3 className="size-5" />,
                        },
                        {
                            label: 'موجودی فعلی',
                            value: wallet.balance,
                            icon: <Wallet className="size-5" />,
                        },
                    ].map((item) => (
                        <Card key={item.label}>
                            <CardContent className="flex items-center gap-4 p-5">
                                <span className="rounded-2xl bg-primary/10 p-3 text-primary">
                                    {item.icon}
                                </span>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        {item.label}
                                    </p>
                                    <p className="mt-1 text-2xl font-black tabular-nums">
                                        {number(item.value)}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </section>
                {wallet.expiring > 0 && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm leading-6">
                        <Clock3 className="mt-0.5 size-5 shrink-0 text-amber-600" />
                        <p>
                            {number(wallet.expiring)} امتیاز در ۳۰ روز آینده
                            منقضی می‌شود. نزدیک‌ترین تاریخ انقضا:{' '}
                            {date(wallet.next_expiry)}
                        </p>
                    </div>
                )}
                <section className="space-y-4">
                    <div className="flex items-end justify-between gap-3">
                        <div>
                            <h2 className="text-xl font-black">
                                مأموریت‌های فعال
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                با انجام هر مأموریت، امتیاز آن به کیف شما اضافه
                                می‌شود.
                            </p>
                        </div>
                        <span className="rounded-full bg-muted px-3 py-1 text-xs">
                            {number(missions.length)} مأموریت
                        </span>
                    </div>
                    {missions.length ? (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {missions.map((mission) => (
                                <MissionCard
                                    key={mission.id}
                                    mission={mission}
                                />
                            ))}
                        </div>
                    ) : (
                        <Card>
                            <CardContent className="p-8 text-center text-sm text-muted-foreground">
                                در حال حاضر مأموریت فعالی برای شما وجود ندارد.
                            </CardContent>
                        </Card>
                    )}
                </section>
                <section className="space-y-4">
                    <div>
                        <h2 className="text-xl font-black">فروشگاه پاداش‌ها</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            امتیازهایت را برای دریافت دسترسی‌های ویژه خرج کن.
                        </p>
                    </div>
                    {rewards.length ? (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {rewards.map((reward) => (
                                <RewardCard
                                    key={reward.id}
                                    reward={reward}
                                    balance={wallet.balance}
                                />
                            ))}
                        </div>
                    ) : (
                        <Card>
                            <CardContent className="p-8 text-center text-sm text-muted-foreground">
                                هنوز پاداش فعالی منتشر نشده است.
                            </CardContent>
                        </Card>
                    )}
                </section>
                <section className="space-y-3">
                    <h2 className="text-xl font-black">
                        تاریخچه مأموریت‌های من
                    </h2>
                    <Card>
                        <CardContent className="space-y-3 p-5">
                            {missionHistory.length ? (
                                missionHistory.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex flex-wrap items-center justify-between gap-3 border-b pb-3 last:border-0"
                                    >
                                        <div>
                                            <p className="font-semibold">
                                                {item.title || 'مأموریت'}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {item.updated_at
                                                    ? date(item.updated_at)
                                                    : '—'}
                                                {item.review_note
                                                    ? ' · ' + item.review_note
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span className="text-sm font-bold text-amber-700">
                                                {number(item.points_reward)}{' '}
                                                امتیاز
                                            </span>
                                            <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                                {item.status === 'completed'
                                                    ? 'تکمیل‌شده'
                                                    : item.status ===
                                                        'submitted'
                                                      ? 'در انتظار بررسی'
                                                      : item.status ===
                                                          'rejected'
                                                        ? 'ردشده'
                                                        : item.status}
                                            </span>
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    هنوز سابقه‌ای برای مأموریت‌ها ثبت نشده است.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </section>
                <section className="grid gap-6 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Wallet className="size-5" />
                                تاریخچه امتیازها
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {ledger.length ? (
                                ledger.map((entry) => (
                                    <div
                                        key={entry.id}
                                        className="flex items-center justify-between gap-3 border-b pb-3 last:border-0"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium">
                                                {entry.reason ||
                                                    'تراکنش امتیاز'}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {date(entry.occurred_at)}
                                                {entry.expires_at
                                                    ? ' · انقضا ' +
                                                      date(entry.expires_at)
                                                    : ''}
                                            </p>
                                        </div>
                                        <span
                                            className={
                                                'shrink-0 font-bold tabular-nums ' +
                                                (entry.points_delta > 0
                                                    ? 'text-emerald-600'
                                                    : 'text-rose-600')
                                            }
                                        >
                                            {entry.points_delta > 0 ? '+' : ''}
                                            {number(entry.points_delta)}
                                        </span>
                                    </div>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    هنوز تراکنشی ثبت نشده است.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Award className="size-5" />
                                پاداش‌های دریافت‌شده
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {redemptions.length ? (
                                redemptions.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex items-center justify-between gap-3 border-b pb-3 last:border-0"
                                    >
                                        <div>
                                            <p className="text-sm font-semibold">
                                                {item.title || 'پاداش Lenya'}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {item.starts_at
                                                    ? date(item.starts_at)
                                                    : '—'}{' '}
                                                تا {date(item.ends_at)}
                                            </p>
                                        </div>
                                        <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                            {item.status === 'active'
                                                ? 'فعال'
                                                : item.status === 'expired'
                                                  ? 'منقضی'
                                                  : item.status}
                                        </span>
                                    </div>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    هنوز پاداشی دریافت نکرده‌ای.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </section>
            </main>
        </AppLayout>
    );
}
