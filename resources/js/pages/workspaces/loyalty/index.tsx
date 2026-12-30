import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Tier = {
    id: number;
    code: string;
    name: string;
    minimum_points: number;
    minimum_lifetime_spend: string;
    sort_order: number;
    is_active: boolean;
};

type Member = {
    id: number;
    member_number: string;
    status: string;
    points_balance: number;
    lifetime_points_earned: number;
    lifetime_points_redeemed: number;
    lifetime_spend: string;
    joined_at: string;
    party_id: number;
    name: string;
    phone: string | null;
    email: string | null;
    tier_name: string | null;
};

type Reward = {
    id: number;
    code: string;
    name: string;
    points_cost: number;
    discount_amount: string;
    currency: string;
    usage_limit: number | null;
    usage_count: number;
    is_active: boolean;
};
type Campaign = {
    id: number;
    name: string;
    description: string | null;
    bonus_points: number;
    status: string;
    starts_at: string | null;
    ends_at: string | null;
    awarded_members: number;
    points_awarded: number;
    audience_filters: {
        tier_ids: number[];
        minimum_lifetime_spend: string | null;
        minimum_points_balance: number | null;
    };
};
const campaignStatusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    active: 'فعال',
    cancelled: 'لغوشده',
    completed: 'تکمیل‌شده',
    expired: 'منقضی‌شده',
    failed: 'ناموفق',
};

