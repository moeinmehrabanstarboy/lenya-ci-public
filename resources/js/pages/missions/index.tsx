import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    ArrowDownLeft,
    ArrowUpLeft,
    Award,
    Clock3,
    Gift,
    Sparkles,
    CheckCircle2,
    FileText,
    LoaderCircle,
    UploadCloud,
    X,
    Trophy,
    Wallet,
    Palette,
} from 'lucide-react';
import { useRef, useState } from 'react';

import { formatPersianDate } from '@/lib/persian-calendar';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Mission = {
    id: number;
    mission_type: 'manual' | 'event';
    title: string;
    description: string | null;
    requirements: {
        instructions?: string | null;
        campaign?: string | null;
        optional?: boolean;
        campaign_sort_order?: number;
        campaign_goal_points?: number;
        campaign_max_points?: number;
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
    grant_status: string | null;
    activated_at: string | null;
    can_activate: boolean;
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
const date = (value: string | null) => formatPersianDate(value, 'Asia/Tehran');

function MissionCard({ mission }: { mission: Mission }) {
    const [expanded, setExpanded] = useState(false);
    const [isDragging, setIsDragging] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);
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
    const formId = 'mission-form-' + mission.id;
    const textFieldId = 'mission-evidence-text-' + mission.id;
    const fileFieldId = 'mission-evidence-file-' + mission.id;
    const consentFieldId = 'mission-evidence-consent-' + mission.id;
    const hasEvidence =
        form.data.evidence_file !== null ||
        form.data.evidence_text.trim().length > 0;
    const requiresConsent = mission.evidence_required || hasEvidence;
    const submitDisabled =
        form.processing ||
        (mission.evidence_required && !hasEvidence) ||
        (requiresConsent && !form.data.evidence_consent);
    const selectedFile = form.data.evidence_file;
    const selectedFileSize = selectedFile
        ? selectedFile.size >= 1024 * 1024
            ? (selectedFile.size / (1024 * 1024)).toLocaleString('fa-IR', {
                  maximumFractionDigits: 1,
              }) + ' مگابایت'
            : Math.max(1, Math.round(selectedFile.size / 1024)).toLocaleString(
                  'fa-IR',
              ) + ' کیلوبایت'
        : '';

    const removeSelectedFile = () => {
        form.setData('evidence_file', null);
        if (fileInputRef.current) fileInputRef.current.value = '';
    };

    return (
        <Card
            disableAutoCollapse
            className={
                'w-full min-w-0 overflow-hidden border-border/70 transition-[border-color,box-shadow] duration-300 hover:shadow-md ' +
                (expanded ? 'border-primary/40 shadow-lg lg:col-span-2' : '')
            }
        >
            <CardContent className="p-5 sm:p-6">
                <div className="flex min-w-0 items-start justify-between gap-4">
                    <div className="flex min-w-0 items-start gap-3">
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                            <Trophy className="size-5" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <h3 className="font-bold">{mission.title}</h3>
                            <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                {mission.description ||
                                    'جزئیات این مأموریت توسط مدیر اعلام می‌شود.'}
                            </p>
                            {mission.requirements?.optional && (
                                <span className="mt-2 inline-flex rounded-full border px-2.5 py-1 text-[11px] font-medium text-muted-foreground">
                                    اختیاری
                                </span>
                            )}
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
                            aria-expanded={expanded}
                            aria-controls={formId}
                            onClick={() => setExpanded(!expanded)}
                        >
                            {expanded ? 'بستن فرم' : 'انجام مأموریت'}
                        </Button>
                    )}
                </div>
                {mission.review_note && (
                    <p className="mt-3 rounded-xl bg-rose-500/5 p-3 text-sm leading-6 text-rose-700">
                        {mission.review_note}
                    </p>
                )}
                {expanded && canSubmit && (
                    <form
                        id={formId}
                        className="mt-5 min-w-0 space-y-5 rounded-2xl border border-primary/15 bg-muted/20 p-4 sm:p-6"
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
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div className="flex items-center gap-2 text-sm font-bold">
                                    <CheckCircle2 className="size-5 text-primary" />
                                    ثبت نتیجه مأموریت
                                </div>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    اطلاعات انجام کار را وارد کنید و مدرک لازم را
                                    برای بررسی بفرستید.
                                </p>
                            </div>
                            <span className="rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">
                                +{number(mission.points_reward)} امتیاز پس از
                                تأیید
                            </span>
                        </div>

                        {mission.evidence_required && (
                            <div className="rounded-2xl border border-primary/20 bg-primary/5 p-4">
                                <p className="text-sm font-semibold">
                                    {mission.requirements?.evidence_title ||
                                        'مدرک موردنیاز مأموریت'}
                                </p>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    {mission.requirements?.evidence_hint ||
                                        'مدرکی ارسال کنید که انجام این مأموریت را به‌روشنی نشان دهد.'}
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
                            <section className="min-w-0 space-y-2">
                                <div className="flex flex-wrap items-end justify-between gap-2">
                                    <label
                                        htmlFor={textFieldId}
                                        className="text-sm font-semibold"
                                    >
                                        توضیحات انجام مأموریت
                                        {mission.evidence_required &&
                                        !acceptsFile
                                            ? ' (الزامی)'
                                            : ' (اختیاری)'}
                                    </label>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        {number(form.data.evidence_text.length)}{' '}
                                        / ۵۰۰۰
                                    </span>
                                </div>
                                <textarea
                                    id={textFieldId}
                                    className="min-h-36 w-full resize-y rounded-2xl border border-input bg-background px-4 py-3 text-sm leading-7 shadow-sm transition-[border-color,box-shadow] outline-none placeholder:text-muted-foreground/70 focus-visible:border-primary focus-visible:ring-4 focus-visible:ring-primary/10"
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
                                    placeholder="شرح دهید چه کاری انجام دادید، چه مراحلی طی شد و نتیجه چه بود…"
                                    aria-describedby={
                                        form.errors.evidence_text
                                            ? textFieldId + '-error'
                                            : undefined
                                    }
                                />
                                {form.errors.evidence_text && (
                                    <p
                                        id={textFieldId + '-error'}
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.evidence_text}
                                    </p>
                                )}
                            </section>
                        )}

                        {acceptsFile && (
                            <section className="space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm font-semibold">
                                        بارگذاری مدرک
                                        {mission.evidence_required &&
                                        !acceptsText
                                            ? ' (الزامی)'
                                            : ' (اختیاری)'}
                                    </p>
                                    <span className="text-xs text-muted-foreground">
                                        تصویر، ویدئو یا PDF
                                    </span>
                                </div>
                                <input
                                    ref={fileInputRef}
                                    id={fileFieldId}
                                    type="file"
                                    accept={fileAccept}
                                    className="sr-only"
                                    tabIndex={-1}
                                    onChange={(event) =>
                                        form.setData(
                                            'evidence_file',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                    aria-label="انتخاب فایل مدرک"
                                />
                                {selectedFile ? (
                                    <div className="flex min-w-0 flex-wrap items-center gap-3 rounded-2xl border border-primary/25 bg-primary/5 p-4">
                                        <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            <FileText className="size-6" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-semibold">
                                                {selectedFile.name}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {selectedFileSize}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={removeSelectedFile}
                                            className="flex size-10 shrink-0 items-center justify-center rounded-xl text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            aria-label="حذف فایل انتخاب‌شده"
                                        >
                                            <X className="size-4" />
                                        </button>
                                    </div>
                                ) : (
                                    <div
                                        onDragOver={(event) => {
                                            event.preventDefault();
                                            setIsDragging(true);
                                        }}
                                        onDragLeave={() => setIsDragging(false)}
                                        onDrop={(event) => {
                                            event.preventDefault();
                                            setIsDragging(false);
                                            const file =
                                                event.dataTransfer.files?.[0];
                                            if (file)
                                                form.setData(
                                                    'evidence_file',
                                                    file,
                                                );
                                        }}
                                        className={
                                            'rounded-2xl border-2 border-dashed p-4 transition-colors sm:p-6 ' +
                                            (isDragging
                                                ? 'border-primary bg-primary/10'
                                                : 'border-border bg-background/70 hover:border-primary/50 hover:bg-primary/[0.03]')
                                        }
                                    >
                                        <button
                                            type="button"
                                            onClick={() =>
                                                fileInputRef.current?.click()
                                            }
                                            className="flex min-h-32 w-full flex-col items-center justify-center gap-3 rounded-xl text-center outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-4"
                                        >
                                            <span className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                                <UploadCloud className="size-7" />
                                            </span>
                                            <span className="text-sm font-semibold">
                                                برای انتخاب فایل کلیک کنید یا آن
                                                را اینجا رها کنید
                                            </span>
                                            <span className="text-xs leading-6 text-muted-foreground">
                                                {evidenceTypes
                                                    .filter(
                                                        (type) =>
                                                            type !== 'text',
                                                    )
                                                    .map(
                                                        (type) =>
                                                            evidenceTypeLabels[
                                                                type
                                                            ] || type,
                                                    )
                                                    .join('، ')}
                                                {' · '}
                                                تصویر و PDF تا ۵ مگابایت، ویدئو
                                                تا ۲۰ مگابایت
                                            </span>
                                        </button>
                                    </div>
                                )}
                                {form.errors.evidence_file && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.evidence_file}
                                    </p>
                                )}
                                <p className="text-xs leading-6 text-muted-foreground">
                                    اطلاعات محرمانه مثل رمز عبور یا کدهای
                                    یک‌بارمصرف را در فایل قرار ندهید.
                                </p>
                            </section>
                        )}

                        {mission.evidence_required && (
                            <p className="rounded-xl bg-muted/60 p-3 text-xs leading-6 text-muted-foreground">
                                مدرک ارسالی فقط برای بررسی همین مأموریت در فضای
                                خصوصی نگهداری می‌شود و پس از{' '}
                                {number(mission.evidence_retention_days)} روز از
                                زمان بررسی، طبق سیاست نگهداری حذف خواهد شد.
                            </p>
                        )}

                        {requiresConsent && (
                            <label
                                htmlFor={consentFieldId}
                                className="flex cursor-pointer items-start gap-3 rounded-xl border border-border/70 bg-background/70 p-3 text-xs leading-6 text-muted-foreground transition-colors hover:border-primary/30"
                            >
                                <input
                                    id={consentFieldId}
                                    type="checkbox"
                                    required
                                    className="mt-1 size-4 shrink-0 accent-primary"
                                    checked={form.data.evidence_consent}
                                    onChange={(event) =>
                                        form.setData(
                                            'evidence_consent',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    با نگهداری امن توضیح یا فایل ارسالی برای
                                    بررسی این مأموریت و حذف آن طبق دوره اعلام‌شده
                                    موافقم.
                                </span>
                            </label>
                        )}

                        {Object.entries(form.errors)
                            .filter(
                                ([key]) =>
                                    ![
                                        'evidence_text',
                                        'evidence_file',
                                    ].includes(key),
                            )
                            .map(([key, error]) => (
                                <p
                                    key={key}
                                    className="text-sm text-destructive"
                                >
                                    {error}
                                </p>
                            ))}

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/70 pt-4">
                            <p className="text-xs text-muted-foreground">
                                {mission.evidence_required
                                    ? 'برای ارسال، توضیح یا فایل مدرک و تأیید سیاست نگهداری لازم است.'
                                    : 'ثبت توضیح یا فایل اختیاری است.'}
                            </p>
                            <Button
                                type="submit"
                                className="min-w-40"
                                disabled={submitDisabled}
                            >
                                {form.processing ? (
                                    <>
                                        <LoaderCircle className="size-4 animate-spin" />
                                        در حال ارسال…
                                    </>
                                ) : (
                                    <>
                                        <CheckCircle2 className="size-4" />
                                        ارسال برای بررسی
                                    </>
                                )}
                            </Button>
                        </div>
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
                        با تأیید، امتیاز از موجودی شما کسر می‌شود. دسترسی ممکن
                        است اکنون فعال، برای پایان دوره فعلی زمان‌بندی یا به‌صورت
                        اعتبار ذخیره شود.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

function RedemptionRow({ item }: { item: Redemption }) {
    const activation = useForm({});
    const statusLabel =
        item.status === 'active'
            ? 'فعال'
            : item.status === 'scheduled'
              ? 'زمان‌بندی‌شده'
              : item.status === 'voucher'
                ? 'اعتبار ذخیره‌شده'
                : item.status === 'expired'
                  ? 'منقضی'
                  : item.status;

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-b pb-3 last:border-0">
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold">
                    {item.title || 'پاداش Lenya'}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">
                    {item.status === 'voucher'
                        ? 'این اعتبار محفوظ است و هنوز روی پلن شخصی اعمال نشده است.'
                        : item.status === 'scheduled'
                          ? 'شروع پس از پایان دوره فعلی پلن شخصی'
                          : item.activated_at
                            ? 'فعال‌شده در ' + date(item.activated_at)
                            : item.starts_at
                              ? date(item.starts_at) +
                                ' تا ' +
                                date(item.ends_at)
                              : '—'}
                </p>
            </div>
            <div className="flex shrink-0 items-center gap-2">
                <span className="rounded-full bg-muted px-3 py-1 text-xs">
                    {statusLabel}
                </span>
                {item.can_activate && (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={activation.processing}
                        onClick={() =>
                            activation.post(
                                '/rewards/redemptions/' + item.id + '/activate',
                                {
                                    preserveScroll: true,
                                },
                            )
                        }
                    >
                        {activation.processing ? 'در حال فعال‌سازی' : 'فعال‌سازی'}
                    </Button>
                )}
            </div>
        </div>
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
    const campaignMissions = missions.filter(
        (mission) => mission.requirements?.campaign === 'start-30d-route-v1',
    );
    const campaignEarned = campaignMissions
        .filter((mission) => mission.status === 'completed')
        .reduce((total, mission) => total + mission.points_reward, 0);
    const campaignGoal =
        campaignMissions[0]?.requirements?.campaign_goal_points || 1000;
    const campaignMaximum =
        campaignMissions[0]?.requirements?.campaign_max_points || 1300;
    const campaignProgress = Math.min(
        100,
        Math.round((campaignEarned / campaignGoal) * 100),
    );

    return (
        <>
            <Head title="مأموریت‌ها و پاداش‌ها" />
            <main
                className="mx-auto w-full max-w-7xl space-y-8 p-4 sm:p-6 lg:p-8"
                dir="rtl"
            >
                <PageContextHeader
                    title={<>هر قدم، یک امتیاز تازه.</>}
                    description={
                        <>
                            مأموریت‌های این صفحه امتیاز قابل‌خرج می‌دهند؛ آن‌ها را
                            برای خرید پوسته یا دریافت اشتراک جایزه‌ای استفاده کن.
                            XP دستیار در Lenya Club جداگانه پیش می‌رود.
                        </>
                    }
                >
                    <div className="relative overflow-hidden rounded-[2rem] bg-gradient-to-br from-slate-950 via-indigo-950 to-violet-950 p-6 text-white shadow-xl sm:p-9">
                        <div className="pointer-events-none absolute -top-20 -left-12 size-64 rounded-full bg-violet-500/20 blur-3xl" />
                        <div className="relative flex flex-col justify-between gap-8 lg:flex-row lg:items-end">
                            <div className="max-w-2xl">
                                <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs text-violet-100">
                                    <Sparkles className="size-3.5" />
                                    باشگاه امتیاز لنیا
                                </span>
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
                    </div>
                </PageContextHeader>
                <section className="flex flex-col gap-4 rounded-2xl border border-primary/20 bg-primary/5 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                    <div className="min-w-0">
                        <h2 className="font-bold">
                            امتیازهایت را به پوسته تبدیل کن
                        </h2>
                        <p className="mt-1 text-sm leading-6 text-muted-foreground">
                            قیمت پوسته‌های شخصی را ببین و گزینهٔ دلخواهت را با
                            موجودی امتیاز قابل‌خرج آزاد کن.
                        </p>
                    </div>
                    <Link
                        href="/settings/appearance"
                        className="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:brightness-105 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <Palette className="size-4" aria-hidden="true" />
                        مشاهده فروشگاه پوسته‌ها
                    </Link>
                </section>
                {campaignMissions.length > 0 && (
                    <section
                        aria-labelledby="start-30d-campaign-title"
                        className="overflow-hidden rounded-[2rem] border border-primary/20 bg-gradient-to-br from-primary/10 via-card to-card p-5 shadow-sm sm:p-7"
                    >
                        <div className="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                            <div className="max-w-2xl">
                                <p className="text-xs font-bold text-primary">
                                    مسیر ویژه Lenya Club
                                </p>
                                <h2
                                    id="start-30d-campaign-title"
                                    className="mt-2 text-xl font-black sm:text-2xl"
                                >
                                    دریافت ۳۰ روز پلن Start
                                </h2>
                                <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                    با تکمیل مأموریت‌های واقعی به ۱۰۰۰ امتیاز
                                    برس. این مسیر ضرب‌الاجل یا ورود روزانه اجباری
                                    ندارد؛ امتیازهای کسب‌شده طبق سیاست عمومی
                                    انقضای امتیاز اعتبار دارند و تاریخ هر امتیاز
                                    در کیف امتیاز دیده می‌شود.
                                </p>
                            </div>
                            <div className="shrink-0 rounded-2xl border bg-background/75 px-5 py-4 text-right">
                                <p className="text-xs text-muted-foreground">
                                    امتیاز مسیر
                                </p>
                                <p className="mt-1 text-2xl font-black tabular-nums">
                                    {number(campaignEarned)}
                                    <span className="mx-1 text-sm font-semibold text-muted-foreground">
                                        / {number(campaignGoal)}
                                    </span>
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    حداکثر قابل کسب: {number(campaignMaximum)}
                                </p>
                            </div>
                        </div>
                        <div
                            className="mt-5 h-3 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-label="پیشرفت مسیر ۳۰ روز پلن Start"
                            aria-valuemin={0}
                            aria-valuemax={campaignGoal}
                            aria-valuenow={Math.min(
                                campaignEarned,
                                campaignGoal,
                            )}
                        >
                            <div
                                className="h-full rounded-full bg-primary transition-[width] duration-700 motion-reduce:transition-none"
                                style={{ width: campaignProgress + '%' }}
                            />
                        </div>
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                {number(
                                    Math.max(0, campaignGoal - campaignEarned),
                                )}{' '}
                                امتیاز تا هدف اصلی
                            </span>
                            <span>
                                مأموریت‌های اختیاری را می‌توانی در صورت نداشتن
                                دسترسی رد کنی.
                            </span>
                        </div>
                    </section>
                )}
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
                                    <RedemptionRow key={item.id} item={item} />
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
        </>
    );
}
