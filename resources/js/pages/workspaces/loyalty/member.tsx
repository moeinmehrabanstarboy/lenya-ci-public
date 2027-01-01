import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { Button } from '@/components/ui/button';
import { formatPersianDateTime } from '@/lib/persian-calendar';

type Member = {
    id: number;
    member_number: string;
    status: string;
    points_balance: number;
    lifetime_points_earned: number;
    lifetime_points_redeemed: number;
    lifetime_spend: string;
    joined_at: string;
    name: string;
    phone: string | null;
    email: string | null;
    tier_name: string | null;
};
type LedgerEntry = {
    id: number;
    entry_type: string;
    points_delta: number;
    balance_after: number;
    source_type: string;
    source_id: number | null;
    idempotency_key: string;
    expires_at: string | null;
    occurred_at: string;
};
type Redemption = {
    id: number;
    points_cost: number;
    discount_amount: string;
    currency: string;
    redeemed_at: string;
    reward_name: string | null;
};
type Props = {
    workspace: { id: number; name: string };
    member: Member;
    ledger: {
        data: LedgerEntry[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    redemptions: Redemption[];
};

const entryLabels: Record<string, string> = {
    earned: 'امتیاز خرید',
    campaign_bonus: 'هدیه کمپین',
    redemption: 'مصرف امتیاز',
    return_reversal: 'اصلاح مرجوعی',
    return_restore: 'برگشت امتیاز مصرف‌شده',
    expiry: 'انقضای امتیاز',
};

export default function LoyaltyMember({
    workspace,
    member,
    ledger,
    redemptions,
}: Props) {
    return (
        <>
            <Head title={'تاریخچه وفاداری ـ ' + member.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--loyalty-member mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>پروفایل باشگاه مشتری</>}
                    description={
                        <>
                            {member.name} · {member.member_number} ·{' '}
                            {workspace.name}
                        </>
                    }
                    backAction={
                        <>
                            <Button asChild type="button" variant="outline">
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/loyalty'
                                    }
                                >
                                    بازگشت به باشگاه
                                </Link>
                            </Button>
                        </>
                    }
                    dataTourTarget="loyalty-member-overview"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {member.phone ?? 'بدون تلفن'} ·{' '}
                                {member.email ?? 'بدون ایمیل'}
                            </p>
                        </div>
                    </div>
                </PageContextHeader>

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    aria-label="خلاصه وضعیت عضو"
                    data-lenya-tour-target="loyalty-member-metrics"
                >
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">
                            موجودی امتیاز
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {member.points_balance.toLocaleString('fa-IR')}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">
                            کل امتیاز کسب‌شده
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {member.lifetime_points_earned.toLocaleString(
                                'fa-IR',
                            )}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">
                            امتیاز مصرف‌شده خالص
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {member.lifetime_points_redeemed.toLocaleString(
                                'fa-IR',
                            )}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">
                            ارزش خرید خالص
                        </p>
                        <p className="mt-2 text-2xl font-semibold">
                            {member.lifetime_spend}
                        </p>
                    </article>
                </section>

                <section
                    className="overflow-hidden rounded-xl border"
                    aria-label="دفتر گردش امتیاز"
                    data-lenya-tour-target="loyalty-member-activity"
                >
                    <div className="border-b p-4">
                        <h2 className="font-semibold">دفتر گردش امتیاز</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            تمام کسب، مصرف، اصلاح و انقضا به‌صورت رکورد مستقل
                            نگهداری می‌شود.
                        </p>
                    </div>
                    <div
                        role="region"
                        aria-label="جدول گردش امتیاز عضو؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[820px] text-right text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    {[
                                        'نوع تراکنش',
                                        'تغییر امتیاز',
                                        'مانده بعد از تراکنش',
                                        'منبع',
                                        'شناسه منبع',
                                        'انقضا',
                                        'تاریخ',
                                    ].map((label) => (
                                        <th key={label} className="px-3 py-3">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {ledger.data.map((entry) => (
                                    <tr key={entry.id}>
                                        <td className="px-3 py-3">
                                            {entryLabels[entry.entry_type] ??
                                                entry.entry_type}
                                        </td>
                                        <td
                                            className={
                                                'px-3 py-3 font-semibold tabular-nums ' +
                                                (entry.points_delta < 0
                                                    ? 'text-destructive'
                                                    : 'text-foreground')
                                            }
                                        >
                                            {entry.points_delta > 0 ? '+' : ''}
                                            {entry.points_delta.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {entry.balance_after.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="px-3 py-3">
                                            {entry.source_type}
                                        </td>
                                        <td className="px-3 py-3">
                                            {entry.source_id ?? '—'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {entry.expires_at
                                                ? formatPersianDateTime(
                                                      entry.expires_at,
                                                  )
                                                : 'بدون انقضا'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {formatPersianDateTime(
                                                entry.occurred_at,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {!ledger.data.length ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="p-8 text-center text-muted-foreground"
                                        >
                                            هنوز گردش امتیازی ثبت نشده است.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                    <nav
                        aria-label="صفحه‌بندی گردش امتیاز"
                        className="flex flex-wrap gap-2 p-4"
                    >
                        {ledger.links.map((link, index) =>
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

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">مصرف پاداش‌ها</h2>
                    </div>
                    <div className="divide-y">
                        {redemptions.map((item) => (
                            <div
                                key={item.id}
                                className="flex flex-wrap items-center justify-between gap-2 p-4 text-sm"
                            >
                                <div>
                                    <p className="font-medium">
                                        {item.reward_name ?? 'تخفیف امتیازی'}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatPersianDateTime(
                                            item.redeemed_at,
                                        )}
                                    </p>
                                </div>
                                <div className="text-left">
                                    <p>
                                        {item.points_cost.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        امتیاز
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.discount_amount} {item.currency}
                                    </p>
                                </div>
                            </div>
                        ))}
                        {!redemptions.length ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                هنوز پاداشی مصرف نشده است.
                            </p>
                        ) : null}
                    </div>
                </section>
            </div>
        </>
    );
}