type Props = {
    workspace: { id: number; name: string };
    program: {
        name: string;
        points_per_base_amount: number;
        base_amount: string;
        point_value_amount: string;
        currency: string;
        points_expire_days: number | null;
        is_active: boolean;
    } | null;
    tiers: Tier[];
    rewards: Reward[];
    campaigns: Campaign[];
    members: {
        data: Member[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    summary: {
        members: number;
        pointsEarned: number;
        pointsSpent: number;
        activeCampaigns: number;
        customerLifetimeValue: string;
    };
    analytics: {
        pointsOutstanding: number;
        membersInDebt: number;
        tierDistribution: {
            tier_name: string;
            members_count: number;
        }[];
        topMembers: {
            id: number;
            name: string;
            points_balance: number;
            lifetime_spend: string;
        }[];
        ledgerBreakdown: {
            entry_type: string;
            entries_count: number;
            points_total: number;
        }[];
    };
    errors?: Record<string, string>;
    flash?: { success?: string };
};

type ProgramForm = {
    name: string;
    points_per_base_amount: string;
    base_amount: string;
    point_value_amount: string;
    currency: string;
    points_expire_days: string;
    is_active: boolean;
};

function readFormString(data: FormData, key: string, fallback = ''): string {
    const value = data.get(key);

    return typeof value === 'string' ? value : fallback;
}

function campaignAudienceLabel(campaign: Campaign, tiers: Tier[]): string {
    const parts: string[] = [];
    const selectedTierNames = tiers
        .filter((tier) => campaign.audience_filters.tier_ids.includes(tier.id))
        .map((tier) => tier.name);

    if (selectedTierNames.length > 0) {
        parts.push('سطح‌ها: ' + selectedTierNames.join('، '));
    }
    if (campaign.audience_filters.minimum_lifetime_spend !== null) {
        parts.push(
            'حداقل خرید: ' + campaign.audience_filters.minimum_lifetime_spend,
        );
    }
    if (campaign.audience_filters.minimum_points_balance !== null) {
        parts.push(
            'حداقل امتیاز: ' +
                campaign.audience_filters.minimum_points_balance.toLocaleString(
                    'fa-IR',
                ),
        );
    }

    return parts.length > 0 ? parts.join(' · ') : 'همه اعضای فعال';
}

export default function LoyaltyIndex({
    workspace,
    program,
    tiers,
    rewards,
    campaigns,
    members,
    summary,
    analytics,
    errors = {},
    flash,
}: Props) {
    const rewardForm = useForm({
        code: '',
        name: '',
        points_cost: '100',
        discount_amount: '10000',
        currency: program?.currency ?? 'IRR',
        usage_limit: '',
    });
    const campaignForm = useForm({
        name: '',
        description: '',
        bonus_points: '50',
        starts_at: '',
        ends_at: '',
        audience: {
            tier_ids: [] as number[],
            minimum_lifetime_spend: '',
            minimum_points_balance: '',
        },
    });
    const form = useForm<ProgramForm>({
        name: program?.name ?? 'باشگاه مشتریان',
        points_per_base_amount: String(program?.points_per_base_amount ?? 1),
        base_amount: program?.base_amount ?? '100000.0000',
        point_value_amount: program?.point_value_amount ?? '0.0000',
        currency: program?.currency ?? 'IRR',
        points_expire_days: program?.points_expire_days
            ? String(program.points_expire_days)
            : '',
        is_active: program?.is_active ?? false,
    });

    function submitProgram(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch('/workspaces/' + workspace.id + '/loyalty/program', {
            preserveScroll: true,
        });
    }

    function submitTier(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        router.post(
            '/workspaces/' + workspace.id + '/loyalty/tiers',
            {
                code: readFormString(data, 'code'),
                name: readFormString(data, 'name'),
                minimum_points: Number(
                    readFormString(data, 'minimum_points', '0'),
                ),
                minimum_lifetime_spend: readFormString(
                    data,
                    'minimum_lifetime_spend',
                    '0',
                ),
                sort_order: tiers.length,
                is_active: true,
            },
            { preserveScroll: true },
        );
        event.currentTarget.reset();
    }

    function enrollMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        router.post(
            '/workspaces/' + workspace.id + '/loyalty/memberships',
            {
                party_id: Number(data.get('party_id')),
            },
            { preserveScroll: true },
        );
        event.currentTarget.reset();
    }

    function submitReward(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        rewardForm.transform((data) => ({
            ...data,
            points_cost: Number(data.points_cost),
            usage_limit:
                data.usage_limit === '' ? null : Number(data.usage_limit),
        }));
        rewardForm.post('/workspaces/' + workspace.id + '/loyalty/rewards', {
            preserveScroll: true,
            onSuccess: () =>
                rewardForm.reset(
                    'code',
                    'name',
                    'points_cost',
                    'discount_amount',
                    'usage_limit',
                ),
        });
    }

    function setRewardStatus(rewardId: number, isActive: boolean) {
        router.patch(
            '/workspaces/' +
                workspace.id +
                '/loyalty/rewards/' +
                rewardId +
                '/status',
            { is_active: isActive },
            { preserveScroll: true },
        );
    }

    function submitCampaign(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        campaignForm.transform((data) => ({
            ...data,
            bonus_points: Number(data.bonus_points),
            starts_at: data.starts_at || null,
            ends_at: data.ends_at || null,
            audience: {
                tier_ids: data.audience.tier_ids,
                minimum_lifetime_spend:
                    data.audience.minimum_lifetime_spend || null,
                minimum_points_balance:
                    data.audience.minimum_points_balance === ''
                        ? null
                        : Number(data.audience.minimum_points_balance),
            },
        }));
        campaignForm.post(
            '/workspaces/' + workspace.id + '/loyalty/campaigns',
            {
                preserveScroll: true,
                onSuccess: () =>
                    campaignForm.reset(
                        'name',
                        'description',
                        'starts_at',
                        'ends_at',
                        'audience',
                    ),
            },
        );
    }

    function activateCampaign(campaignId: number) {
        router.post(
            '/workspaces/' +
                workspace.id +
                '/loyalty/campaigns/' +
                campaignId +
                '/activate',
            {},
            { preserveScroll: true },
        );
    }

    function cancelCampaign(campaignId: number) {
        router.post(
            '/workspaces/' +
                workspace.id +
                '/loyalty/campaigns/' +
                campaignId +
                '/cancel',
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={'باشگاه مشتریان ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--loyalty mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>باشگاه مشتریان و وفاداری</>}
                                    description={<>{workspace.name}</>}
                                    dataTourTarget="loyalty-overview"
                                ></PageContextHeader>

                {flash?.success ? (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {flash.success}
                    </p>
                ) : null}

                <section
                    className="grid gap-3 sm:grid-cols-3"
                    aria-label="خلاصه عملکرد باشگاه"
                    data-lenya-tour-target="loyalty-metrics"
                >
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            اعضای فعال
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.members.toLocaleString('fa-IR')}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            امتیازهای صادرشده
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.pointsEarned.toLocaleString('fa-IR')}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            امتیازهای مصرف یا اصلاح‌شده
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.pointsSpent.toLocaleString('fa-IR')}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            ارزش خرید اعضا
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.customerLifetimeValue}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            کمپین‌های فعال
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {summary.activeCampaigns.toLocaleString('fa-IR')}
                        </p>
                    </article>
                </section>

                <section className="space-y-4 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">گزارش تحلیلی وفاداری</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            نمای تجمیعی دفتر امتیاز و مشتریان برتر این فضای کاری
                        </p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <article className="rounded-lg bg-muted/40 p-3">
                            <p className="text-sm text-muted-foreground">
                                مانده خالص امتیاز اعضا
                            </p>
                            <p className="mt-1 text-xl font-semibold">
                                {analytics.pointsOutstanding.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                        </article>
                        <article className="rounded-lg bg-muted/40 p-3">
                            <p className="text-sm text-muted-foreground">
                                اعضای دارای مانده منفی
                            </p>
                            <p className="mt-1 text-xl font-semibold">
                                {analytics.membersInDebt.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                        </article>
                    </div>
                    <div className="grid gap-5 lg:grid-cols-2">
                        <div>
                            <h3 className="mb-2 text-sm font-semibold">
                                مشتریان برتر بر اساس خرید
                            </h3>
                            {analytics.topMembers.length ? (
                                <div className="divide-y rounded-lg border">
                                    {analytics.topMembers.map((member) => (
                                        <div
                                            key={member.id}
                                            className="flex items-center justify-between gap-3 p-3 text-sm"
                                        >
                                            <span className="font-medium">
                                                {member.name}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {Number(
                                                    member.lifetime_spend,
                                                ).toLocaleString('fa-IR')}{' '}
                                                ·{' '}
                                                {member.points_balance.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                امتیاز
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                                    هنوز داده‌ای برای رتبه‌بندی وجود ندارد.
                                </p>
                            )}
                        </div>
                        <div>
                            <h3 className="mb-2 text-sm font-semibold">
                                ترکیب اعضا بر اساس سطح
                            </h3>
                            {analytics.tierDistribution.length ? (
                                <div className="divide-y rounded-lg border">
                                    {analytics.tierDistribution.map((tier) => (
                                        <div
                                            key={tier.tier_name}
                                            className="flex items-center justify-between gap-3 p-3 text-sm"
                                        >
                                            <span>{tier.tier_name}</span>
                                            <span className="text-muted-foreground">
                                                {tier.members_count.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                عضو
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                                    هنوز عضوی برای دسته‌بندی وجود ندارد.
                                </p>
                            )}
                        </div>
                        <div>
                            <h3 className="mb-2 text-sm font-semibold">
                                گردش دفتر امتیاز
                            </h3>
                            {analytics.ledgerBreakdown.length ? (
                                <div className="divide-y rounded-lg border">
                                    {analytics.ledgerBreakdown.map((entry) => (
                                        <div
                                            key={entry.entry_type}
                                            className="flex items-center justify-between gap-3 p-3 text-sm"
                                        >
                                            <span>{entry.entry_type}</span>
                                            <span className="text-muted-foreground">
                                                {entry.entries_count.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                ثبت ·{' '}
                                                {Number(
                                                    entry.points_total,
                                                ).toLocaleString('fa-IR')}{' '}
                                                امتیاز
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                                    دفتر امتیاز هنوز خالی است.
                                </p>
                            )}
                        </div>
                    </div>
                </section>

                <div className="grid gap-5 xl:grid-cols-2">
                    <BusinessTaskSection
                        className="loyalty-program-card"
                        title="قوانین امتیازدهی"
                        description="امتیاز فقط پس از قطعی‌شدن فروش ثبت می‌شود."
                    >
                        <form
                            onSubmit={submitProgram}
                            className="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            <div className="sm:col-span-2">
                                <Label htmlFor="loyalty-name">نام برنامه</Label>
                                <Input
                                    id="loyalty-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                />
                                <InputError
                                    message={form.errors.name ?? errors.name}
                                />
                            </div>
                            <div>
                                <Label htmlFor="loyalty-rate">
                                    امتیاز برای مبلغ پایه
                                </Label>
                                <Input
                                    id="loyalty-rate"
                                    type="number"
                                    min="1"
                                    value={form.data.points_per_base_amount}
                                    onChange={(e) =>
                                        form.setData(
                                            'points_per_base_amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        form.errors.points_per_base_amount ??
                                        errors.points_per_base_amount
                                    }
                                />
                            </div>
                            <div>
                                <Label htmlFor="loyalty-base">مبلغ پایه</Label>
                                <Input
                                    id="loyalty-base"
                                    inputMode="decimal"
                                    value={form.data.base_amount}
                                    onChange={(e) =>
                                        form.setData(
                                            'base_amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        form.errors.base_amount ??
                                        errors.base_amount
                                    }
                                />
                            </div>
                            <div>
                                <Label htmlFor="loyalty-point-value">
                                    ارزش پولی هر امتیاز
                                </Label>
                                <Input
                                    id="loyalty-point-value"
                                    inputMode="decimal"
                                    value={form.data.point_value_amount}
                                    onChange={(e) =>
                                        form.setData(
                                            'point_value_amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        form.errors.point_value_amount ??
                                        errors.point_value_amount
                                    }
                                />
                            </div>
                            <div>
                                <Label htmlFor="loyalty-currency">ارز</Label>
                                <Input
                                    id="loyalty-currency"
                                    maxLength={3}
                                    value={form.data.currency}
                                    onChange={(e) =>
                                        form.setData(
                                            'currency',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                />
                            </div>
                            <div>
                                <Label htmlFor="loyalty-expiry">
                                    انقضا به روز (اختیاری)
                                </Label>
                                <Input
                                    id="loyalty-expiry"
                                    type="number"
                                    min="1"
                                    value={form.data.points_expire_days}
                                    onChange={(e) =>
                                        form.setData(
                                            'points_expire_days',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_active}
                                    onChange={(event) =>
                                        form.setData(
                                            'is_active',
                                            event.target.checked,
                                        )
                                    }
                                />{' '}
                                فعال‌سازی برنامه
                            </label>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    ذخیره قوانین
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>

                    <BusinessTaskSection
                        className="loyalty-tier-card"
                        title="تعریف سطح مشتری"
                        description="سطح با امتیاز و سابقه خرید تعیین می‌شود."
                    >
                        <form
                            onSubmit={submitTier}
                            className="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            <div>
                                <Label htmlFor="tier-code">کد سطح</Label>
                                <Input id="tier-code" name="code" required />
                                <InputError message={errors.code} />
                            </div>
                            <div>
                                <Label htmlFor="tier-name">نام سطح</Label>
                                <Input id="tier-name" name="name" required />
                                <InputError message={errors.name} />
                            </div>
                            <div>
                                <Label htmlFor="tier-points">
                                    حداقل امتیاز
                                </Label>
                                <Input
                                    id="tier-points"
                                    name="minimum_points"
                                    type="number"
                                    min="0"
                                    defaultValue="0"
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="tier-spend">
                                    حداقل سابقه خرید
                                </Label>
                                <Input
                                    id="tier-spend"
                                    name="minimum_lifetime_spend"
                                    inputMode="decimal"
                                    defaultValue="0.0000"
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <Button type="submit">افزودن سطح</Button>
                            </div>
                        </form>
                        <div className="mt-4 divide-y rounded-lg border">
                            {tiers.length ? (
                                tiers.map((tier) => (
                                    <div
                                        key={tier.id}
                                        className="flex items-center justify-between gap-3 p-3 text-sm"
                                    >
                                        <span className="font-medium">
                                            {tier.name}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {tier.minimum_points.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            امتیاز ·{' '}
                                            {tier.minimum_lifetime_spend}
                                        </span>
                                    </div>
                                ))
                            ) : (
                                <p className="p-4 text-sm text-muted-foreground">
                                    هنوز سطحی تعریف نشده است.
                                </p>
                            )}
                        </div>
                    </BusinessTaskSection>
                </div>

                <div className="grid gap-5 xl:grid-cols-2">
                    <BusinessTaskSection
                        className="loyalty-reward-card"
                        title="تعریف پاداش"
                        description="مشتری هنگام ثبت سفارش می‌تواند امتیاز را برای تخفیف پاداش مصرف کند."
                    >
                        <form
                            onSubmit={submitReward}
                            className="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            <div>
                                <Label htmlFor="reward-code">کد پاداش</Label>
                                <Input
                                    id="reward-code"
                                    value={rewardForm.data.code}
                                    onChange={(e) =>
                                        rewardForm.setData(
                                            'code',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="reward-name">نام پاداش</Label>
                                <Input
                                    id="reward-name"
                                    value={rewardForm.data.name}
                                    onChange={(e) =>
                                        rewardForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="reward-points">
                                    امتیاز موردنیاز
                                </Label>
                                <Input
                                    id="reward-points"
                                    type="number"
                                    min="1"
                                    value={rewardForm.data.points_cost}
                                    onChange={(e) =>
                                        rewardForm.setData(
                                            'points_cost',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="reward-discount">
                                    مبلغ تخفیف
                                </Label>
                                <Input
                                    id="reward-discount"
                                    inputMode="decimal"
                                    value={rewardForm.data.discount_amount}
                                    onChange={(e) =>
                                        rewardForm.setData(
                                            'discount_amount',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="reward-currency">ارز</Label>
                                <Input
                                    id="reward-currency"
                                    maxLength={3}
                                    value={rewardForm.data.currency}
                                    onChange={(e) =>
                                        rewardForm.setData(
                                            'currency',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="reward-limit">
                                    سقف استفاده (اختیاری)
                                </Label>
                                <Input
                                    id="reward-limit"
                                    type="number"
                                    min="1"
                                    value={rewardForm.data.usage_limit}
                                    onChange={(e) =>
                                        rewardForm.setData(
                                            'usage_limit',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    disabled={rewardForm.processing}
                                >
                                    ثبت پاداش
                                </Button>
                            </div>
                        </form>
                        <div className="mt-4 divide-y rounded-lg border">
                            {rewards.map((reward) => (
                                <div
                                    key={reward.id}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {reward.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {reward.code} ·{' '}
                                            {reward.points_cost.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            امتیاز · {reward.discount_amount}{' '}
                                            {reward.currency}
                                        </p>
                                    </div>
                                    <span className="text-xs text-muted-foreground">
                                        {reward.usage_count.toLocaleString(
                                            'fa-IR',
                                        )}
                                        {reward.usage_limit
                                            ? ' / ' +
                                              reward.usage_limit.toLocaleString(
                                                  'fa-IR',
                                              )
                                            : ''}{' '}
                                        استفاده
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <span className="text-xs text-muted-foreground">
                                            {reward.is_active
                                                ? 'فعال'
                                                : 'غیرفعال'}
                                        </span>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setRewardStatus(
                                                    reward.id,
                                                    !reward.is_active,
                                                )
                                            }
                                        >
                                            {reward.is_active
                                                ? 'غیرفعال‌کردن'
                                                : 'فعال‌سازی'}
                                        </Button>
                                    </div>
                                </div>
                            ))}
                            {!rewards.length ? (
                                <p className="p-4 text-sm text-muted-foreground">
                                    هنوز پاداشی تعریف نشده است.
                                </p>
                            ) : null}
                        </div>
                    </BusinessTaskSection>
                    <BusinessTaskSection
                        className="loyalty-campaign-card"
                        title="کمپین امتیازی"
                        description="با فعال‌سازی، امتیاز کمپین برای اعضای فعال در صف صادر می‌شود."
                    >
                        <form
                            onSubmit={submitCampaign}
                            className="mt-4 space-y-3"
                        >
                            <div>
                                <Label htmlFor="campaign-name">نام کمپین</Label>
                                <Input
                                    id="campaign-name"
                                    value={campaignForm.data.name}
                                    onChange={(e) =>
                                        campaignForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="campaign-description">
                                    توضیحات
                                </Label>
                                <textarea
                                    id="campaign-description"
                                    rows={2}
                                    value={campaignForm.data.description}
                                    onChange={(e) =>
                                        campaignForm.setData(
                                            'description',
                                            e.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border bg-background p-3"
                                />
                            </div>
                            <div>
                                <Label htmlFor="campaign-points">
                                    امتیاز هدیه برای هر عضو فعال
                                </Label>
                                <Input
                                    id="campaign-points"
                                    type="number"
                                    min="1"
                                    value={campaignForm.data.bonus_points}
                                    onChange={(e) =>
                                        campaignForm.setData(
                                            'bonus_points',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="campaign-start">
                                        شروع (اختیاری)
                                    </Label>
                                    <Input
                                        id="campaign-start"
                                        type="datetime-local"
                                        value={campaignForm.data.starts_at}
                                        onChange={(e) =>
                                            campaignForm.setData(
                                                'starts_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="campaign-end">
                                        پایان (اختیاری)
                                    </Label>
                                    <Input
                                        id="campaign-end"
                                        type="datetime-local"
                                        value={campaignForm.data.ends_at}
                                        onChange={(e) =>
                                            campaignForm.setData(
                                                'ends_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-2 rounded-lg border p-3">
                                <p className="text-sm font-medium">
                                    مخاطبان کمپین
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    در صورت خالی بودن فیلترها، همه اعضای فعال
                                    هدف قرار می‌گیرند.
                                </p>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {tiers
                                        .filter((tier) => tier.is_active)
                                        .map((tier) => (
                                            <label
                                                key={tier.id}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={campaignForm.data.audience.tier_ids.includes(
                                                        tier.id,
                                                    )}
                                                    onChange={(event) => {
                                                        const selected =
                                                            campaignForm.data
                                                                .audience
                                                                .tier_ids;
                                                        campaignForm.setData(
                                                            'audience',
                                                            {
                                                                ...campaignForm
                                                                    .data
                                                                    .audience,
                                                                tier_ids: event
                                                                    .target
                                                                    .checked
                                                                    ? [
                                                                          ...selected,
                                                                          tier.id,
                                                                      ]
                                                                    : selected.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              tier.id,
                                                                      ),
                                                            },
                                                        );
                                                    }}
                                                    className="size-4 rounded border-input"
                                                />
                                                {tier.name}
                                            </label>
                                        ))}
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="campaign-min-spend">
                                            حداقل خرید مادام‌العمر
                                        </Label>
                                        <Input
                                            id="campaign-min-spend"
                                            inputMode="decimal"
                                            value={
                                                campaignForm.data.audience
                                                    .minimum_lifetime_spend
                                            }
                                            onChange={(e) =>
                                                campaignForm.setData(
                                                    'audience',
                                                    {
                                                        ...campaignForm.data
                                                            .audience,
                                                        minimum_lifetime_spend:
                                                            e.target.value,
                                                    },
                                                )
                                            }
                                            placeholder="بدون محدودیت"
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="campaign-min-points">
                                            حداقل موجودی امتیاز
                                        </Label>
                                        <Input
                                            id="campaign-min-points"
                                            type="number"
                                            min="0"
                                            step="1"
                                            value={
                                                campaignForm.data.audience
                                                    .minimum_points_balance
                                            }
                                            onChange={(e) =>
                                                campaignForm.setData(
                                                    'audience',
                                                    {
                                                        ...campaignForm.data
                                                            .audience,
                                                        minimum_points_balance:
                                                            e.target.value,
                                                    },
                                                )
                                            }
                                            placeholder="بدون محدودیت"
                                        />
                                    </div>
                                </div>
                            </div>
                            <Button
                                type="submit"
                                disabled={campaignForm.processing}
                            >
                                ذخیره پیش‌نویس کمپین
                            </Button>
                        </form>
                        <div className="mt-4 divide-y rounded-lg border">
                            {campaigns.map((campaign) => (
                                <div
                                    key={campaign.id}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {campaign.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {campaign.bonus_points.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            امتیاز ·{' '}
                                            {campaignStatusLabels[
                                                campaign.status
                                            ] ?? campaign.status}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {campaign.awarded_members.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            عضو دریافت‌کننده ·{' '}
                                            {campaign.points_awarded.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            امتیاز صادرشده
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {campaignAudienceLabel(
                                                campaign,
                                                tiers,
                                            )}
                                        </p>
                                    </div>
                                    {['draft', 'failed'].includes(
                                        campaign.status,
                                    ) ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                activateCampaign(campaign.id)
                                            }
                                        >
                                            فعال‌سازی / اجرای مجدد
                                        </Button>
                                    ) : null}
                                    {campaign.status === 'active' ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="destructive"
                                            onClick={() =>
                                                cancelCampaign(campaign.id)
                                            }
                                        >
                                            لغو کمپین
                                        </Button>
                                    ) : null}
                                </div>
                            ))}
                            {!campaigns.length ? (
                                <p className="p-4 text-sm text-muted-foreground">
                                    هنوز کمپینی ساخته نشده است.
                                </p>
                            ) : null}
                        </div>
                    </BusinessTaskSection>
                </div>

                <BusinessTaskSection
                    className="loyalty-enroll-card"
                    title="عضویت مشتری"
                    description="مشتری را در برنامه وفاداری فضای کاری عضو کنید."
                >
                    <form
                        onSubmit={enrollMember}
                        className="mt-4 flex flex-col gap-3 sm:flex-row"
                    >
                        <div className="min-w-0 flex-1">
                            <Label htmlFor="party-id">شناسه مشتری</Label>
                            <Input
                                id="party-id"
                                name="party_id"
                                inputMode="numeric"
                                required
                            />
                            <InputError message={errors.party_id} />
                        </div>
                        <Button type="submit" className="sm:mt-6">
                            عضویت در باشگاه
                        </Button>
                    </form>
                </BusinessTaskSection>

                <section
                    className="overflow-hidden rounded-xl border"
                    aria-label="اعضای باشگاه"
                    data-lenya-tour-target="loyalty-members"
                >
                    <div className="border-b p-5">
                        <h2 className="font-semibold">اعضای باشگاه</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            موجودی امتیاز از دفتر گردش ثبت‌شده و قابل پیگیری
                            به‌دست می‌آید.
                        </p>
                    </div>
                    <div
                        role="region"
                        aria-label="جدول اعضای باشگاه مشتریان؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[760px] text-right text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    {[
                                        'مشتری',
                                        'شماره عضویت',
                                        'سطح',
                                        'امتیاز',
                                        'کسب‌شده',
                                        'مصرف‌شده',
                                        'ارزش خرید',
                                        'وضعیت',
                                        'عملیات',
                                    ].map((label) => (
                                        <th key={label} className="px-3 py-3">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {members.data.map((member) => (
                                    <tr key={member.id}>
                                        <td className="px-3 py-3">
                                            <div className="font-medium">
                                                {member.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {member.phone ??
                                                    member.email ??
                                                    'اطلاعات تماس ثبت نشده'}
                                            </div>
                                        </td>
                                        <td className="px-3 py-3">
                                            <Link
                                                className="underline underline-offset-4"
                                                href={
                                                    '/workspaces/' +
                                                    workspace.id +
                                                    '/loyalty/members/' +
                                                    member.id
                                                }
                                                prefetch
                                            >
                                                {member.member_number}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-3">
                                            {member.tier_name ?? 'بدون سطح'}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {member.points_balance.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {member.lifetime_points_earned.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {member.lifetime_points_redeemed.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {member.lifetime_spend}
                                        </td>
                                        <td className="px-3 py-3">
                                            {member.status === 'active'
                                                ? 'فعال'
                                                : 'غیرفعال'}
                                        </td>
                                        <td className="px-3 py-3">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.patch(
                                                        '/workspaces/' +
                                                            workspace.id +
                                                            '/loyalty/memberships/' +
                                                            member.id +
                                                            '/status',
                                                        {
                                                            status:
                                                                member.status ===
                                                                'active'
                                                                    ? 'inactive'
                                                                    : 'active',
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {member.status === 'active'
                                                    ? 'غیرفعال‌سازی'
                                                    : 'فعال‌سازی'}
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                                {!members.data.length ? (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="p-8 text-center text-muted-foreground"
                                        >
                                            هنوز عضوی ثبت نشده است.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                    <nav
                        aria-label="صفحه‌بندی اعضا"
                        className="flex flex-wrap gap-2 p-4"
                    >
                        {members.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                    className="rounded-md border px-3 py-2 text-xs"
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="rounded-md border px-3 py-2 text-xs text-muted-foreground"
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ),
                        )}
                    </nav>
                </section>
            </div>
        </>
    );
}
