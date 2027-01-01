import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { useEffect, useState } from 'react';
import {
    BadgeCheck,
    ChevronDown,
    ClipboardList,
    Gift,
    Plus,
    ShieldCheck,
    Users,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Mission = {
    id: number;
    mission_type: 'manual' | 'event';
    title: string;
    code: string;
    status: string;
    description: string | null;
    requirements: {
        instructions?: string | null;
        evidence_title?: string | null;
        evidence_hint?: string | null;
        evidence_types?: string[];
    } | null;
    category: string;
    points_reward: number;
    xp_reward: number;
    recurrence: string;
    cooldown_hours: number;
    per_user_limit: number;
    max_completions: number | null;
    points_expire_days: number | null;
    evidence_required: boolean;
    evidence_retention_days: number;
    progress_count: number;
    submitted_count: number;
    starts_at_local: string | null;
    ends_at_local: string | null;
};
type Reward = {
    id: number;
    title: string;
    description: string | null;
    status: string;
    points_cost: number;
    duration_days: number;
    max_per_user: number;
    max_total_redemptions: number | null;
    redemptions_count: number;
    target_plan_id: number | null;
    target_plan: { id: number; name: string; code: string } | null;
    starts_at_local: string | null;
    ends_at_local: string | null;
};
type Submission = {
    id: number;
    status: string;
    evidence_path: string | null;
    evidence_original_name: string | null;
    evidence_mime_type: string | null;
    evidence_size_bytes: number | null;
    evidence_text: string | null;
    submitted_at: string | null;
    user: { id: number; name: string; email: string };
    mission: {
        id: number;
        title: string;
        points_reward: number;
        evidence_required: boolean;
        requirements: Mission['requirements'];
    };
};
type Plan = { id: number; name: string; code: string; level: number };
type Props = {
    eventKeys: string[];
    missions: {
        data: Mission[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    rewards: Reward[];
    submissions: {
        data: Submission[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    plans: Plan[];
    filters: { submission_search?: string | null };
    stats: {
        missions: number;
        active_missions: number;
        pending_reviews: number;
        rewards: number;
    };
};

const EVIDENCE_TYPE_OPTIONS = [
    { value: 'image', label: 'تصویر یا اسکرین‌شات' },
    { value: 'video', label: 'ویدئو' },
    { value: 'document', label: 'سند PDF' },
    { value: 'text', label: 'توضیح متنی' },
] as const;

function EvidenceTypePicker({
    value,
    onChange,
}: {
    value: string[];
    onChange: (value: string[]) => void;
}) {
    return (
        <div className="flex flex-wrap gap-3">
            {EVIDENCE_TYPE_OPTIONS.map((option) => (
                <label
                    key={option.value}
                    className="flex items-center gap-2 text-sm"
                >
                    <input
                        type="checkbox"
                        checked={value.includes(option.value)}
                        onChange={(event) =>
                            onChange(
                                event.target.checked
                                    ? [...value, option.value]
                                    : value.filter(
                                          (item) => item !== option.value,
                                      ),
                            )
                        }
                    />
                    {option.label}
                </label>
            ))}
        </div>
    );
}

function ReviewCard({ item }: { item: Submission }) {
    const form = useForm({ decision: 'approve', reason: '' });
    const submittedAt = item.submitted_at
        ? formatPersianDateTime(item.submitted_at)
        : null;

    return (
        <details className="group rounded-2xl border bg-card p-4">
            <summary className="flex cursor-pointer list-none items-center gap-3">
                <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="truncate font-bold">
                            {item.mission.title}
                        </span>
                        <span className="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary">
                            +
                            {item.mission.points_reward.toLocaleString('fa-IR')}{' '}
                            امتیاز
                        </span>
                    </span>
                    <span className="mt-1 block truncate text-xs text-muted-foreground">
                        {item.user.name} · {item.user.email}
                        {submittedAt ? ' · ارسال ' + submittedAt : ''}
                    </span>
                </span>
                <span className="flex shrink-0 items-center gap-2 rounded-full bg-muted px-3 py-1.5 text-xs font-semibold text-muted-foreground group-open:bg-primary/10 group-open:text-primary">
                    مشاهده و بررسی
                    <ChevronDown className="size-4 transition-transform group-open:rotate-180" />
                </span>
            </summary>
            <div className="mt-4 space-y-4 border-t pt-4">
                <div className="space-y-2">
                    {item.mission.evidence_required && (
                        <p className="text-sm font-semibold">
                            مدرک درخواستی:{' '}
                            {item.mission.requirements?.evidence_title ||
                                'مدرک انجام مأموریت'}
                        </p>
                    )}
                    {item.evidence_text && (
                        <div className="rounded-xl bg-muted/40 p-3 text-sm leading-7 whitespace-pre-wrap">
                            {item.evidence_text}
                        </div>
                    )}
                    {item.evidence_original_name && (
                        <p className="text-xs text-muted-foreground">
                            {item.evidence_original_name}
                            {item.evidence_mime_type
                                ? ' · ' + item.evidence_mime_type
                                : ''}
                            {item.evidence_size_bytes
                                ? ' · ' +
                                  Math.max(
                                      1,
                                      Math.ceil(
                                          item.evidence_size_bytes / 1024,
                                      ),
                                  ).toLocaleString('fa-IR') +
                                  ' کیلوبایت'
                                : ''}
                        </p>
                    )}
                    {item.mission.requirements?.evidence_hint && (
                        <p className="text-xs leading-6 text-muted-foreground">
                            انتظار ادمین:{' '}
                            {item.mission.requirements.evidence_hint}
                        </p>
                    )}
                    {item.evidence_path &&
                        item.evidence_mime_type?.startsWith('image/') && (
                            <a
                                className="block max-w-sm overflow-hidden rounded-xl border"
                                href={
                                    '/admin/growth/missions/submissions/' +
                                    item.id +
                                    '/evidence?inline=1'
                                }
                                target="_blank"
                                rel="noreferrer"
                            >
                                <img
                                    src={
                                        '/admin/growth/missions/submissions/' +
                                        item.id +
                                        '/evidence?inline=1'
                                    }
                                    alt={
                                        item.mission.requirements
                                            ?.evidence_title ||
                                        'مدرک تصویری مأموریت'
                                    }
                                    className="max-h-64 w-full object-contain"
                                    loading="lazy"
                                />
                            </a>
                        )}
                    {item.evidence_path &&
                        item.evidence_mime_type?.startsWith('video/') && (
                            <video
                                className="max-h-72 w-full max-w-xl rounded-xl border bg-black"
                                controls
                                preload="metadata"
                            >
                                <source
                                    src={
                                        '/admin/growth/missions/submissions/' +
                                        item.id +
                                        '/evidence?inline=1'
                                    }
                                    type={item.evidence_mime_type}
                                />
                                پخش ویدئو در این مرورگر پشتیبانی نمی‌شود.
                            </video>
                        )}
                    {item.evidence_path && (
                        <Link
                            className="inline-block text-sm font-semibold text-primary underline"
                            href={
                                '/admin/growth/missions/submissions/' +
                                item.id +
                                '/evidence'
                            }
                        >
                            {item.evidence_mime_type?.startsWith('image/') ||
                            item.evidence_mime_type?.startsWith('video/')
                                ? 'دریافت فایل اصلی مدرک'
                                : 'دانلود مدرک خصوصی'}
                        </Link>
                    )}
                </div>
                <form
                    className="flex flex-col gap-3 rounded-xl bg-muted/30 p-3 sm:flex-row"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.patch(
                            '/admin/growth/missions/submissions/' +
                                item.id +
                                '/review',
                        );
                    }}
                >
                    <select
                        className="h-11 rounded-xl border bg-background px-3 text-sm"
                        value={form.data.decision}
                        onChange={(event) =>
                            form.setData('decision', event.target.value)
                        }
                    >
                        <option value="approve">تأیید و واریز امتیاز</option>
                        <option value="reject">رد درخواست</option>
                    </select>
                    <input
                        className="h-11 min-w-0 flex-1 rounded-xl border bg-background px-3 text-sm"
                        placeholder="علت رد (در صورت رد الزامی)"
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                    <Button size="sm" disabled={form.processing}>
                        ثبت بررسی
                    </Button>
                </form>
                {Object.values(form.errors).map((error) => (
                    <p key={error} className="text-xs text-destructive">
                        {error}
                    </p>
                ))}
            </div>
        </details>
    );
}

function MissionRow({ item }: { item: Mission }) {
    const form = useForm({
        title: item.title,
        description: item.description || '',
        instructions: item.requirements?.instructions || '',
        evidence_title:
            item.requirements?.evidence_title || 'مدرک انجام مأموریت',
        evidence_hint: item.requirements?.evidence_hint || '',
        evidence_types: item.requirements?.evidence_types || [
            'image',
            'video',
            'document',
            'text',
        ],
        category: item.category,
        points_reward: String(item.points_reward),
        xp_reward: String(item.xp_reward),
        recurrence: item.recurrence,
        cooldown_hours: String(item.cooldown_hours),
        per_user_limit: String(item.per_user_limit),
        max_completions:
            item.max_completions === null ? '' : String(item.max_completions),
        points_expire_days:
            item.points_expire_days === null
                ? ''
                : String(item.points_expire_days),
        evidence_required: item.evidence_required,
        evidence_retention_days: String(item.evidence_retention_days),
        starts_at: item.starts_at_local || '',
        ends_at: item.ends_at_local || '',
    });

    return (
        <div className="border-b p-4 last:border-0">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="font-semibold">{item.title}</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {item.code} · {item.progress_count} مشارکت ·{' '}
                        {item.submitted_count} در انتظار · {item.points_reward}{' '}
                        امتیاز قابل‌خرج · {item.xp_reward} XP قابل‌خرج · {item.xp_reward} XP
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <span className="rounded-full bg-muted px-3 py-1 text-xs">
                        {item.status}
                    </span>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.patch(
                                '/admin/growth/missions/' + item.id + '/status',
                                {
                                    status:
                                        item.status === 'active'
                                            ? 'paused'
                                            : 'active',
                                },
                            )
                        }
                    >
                        {item.status === 'active' ? 'توقف' : 'فعال‌سازی'}
                    </Button>
                </div>
            </div>
            <details className="mt-3">
                <summary className="cursor-pointer text-sm font-semibold text-primary">
                    ویرایش تنظیمات مأموریت
                </summary>
                <form
                    className="mt-3 grid gap-3 rounded-xl bg-muted/30 p-4 sm:grid-cols-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.patch('/admin/growth/missions/' + item.id);
                    }}
                >
                    <label className="space-y-1 text-sm">
                        <span>عنوان</span>
                        <input
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>امتیاز قابل‌خرج</span>
                        <input
                            type="number"
                            min="0"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.points_reward}
                            onChange={(e) =>
                                form.setData('points_reward', e.target.value)
                            }
                        />
                        <small className="text-muted-foreground">
                            این امتیاز وارد کیف مشترک مأموریت‌ها و پاداش‌های کاربر
                            می‌شود.
                        </small>
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>XP دستیار و پیشرفت (مستقل از امتیاز)</span>
                        <input
                            type="number"
                            min="0"
                            max="1000000"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.xp_reward}
                            onChange={(e) =>
                                form.setData('xp_reward', e.target.value)
                            }
                        />
                        <small className="text-muted-foreground">
                            صفر یعنی این مأموریت XP ندارد؛ برای مأموریت امتیازی
                            فقط همین فیلد را صفر بگذارید.
                        </small>
                    </label>
                    <label className="space-y-1 text-sm sm:col-span-2">
                        <span>توضیحات</span>
                        <textarea
                            className="min-h-16 w-full rounded-lg border bg-background p-3"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm sm:col-span-2">
                        <span>راهنمای انجام مأموریت برای کاربر</span>
                        <textarea
                            className="min-h-24 w-full rounded-lg border bg-background p-3"
                            placeholder="هر مرحله را در یک خط بنویسید؛ کاربر دقیقاً بداند از کجا شروع کند و چه کاری انجام دهد."
                            value={form.data.instructions}
                            onChange={(e) =>
                                form.setData('instructions', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>دسته</span>
                        <input
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.category}
                            onChange={(e) =>
                                form.setData('category', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>تکرار</span>
                        <select
                            disabled={item.mission_type === 'event'}
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.recurrence}
                            onChange={(e) => {
                                form.setData('recurrence', e.target.value);
                                form.setData(
                                    'per_user_limit',
                                    e.target.value === 'once' ? '1' : '0',
                                );
                            }}
                        >
                            <option value="once">یک‌بار</option>
                            <option value="daily">روزانه</option>
                            <option value="weekly">هفتگی</option>
                            <option value="monthly">ماهانه</option>
                        </select>
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>سقف هر کاربر</span>
                        <input
                            type="number"
                            min="0"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.per_user_limit}
                            onChange={(e) =>
                                form.setData('per_user_limit', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>سقف کلی</span>
                        <input
                            type="number"
                            min="1"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.max_completions}
                            onChange={(e) =>
                                form.setData('max_completions', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>فاصله تکرار (ساعت)</span>
                        <input
                            type="number"
                            min="0"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.cooldown_hours}
                            onChange={(e) =>
                                form.setData('cooldown_hours', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>اعتبار امتیاز (روز)</span>
                        <input
                            type="number"
                            min="1"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.points_expire_days}
                            onChange={(e) =>
                                form.setData(
                                    'points_expire_days',
                                    e.target.value,
                                )
                            }
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.evidence_required}
                            onChange={(e) =>
                                form.setData(
                                    'evidence_required',
                                    e.target.checked,
                                )
                            }
                        />
                        مدرک الزامی است
                    </label>
                    <p className="text-xs leading-6 text-muted-foreground">
                        با فعال‌کردن این گزینه، کاربر باید دست‌کم یکی از روش‌های
                        اثباتی انتخاب‌شده را ارائه کند؛ درخواست بدون مدرک یا
                        توضیح پذیرفته نمی‌شود.
                    </p>
                    {item.mission_type === 'manual' && (
                        <>
                            <label className="space-y-1 text-sm">
                                <span>عنوان مدرک درخواستی</span>
                                <input
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.evidence_title}
                                    onChange={(e) =>
                                        form.setData(
                                            'evidence_title',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>راهنمای ارسال مدرک</span>
                                <input
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.evidence_hint}
                                    onChange={(e) =>
                                        form.setData(
                                            'evidence_hint',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="مثلاً تصویر باید پیام موفقیت را نشان دهد."
                                />
                            </label>
                            <div className="space-y-2 sm:col-span-2">
                                <p className="text-sm font-medium">
                                    روش‌های قابل قبول برای اثبات انجام
                                </p>
                                <EvidenceTypePicker
                                    value={form.data.evidence_types}
                                    onChange={(value) =>
                                        form.setData('evidence_types', value)
                                    }
                                />
                            </div>
                        </>
                    )}
                    <details className="rounded-xl border bg-background/70 p-3 sm:col-span-2">
                        <summary className="cursor-pointer text-sm font-semibold select-none">
                            زمان‌بندی و ظرفیت مأموریت
                            <span className="mr-2 text-xs font-normal text-muted-foreground">
                                تاریخ شروع و پایان انتشار
                            </span>
                        </summary>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">
                            <label className="space-y-1 text-sm">
                                <span>شروع انتشار</span>
                                <Input
                                    type="datetime-local"
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.starts_at}
                                    onChange={(e) =>
                                        form.setData(
                                            'starts_at',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>پایان انتشار</span>
                                <Input
                                    type="datetime-local"
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.ends_at}
                                    onChange={(e) =>
                                        form.setData('ends_at', e.target.value)
                                    }
                                />
                            </label>
                        </div>
                    </details>
                    <label className="space-y-1 text-sm">
                        <span>مدت نگهداری مدرک (روز)</span>
                        <input
                            type="number"
                            min="1"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.evidence_retention_days}
                            onChange={(e) =>
                                form.setData(
                                    'evidence_retention_days',
                                    e.target.value,
                                )
                            }
                        />
                    </label>
                    <div className="sm:col-span-2">
                        <Button size="sm" disabled={form.processing}>
                            ذخیره تغییرات
                        </Button>
                    </div>
                    {Object.entries(form.errors).map(([key, error]) => (
                        <p
                            key={key}
                            className="text-xs text-destructive sm:col-span-2"
                        >
                            {error}
                        </p>
                    ))}
                </form>
            </details>
        </div>
    );
}

function RewardRow({ item, plans }: { item: Reward; plans: Plan[] }) {
    const form = useForm({
        title: item.title,
        description: item.description || '',
        target_plan_id: String(item.target_plan_id || ''),
        points_cost: String(item.points_cost),
        duration_days: String(item.duration_days),
        max_total_redemptions:
            item.max_total_redemptions === null
                ? ''
                : String(item.max_total_redemptions),
        max_per_user: String(item.max_per_user),
        starts_at: item.starts_at_local || '',
        ends_at: item.ends_at_local || '',
    });

    return (
        <div className="border-b p-4 last:border-0">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="font-semibold">{item.title}</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {item.points_cost} امتیاز · {item.duration_days} روز ·{' '}
                        {item.redemptions_count} دریافت ·{' '}
                        {item.target_plan?.name || 'بدون پلن'}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <span className="rounded-full bg-muted px-3 py-1 text-xs">
                        {item.status}
                    </span>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.patch(
                                '/admin/growth/rewards/' + item.id + '/status',
                                {
                                    status:
                                        item.status === 'active'
                                            ? 'paused'
                                            : 'active',
                                },
                            )
                        }
                    >
                        {item.status === 'active' ? 'توقف' : 'فعال‌سازی'}
                    </Button>
                </div>
            </div>
            <details className="mt-3">
                <summary className="cursor-pointer text-sm font-semibold text-primary">
                    ویرایش پاداش
                </summary>
                <form
                    className="mt-3 grid gap-3 rounded-xl bg-muted/30 p-4 sm:grid-cols-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.patch('/admin/growth/rewards/' + item.id);
                    }}
                >
                    <label className="space-y-1 text-sm sm:col-span-2">
                        <span>عنوان</span>
                        <input
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm sm:col-span-2">
                        <span>توضیحات</span>
                        <textarea
                            className="min-h-16 w-full rounded-lg border bg-background p-3"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm sm:col-span-2">
                        <span>پلن هدف</span>
                        <select
                            required
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.target_plan_id}
                            onChange={(e) =>
                                form.setData('target_plan_id', e.target.value)
                            }
                        >
                            <option value="">انتخاب پلن هدف</option>
                            {plans.map((plan) => (
                                <option key={plan.id} value={plan.id}>
                                    {plan.name} · سطح{' '}
                                    {plan.level.toLocaleString('fa-IR')}
                                </option>
                            ))}
                        </select>
                        <span className="block text-xs leading-6 text-muted-foreground">
                            پلن هدف سطح امکاناتی است که کاربر پس از پرداخت
                            امتیاز، برای مدت تعیین‌شده روی فضای شخصی خود دریافت
                            می‌کند. فقط پلن‌های فعال دارای قابلیت در این فهرست
                            هستند و سطح پلن انتخاب‌شده باید از اشتراک پایه کاربر
                            بالاتر باشد.
                        </span>
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>هزینه امتیاز</span>
                        <input
                            type="number"
                            min="1"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.points_cost}
                            onChange={(e) =>
                                form.setData('points_cost', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>مدت اعتبار (روز)</span>
                        <input
                            type="number"
                            min="1"
                            max="365"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.duration_days}
                            onChange={(e) =>
                                form.setData('duration_days', e.target.value)
                            }
                        />
                    </label>
                    <details className="rounded-xl border bg-background/70 p-3 sm:col-span-2">
                        <summary className="cursor-pointer text-sm font-semibold select-none">
                            زمان‌بندی و ظرفیت پاداش
                            <span className="mr-2 text-xs font-normal text-muted-foreground">
                                تنظیمات اختیاری و پیشرفته
                            </span>
                        </summary>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">
                            <label className="space-y-1 text-sm">
                                <span>ظرفیت کلی</span>
                                <input
                                    type="number"
                                    min="1"
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.max_total_redemptions}
                                    onChange={(e) =>
                                        form.setData(
                                            'max_total_redemptions',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>شروع ارائه</span>
                                <Input
                                    type="datetime-local"
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.starts_at}
                                    onChange={(e) =>
                                        form.setData(
                                            'starts_at',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>پایان ارائه</span>
                                <Input
                                    type="datetime-local"
                                    className="h-11 w-full rounded-lg border bg-background px-3"
                                    value={form.data.ends_at}
                                    onChange={(e) =>
                                        form.setData('ends_at', e.target.value)
                                    }
                                />
                            </label>
                        </div>
                    </details>
                    <label className="space-y-1 text-sm">
                        <span>سقف هر کاربر (۰ = نامحدود)</span>
                        <input
                            type="number"
                            min="0"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.max_per_user}
                            onChange={(e) =>
                                form.setData('max_per_user', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>ظرفیت کلی</span>
                        <input
                            type="number"
                            min="1"
                            className="h-11 w-full rounded-lg border bg-background px-3"
                            value={form.data.max_total_redemptions}
                            onChange={(e) =>
                                form.setData(
                                    'max_total_redemptions',
                                    e.target.value,
                                )
                            }
                        />
                    </label>
                    <div className="sm:col-span-2">
                        <Button size="sm" disabled={form.processing}>
                            ذخیره پاداش
                        </Button>
                    </div>
                    {Object.entries(form.errors).map(([key, error]) => (
                        <p
                            key={key}
                            className="text-xs text-destructive sm:col-span-2"
                        >
                            {error}
                        </p>
                    ))}
                </form>
            </details>
        </div>
    );
}

export default function MissionsAdminIndex({
    missions,
    rewards,
    submissions,
    plans,
    stats,
    eventKeys,
    filters,
}: Props) {
    const [submissionSearch, setSubmissionSearch] = useState(
        filters.submission_search || '',
    );
    useEffect(() => {
        setSubmissionSearch(filters.submission_search || '');
    }, [filters.submission_search]);

    const mission = useForm({
        title: '',
        description: '',
        instructions: '',
        evidence_title: 'مدرک انجام مأموریت',
        evidence_hint: '',
        evidence_types: ['image', 'video', 'document', 'text'],
        category: 'general',
        mission_type: 'manual',
        verification_method: 'manual',
        event_key: '',
        points_reward: '100',
        xp_reward: '0',
        recurrence: 'once',
        cooldown_hours: '0',
        per_user_limit: '1',
        max_completions: '',
        points_expire_days: '365',
        evidence_required: false,
        evidence_retention_days: '30',
        starts_at: '',
        ends_at: '',
        target_user_ids: [] as number[],
        status: 'draft',
    });
    const reward = useForm({
        title: '',
        description: '',
        target_plan_id: '',
        points_cost: '1000',
        duration_days: '30',
        max_total_redemptions: '',
        max_per_user: '1',
        starts_at: '',
        ends_at: '',
        status: 'draft',
    });

    return (
        <>
            <Head title="مدیریت مأموریت‌ها و پاداش‌ها" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-7 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>مأموریت‌ها و پاداش‌ها</>}
                    description={
                        <>
                            تعریف مأموریت، بررسی درخواست‌ها و تبدیل امتیاز به
                            دسترسی واقعی.
                        </>
                    }
                    eyebrow={<>مدیریت پلتفرم لنیا</>}
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link href="/admin/growth/missions/users">
                                    <Users className="ml-2 size-4" />
                                    کاربران و کیف امتیاز
                                </Link>
                            </Button>
                        </>
                    }
                ></PageContextHeader>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        {
                            label: 'کل مأموریت‌ها',
                            value: stats.missions,
                            icon: <ClipboardList />,
                        },
                        {
                            label: 'مأموریت‌های فعال',
                            value: stats.active_missions,
                            icon: <BadgeCheck />,
                        },
                        {
                            label: 'در انتظار بررسی',
                            value: stats.pending_reviews,
                            icon: <ShieldCheck />,
                        },
                        {
                            label: 'پاداش‌های فعال',
                            value: stats.rewards,
                            icon: <Gift />,
                        },
                    ].map((item) => (
                        <Card key={item.label}>
                            <CardContent className="flex items-center gap-3 p-5">
                                <span className="rounded-xl bg-primary/10 p-3 text-primary">
                                    {item.icon}
                                </span>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        {item.label}
                                    </p>
                                    <p className="text-2xl font-black tabular-nums">
                                        {item.value.toLocaleString('fa-IR')}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </section>
                <section className="grid gap-6 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Plus className="size-5" />
                                تعریف مأموریت جدید
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-3 sm:grid-cols-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    mission.post('/admin/growth/missions', {
                                        onSuccess: () => mission.reset(),
                                    });
                                }}
                            >
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>عنوان مأموریت</span>
                                    <input
                                        required
                                        maxLength={180}
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.title}
                                        onChange={(e) =>
                                            mission.setData(
                                                'title',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>توضیحات</span>
                                    <textarea
                                        className="min-h-20 w-full rounded-xl border bg-background p-3"
                                        value={mission.data.description}
                                        onChange={(e) =>
                                            mission.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>راهنمای مرحله‌به‌مرحله برای کاربر</span>
                                    <textarea
                                        className="min-h-24 w-full rounded-xl border bg-background p-3"
                                        placeholder="هر مرحله را در یک خط بنویسید؛ توضیح دهید کاربر دقیقاً کجا برود، چه کاری انجام دهد و چه نتیجه‌ای بگیرد."
                                        value={mission.data.instructions}
                                        onChange={(e) =>
                                            mission.setData(
                                                'instructions',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>

                                <label className="space-y-1 text-sm">
                                    <span>امتیاز قابل‌خرج</span>
                                    <input
                                        type="number"
                                        min="0"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.points_reward}
                                        onChange={(e) =>
                                            mission.setData(
                                                'points_reward',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>
                                        XP دستیار (مستقل از امتیاز قابل‌خرج)
                                    </span>
                                    <input
                                        type="number"
                                        min="0"
                                        max="1000000"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.xp_reward}
                                        onChange={(e) =>
                                            mission.setData(
                                                'xp_reward',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <small className="text-muted-foreground">
                                        صفر یعنی بدون XP. مأموریت فقط XP باید
                                        رویداد خودکار باشد و امتیاز قابل‌خرج آن
                                        صفر بماند.
                                    </small>
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>دسته</span>
                                    <input
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.category}
                                        onChange={(e) =>
                                            mission.setData(
                                                'category',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>نوع مأموریت</span>
                                    <select
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.mission_type}
                                        onChange={(e) => {
                                            mission.setData(
                                                'mission_type',
                                                e.target.value,
                                            );
                                            mission.setData(
                                                'verification_method',
                                                e.target.value === 'event'
                                                    ? 'automatic'
                                                    : 'manual',
                                            );
                                            if (e.target.value === 'event') {
                                                mission.setData(
                                                    'evidence_required',
                                                    false,
                                                );
                                                mission.setData(
                                                    'recurrence',
                                                    'once',
                                                );
                                                mission.setData(
                                                    'per_user_limit',
                                                    '1',
                                                );
                                            }
                                        }}
                                    >
                                        <option value="manual">
                                            ارسال توسط کاربر
                                        </option>
                                        <option value="event">
                                            رویداد سیستمی
                                        </option>
                                    </select>
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>رویداد معتبر</span>
                                    <select
                                        disabled={
                                            mission.data.mission_type !==
                                            'event'
                                        }
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.event_key}
                                        onChange={(e) =>
                                            mission.setData(
                                                'event_key',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">انتخاب رویداد</option>
                                        {eventKeys.map((key) => (
                                            <option key={key} value={key}>
                                                {(
                                                    {
                                                        'auth.user_registered':
                                                            'ثبت‌نام',
                                                        'auth.email_verified':
                                                            'تأیید ایمیل',
                                                        'user.profile_completed':
                                                            'تکمیل پروفایل',
                                                        'user.personal_workspace_provisioned':
                                                            'ساخت فضای شخصی',
                                                    } as Record<string, string>
                                                )[key] ?? key}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>تکرار</span>
                                    <select
                                        disabled={
                                            mission.data.mission_type ===
                                            'event'
                                        }
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.recurrence}
                                        onChange={(e) => {
                                            mission.setData(
                                                'recurrence',
                                                e.target.value,
                                            );
                                            mission.setData(
                                                'per_user_limit',
                                                e.target.value === 'once'
                                                    ? '1'
                                                    : '0',
                                            );
                                        }}
                                    >
                                        <option value="once">یک‌بار</option>
                                        <option value="daily">روزانه</option>
                                        <option value="weekly">هفتگی</option>
                                        <option value="monthly">ماهانه</option>
                                    </select>
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>سقف هر کاربر</span>
                                    <input
                                        type="number"
                                        min="0"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.per_user_limit}
                                        onChange={(e) =>
                                            mission.setData(
                                                'per_user_limit',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>اعتبار امتیاز (روز)</span>
                                    <input
                                        type="number"
                                        min="1"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.points_expire_days}
                                        onChange={(e) =>
                                            mission.setData(
                                                'points_expire_days',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={mission.data.evidence_required}
                                        onChange={(e) =>
                                            mission.setData(
                                                'evidence_required',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    مدرک الزامی است
                                </label>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    با فعال‌کردن این گزینه، کاربر باید دست‌کم یکی
                                    از روش‌های اثباتی انتخاب‌شده را ارائه کند؛
                                    درخواست بدون مدرک یا توضیح پذیرفته نمی‌شود.
                                </p>
                                {mission.data.mission_type === 'manual' && (
                                    <>
                                        <label className="space-y-1 text-sm">
                                            <span>
                                                عنوان مدرکی که از کاربر می‌خواهید
                                            </span>
                                            <input
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={
                                                    mission.data.evidence_title
                                                }
                                                onChange={(e) =>
                                                    mission.setData(
                                                        'evidence_title',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="مثلاً اسکرین‌شات پیام موفقیت"
                                            />
                                        </label>
                                        <label className="space-y-1 text-sm">
                                            <span>راهنمای مدرک برای کاربر</span>
                                            <input
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={
                                                    mission.data.evidence_hint
                                                }
                                                onChange={(e) =>
                                                    mission.setData(
                                                        'evidence_hint',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="چه چیزی باید در عکس یا ویدئو دیده شود؟"
                                            />
                                        </label>
                                        <div className="space-y-2 rounded-xl border p-3 sm:col-span-2">
                                            <p className="text-sm font-semibold">
                                                کاربر با چه روشی می‌تواند انجام
                                                مأموریت را ثابت کند؟
                                            </p>
                                            <EvidenceTypePicker
                                                value={
                                                    mission.data.evidence_types
                                                }
                                                onChange={(value) =>
                                                    mission.setData(
                                                        'evidence_types',
                                                        value,
                                                    )
                                                }
                                            />
                                            <p className="text-xs leading-6 text-muted-foreground">
                                                تصویر/اسکرین‌شات، ویدئو، فایل PDF
                                                یا توضیح متنی را به‌دلخواه انتخاب
                                                کنید. کاربر فقط روش‌هایی را
                                                می‌بیند که اینجا فعال می‌کنید.
                                            </p>
                                        </div>
                                    </>
                                )}
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>
                                        شناسه کاربران هدف (اختیاری، با ویرگول
                                        جدا کن)
                                    </span>
                                    <input
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        placeholder="مثلاً 12, 35, 48"
                                        value={mission.data.target_user_ids.join(
                                            ', ',
                                        )}
                                        onChange={(e) =>
                                            mission.setData(
                                                'target_user_ids',
                                                e.target.value
                                                    .split(',')
                                                    .map((value) =>
                                                        Number(value.trim()),
                                                    )
                                                    .filter(
                                                        (value) =>
                                                            Number.isSafeInteger(
                                                                value,
                                                            ) && value > 0,
                                                    ),
                                            )
                                        }
                                    />
                                    <span className="text-xs text-muted-foreground">
                                        اگر خالی بماند، مأموریت برای همه کاربران
                                        قابل مشاهده است.
                                    </span>
                                </label>
                                <details className="rounded-xl border bg-background/70 p-3 sm:col-span-2">
                                    <summary className="cursor-pointer text-sm font-semibold select-none">
                                        زمان‌بندی و ظرفیت انتشار
                                        <span className="mr-2 text-xs font-normal text-muted-foreground">
                                            تنظیمات اختیاری و پیشرفته
                                        </span>
                                    </summary>
                                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                        <label className="space-y-1 text-sm">
                                            <span>سقف کل تکمیل مأموریت</span>
                                            <input
                                                type="number"
                                                min="1"
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={
                                                    mission.data.max_completions
                                                }
                                                onChange={(e) =>
                                                    mission.setData(
                                                        'max_completions',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="space-y-1 text-sm">
                                            <span>شروع انتشار</span>
                                            <Input
                                                type="datetime-local"
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={mission.data.starts_at}
                                                onChange={(e) =>
                                                    mission.setData(
                                                        'starts_at',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="space-y-1 text-sm">
                                            <span>پایان انتشار</span>
                                            <Input
                                                type="datetime-local"
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={mission.data.ends_at}
                                                onChange={(e) =>
                                                    mission.setData(
                                                        'ends_at',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                </details>
                                <details className="rounded-xl border bg-background/70 p-3 sm:col-span-2">
                                    <summary className="cursor-pointer text-sm font-semibold select-none">
                                        زمان‌بندی و ظرفیت پاداش
                                        <span className="mr-2 text-xs font-normal text-muted-foreground">
                                            تنظیمات اختیاری و پیشرفته
                                        </span>
                                    </summary>
                                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                        <label className="space-y-1 text-sm">
                                            <span>ظرفیت کلی دریافت پاداش</span>
                                            <input
                                                type="number"
                                                min="1"
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={
                                                    reward.data
                                                        .max_total_redemptions
                                                }
                                                onChange={(e) =>
                                                    reward.setData(
                                                        'max_total_redemptions',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="space-y-1 text-sm">
                                            <span>شروع ارائه</span>
                                            <Input
                                                type="datetime-local"
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={reward.data.starts_at}
                                                onChange={(e) =>
                                                    reward.setData(
                                                        'starts_at',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="space-y-1 text-sm">
                                            <span>پایان ارائه</span>
                                            <Input
                                                type="datetime-local"
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                                value={reward.data.ends_at}
                                                onChange={(e) =>
                                                    reward.setData(
                                                        'ends_at',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                </details>
                                <label className="space-y-1 text-sm">
                                    <span>وضعیت اولیه</span>
                                    <select
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={mission.data.status}
                                        onChange={(e) =>
                                            mission.setData(
                                                'status',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="draft">پیش‌نویس</option>
                                        <option value="active">فعال</option>
                                        <option value="paused">متوقف</option>
                                    </select>
                                </label>
                                <div className="sm:col-span-2">
                                    <Button
                                        disabled={
                                            mission.processing ||
                                            (mission.data.mission_type ===
                                                'event' &&
                                                !mission.data.event_key)
                                        }
                                    >
                                        {mission.processing
                                            ? 'در حال ذخیره…'
                                            : 'ایجاد مأموریت'}
                                    </Button>
                                </div>
                                {Object.entries(mission.errors).map(
                                    ([key, error]) => (
                                        <p
                                            key={key}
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
                                <Gift className="size-5" />
                                تعریف پاداش جدید
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-3 sm:grid-cols-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    reward.post('/admin/growth/rewards', {
                                        onSuccess: () => reward.reset(),
                                    });
                                }}
                            >
                                {plans.length === 0 && (
                                    <p className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-sm leading-6 text-amber-800 sm:col-span-2">
                                        هنوز پلن فعالِ دارای قابلیت برای پاداش
                                        وجود ندارد. ابتدا یک پلن را فعال کنید و
                                        برای آن حداقل یک قابلیت تعریف کنید.
                                    </p>
                                )}
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>عنوان پاداش</span>
                                    <input
                                        required
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={reward.data.title}
                                        onChange={(e) =>
                                            reward.setData(
                                                'title',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>توضیحات</span>
                                    <textarea
                                        className="min-h-16 w-full rounded-xl border bg-background p-3"
                                        value={reward.data.description}
                                        onChange={(e) =>
                                            reward.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm sm:col-span-2">
                                    <span>پلن هدف</span>
                                    <select
                                        required
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={reward.data.target_plan_id}
                                        onChange={(e) =>
                                            reward.setData(
                                                'target_plan_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">انتخاب پلن</option>
                                        {plans.map((plan) => (
                                            <option
                                                key={plan.id}
                                                value={plan.id}
                                            >
                                                {plan.name} ({plan.code})
                                            </option>
                                        ))}
                                    </select>
                                    <span className="block text-xs leading-6 text-muted-foreground">
                                        پلن هدف یعنی سطح دسترسی‌ای که با خرج
                                        امتیاز برای مدت مشخص به فضای شخصی کاربر
                                        اضافه می‌شود؛ مثلاً امکانات حرفه‌ای یا
                                        کسب‌وکار. فقط پلن‌های فعال دارای قابلیت
                                        معتبر نمایش داده می‌شوند و پلن انتخابی
                                        باید از سطح اشتراک پایه کاربر بالاتر
                                        باشد.
                                    </span>
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>هزینه امتیاز</span>
                                    <input
                                        type="number"
                                        min="1"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={reward.data.points_cost}
                                        onChange={(e) =>
                                            reward.setData(
                                                'points_cost',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>مدت اعتبار (روز)</span>
                                    <input
                                        type="number"
                                        min="1"
                                        max="365"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={reward.data.duration_days}
                                        onChange={(e) =>
                                            reward.setData(
                                                'duration_days',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>سقف هر کاربر (۰ = نامحدود)</span>
                                    <input
                                        type="number"
                                        min="0"
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={reward.data.max_per_user}
                                        onChange={(e) =>
                                            reward.setData(
                                                'max_per_user',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span>وضعیت اولیه</span>
                                    <select
                                        className="h-11 w-full rounded-xl border bg-background px-3"
                                        value={reward.data.status}
                                        onChange={(e) =>
                                            reward.setData(
                                                'status',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="draft">پیش‌نویس</option>
                                        <option value="active">فعال</option>
                                        <option value="paused">متوقف</option>
                                    </select>
                                </label>
                                <div className="sm:col-span-2">
                                    <Button
                                        disabled={
                                            plans.length === 0 ||
                                            reward.processing ||
                                            !reward.data.target_plan_id
                                        }
                                    >
                                        {reward.processing
                                            ? 'در حال ذخیره…'
                                            : 'ایجاد پاداش'}
                                    </Button>
                                </div>
                                {Object.entries(reward.errors).map(
                                    ([key, error]) => (
                                        <p
                                            key={key}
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
                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <ShieldCheck className="size-5 text-primary" />
                            <h2 className="text-xl font-black">
                                صف بررسی درخواست‌ها
                            </h2>
                            <span className="rounded-full bg-muted px-2.5 py-1 text-xs tabular-nums">
                                {stats.pending_reviews.toLocaleString('fa-IR')}
                            </span>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            نمایش{' '}
                            {submissions.data.length.toLocaleString('fa-IR')} از{' '}
                            {submissions.total.toLocaleString('fa-IR')} درخواست
                        </span>
                    </div>
                    <form
                        className="flex flex-wrap gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get(
                                '/admin/growth/missions',
                                {
                                    submission_search:
                                        submissionSearch || undefined,
                                },
                                {
                                    preserveState: true,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            );
                        }}
                    >
                        <input
                            className="h-11 min-w-0 flex-1 rounded-xl border bg-background px-3 text-sm sm:max-w-md"
                            value={submissionSearch}
                            onChange={(event) =>
                                setSubmissionSearch(event.target.value)
                            }
                            placeholder="جستجو بر اساس نام کاربر، ایمیل یا عنوان مأموریت"
                            aria-label="جستجوی درخواست‌های مأموریت"
                        />
                        <Button type="submit" size="sm" variant="outline">
                            جستجو
                        </Button>
                        {filters.submission_search && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                    setSubmissionSearch('');
                                    router.get(
                                        '/admin/growth/missions',
                                        {},
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                            >
                                پاک‌کردن جستجو
                            </Button>
                        )}
                    </form>
                    {submissions.data.length ? (
                        submissions.data.map((item) => (
                            <ReviewCard key={item.id} item={item} />
                        ))
                    ) : (
                        <Card>
                            <CardContent className="p-6 text-sm text-muted-foreground">
                                {filters.submission_search
                                    ? 'درخواستی با این عبارت پیدا نشد.'
                                    : 'درخواستی برای بررسی وجود ندارد.'}
                            </CardContent>
                        </Card>
                    )}
                    {submissions.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-xs text-muted-foreground">
                                صفحه{' '}
                                {submissions.current_page.toLocaleString(
                                    'fa-IR',
                                )}{' '}
                                از{' '}
                                {submissions.last_page.toLocaleString('fa-IR')}
                            </p>
                            <div className="flex flex-wrap gap-1">
                                {submissions.links.map((link, index) => (
                                    <Button
                                        key={`${link.label}-${index}`}
                                        size="sm"
                                        variant={
                                            link.active ? 'default' : 'outline'
                                        }
                                        disabled={!link.url}
                                        onClick={() =>
                                            link.url &&
                                            router.visit(link.url, {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        {link.label
                                            .replace('&laquo;', '‹')
                                            .replace('&raquo;', '›')}
                                    </Button>
                                ))}
                            </div>
                        </div>
                    )}
                </section>
                <section className="space-y-3">
                    <h2 className="text-xl font-black">فهرست مأموریت‌ها</h2>
                    <Card>
                        <CardContent className="divide-y p-0">
                            {missions.data.map((item) => (
                                <MissionRow key={item.id} item={item} />
                            ))}
                        </CardContent>
                    </Card>
                    <div className="flex flex-wrap gap-2">
                        {missions.links.map((link, index) => (
                            <Button
                                key={index}
                                size="sm"
                                variant={link.active ? 'default' : 'outline'}
                                disabled={!link.url}
                                onClick={() =>
                                    link.url && router.visit(link.url)
                                }
                            >
                                {link.label
                                    .replace('&laquo;', '‹')
                                    .replace('&raquo;', '›')}
                            </Button>
                        ))}
                    </div>
                </section>
                <section className="space-y-3">
                    <h2 className="text-xl font-black">فهرست پاداش‌ها</h2>
                    <Card>
                        <CardContent className="divide-y p-0">
                            {rewards.map((item) => (
                                <RewardRow
                                    key={item.id}
                                    item={item}
                                    plans={plans}
                                />
                            ))}
                        </CardContent>
                    </Card>
                </section>
            </main>
        </>
    );
}
