import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
    members: { data: Member[]; links: { url: string | null; label: string; active: boolean }[] };
    summary: { members: number; pointsEarned: number; pointsSpent: number };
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

type TierForm = {
    code: string;
    name: string;
    minimum_points: string;
    minimum_lifetime_spend: string;
    sort_order: string;
    is_active: boolean;
};

export default function LoyaltyIndex({ workspace, program, tiers, members, summary, errors = {}, flash }: Props) {
    const programForm = useForm<ProgramForm>({
        name: program?.name ?? 'باشگاه مشتریان',
        points_per_base_amount: String(program?.points_per_base_amount ?? 1),
        base_amount: program?.base_amount ?? '100000.0000',
        point_value_amount: program?.point_value_amount ?? '0.0000',
        currency: program?.currency ?? 'IRR',
        points_expire_days: program?.points_expire_days ? String(program.points_expire_days) : '',
        is_active: program?.is_active ?? false,
    });

    const tierForm = useForm<TierForm>({
        code: '',
        name: '',
        minimum_points: '0',
        minimum_lifetime_spend: '0.0000',
        sort_order: String(tiers.length),
        is_active: true,
    });

    const membershipForm = useForm({ party_id: '' });

    function submitProgram(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        programForm.patch('/workspaces/' + workspace.id + '/loyalty/program', { preserveScroll: true });
    }

    function submitTier(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        tierForm.transform((data) => ({
            ...data,
            points_per_base_amount: undefined,
            minimum_points: Number(data.minimum_points),
            minimum_lifetime_spend: data.minimum_lifetime_spend || '0.0000',
            sort_order: Number(data.sort_order),
        })).post('/workspaces/' + workspace.id + '/loyalty/tiers', {
            preserveScroll: true,
            onSuccess: () => tierForm.reset('code', 'name', 'minimum_points', 'minimum_lifetime_spend'),
        });
    }

    function enrollMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        membershipForm.transform((data) => ({ party_id: Number(data.party_id) }))
            .post('/workspaces/' + workspace.id + '/loyalty/memberships', {
                preserveScroll: true,
                onSuccess: () => membershipForm.reset(),
            });
    }

    return (
        <>
            <Head title={'باشگاه مشتریان ـ ' + workspace.name} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header>
                    <h1 className="text-2xl font-bold">باشگاه مشتریان و وفاداری</h1>
                    <p className="mt-1 text-sm text-muted-foreground">{workspace.name}</p>
                </header>

                {flash?.success ? <p role="status" aria-live="polite" className="rounded-lg border bg-muted/40 p-3 text-sm">{flash.success}</p> : null}

                <section className="grid gap-3 sm:grid-cols-3">
                    <article className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">اعضای فعال</p><p className="mt-2 text-2xl font-semibold">{summary.members.toLocaleString('fa-IR')}</p></article>
                    <article className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">امتیازهای صادرشده</p><p className="mt-2 text-2xl font-semibold">{summary.pointsEarned.toLocaleString('fa-IR')}</p></article>
                    <article className="rounded-xl border p-4"><p className="text-sm text-muted-foreground">امتیازهای مصرف یا اصلاح‌شده</p><p className="mt-2 text-2xl font-semibold">{summary.pointsSpent.toLocaleString('fa-IR')}</p></article>
                </section>

                <div className="grid gap-5 xl:grid-cols-2">
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">قوانین امتیازدهی</h2>
                        <p className="mt-1 text-sm text-muted-foreground">امتیاز فقط پس از قطعی‌شدن فروش ثبت می‌شود.</p>
                        <form onSubmit={submitProgram} className="mt-4 grid gap-3 sm:grid-cols-2">
                            <div className="sm:col-span-2"><Label htmlFor="loyalty-name">نام برنامه</Label><Input id="loyalty-name" {...programForm.register('name')} /></div>
                            <div><Label htmlFor="loyalty-rate">امتیاز برای مبلغ پایه</Label><Input id="loyalty-rate" type="number" min="1" {...programForm.register('points_per_base_amount')} /><InputError message={programForm.errors.points_per_base_amount ?? errors.points_per_base_amount} /></div>
                            <div><Label htmlFor="loyalty-base">مبلغ پایه</Label><Input id="loyalty-base" inputMode="decimal" {...programForm.register('base_amount')} /><InputError message={programForm.errors.base_amount ?? errors.base_amount} /></div>
                            <div><Label htmlFor="loyalty-point-value">ارزش پولی هر امتیاز</Label><Input id="loyalty-point-value" inputMode="decimal" {...programForm.register('point_value_amount')} /><InputError message={programForm.errors.point_value_amount ?? errors.point_value_amount} /></div>
                            <div><Label htmlFor="loyalty-currency">ارز</Label><Input id="loyalty-currency" maxLength={3} {...programForm.register('currency')} /></div>
                            <div><Label htmlFor="loyalty-expiry">انقضا به روز (اختیاری)</Label><Input id="loyalty-expiry" type="number" min="1" {...programForm.register('points_expire_days')} /></div>
                            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={programForm.data.is_active} onChange={(event) => programForm.setData('is_active', event.target.checked)} /> فعال‌سازی برنامه</label>
                            <div className="sm:col-span-2"><Button type="submit" disabled={programForm.processing}>ذخیره قوانین</Button></div>
                        </form>
                    </section>

                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">تعریف سطح مشتری</h2>
                        <p className="mt-1 text-sm text-muted-foreground">سطح با امتیاز و سابقه خرید تعیین می‌شود.</p>
                        <form onSubmit={submitTier} className="mt-4 grid gap-3 sm:grid-cols-2">
                            <div><Label htmlFor="tier-code">کد سطح</Label><Input id="tier-code" {...tierForm.register('code')} /><InputError message={tierForm.errors.code} /></div>
                            <div><Label htmlFor="tier-name">نام سطح</Label><Input id="tier-name" {...tierForm.register('name')} /><InputError message={tierForm.errors.name} /></div>
                            <div><Label htmlFor="tier-points">حداقل امتیاز</Label><Input id="tier-points" type="number" min="0" {...tierForm.register('minimum_points')} /></div>
                            <div><Label htmlFor="tier-spend">حداقل سابقه خرید</Label><Input id="tier-spend" inputMode="decimal" {...tierForm.register('minimum_lifetime_spend')} /></div>
                            <div className="sm:col-span-2"><Button type="submit" variant="outline" disabled={tierForm.processing}>افزودن سطح</Button></div>
                        </form>
                        <div className="mt-4 divide-y rounded-lg border">
                            {tiers.length ? tiers.map((tier) => <div key={tier.id} className="flex items-center justify-between gap-3 p-3 text-sm"><span className="font-medium">{tier.name}</span><span className="text-muted-foreground">{tier.minimum_points.toLocaleString('fa-IR')} امتیاز · {tier.minimum_lifetime_spend}</span></div>) : <p className="p-4 text-sm text-muted-foreground">هنوز سطحی تعریف نشده است.</p>}
                        </div>
                    </section>
                </div>

                <section className="rounded-xl border p-5">
                    <h2 className="font-semibold">عضویت مشتری</h2>
                    <p className="mt-1 text-sm text-muted-foreground">شناسه مشتری را از دفتر طرف‌حساب‌های همین فضای کاری وارد کنید.</p>
                    <form onSubmit={enrollMember} className="mt-4 flex flex-col gap-3 sm:flex-row">
                        <div className="min-w-0 flex-1"><Label htmlFor="party-id">شناسه مشتری</Label><Input id="party-id" inputMode="numeric" {...membershipForm.register('party_id')} /><InputError message={membershipForm.errors.party_id} /></div>
                        <Button type="submit" disabled={membershipForm.processing} className="sm:mt-6">عضویت در باشگاه</Button>
                    </form>
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-5"><h2 className="font-semibold">اعضای باشگاه</h2><p className="mt-1 text-sm text-muted-foreground">موجودی امتیاز از دفتر گردش ثبت‌شده و قابل پیگیری به‌دست می‌آید.</p></div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[760px] text-right text-sm">
                            <thead className="bg-muted/50"><tr>{['مشتری', 'شماره عضویت', 'سطح', 'امتیاز', 'کسب‌شده', 'مصرف‌شده', 'ارزش خرید', 'وضعیت'].map((label) => <th key={label} className="px-3 py-3">{label}</th>)}</tr></thead>
                            <tbody className="divide-y">
                                {members.data.map((member) => <tr key={member.id}>
                                    <td className="px-3 py-3"><div className="font-medium">{member.name}</div><div className="text-xs text-muted-foreground">{member.phone ?? member.email ?? 'اطلاعات تماس ثبت نشده'}</div></td>
                                    <td className="px-3 py-3">{member.member_number}</td><td className="px-3 py-3">{member.tier_name ?? 'بدون سطح'}</td>
                                    <td className="px-3 py-3 tabular-nums">{member.points_balance.toLocaleString('fa-IR')}</td><td className="px-3 py-3 tabular-nums">{member.lifetime_points_earned.toLocaleString('fa-IR')}</td>
                                    <td className="px-3 py-3 tabular-nums">{member.lifetime_points_redeemed.toLocaleString('fa-IR')}</td><td className="px-3 py-3 tabular-nums">{member.lifetime_spend}</td><td className="px-3 py-3">{member.status === 'active' ? 'فعال' : 'غیرفعال'}</td>
                                </tr>)}
                                {!members.data.length ? <tr><td colSpan={8} className="p-8 text-center text-muted-foreground">هنوز عضوی ثبت نشده است.</td></tr> : null}
                            </tbody>
                        </table>
                    </div>
                    <nav aria-label="صفحه‌بندی اعضا" className="flex flex-wrap gap-2 p-4">{members.links.map((link, index) => link.url ? <a key={index} href={link.url} aria-current={link.active ? 'page' : undefined} className="rounded-md border px-3 py-2 text-xs" dangerouslySetInnerHTML={{ __html: link.label }} /> : <span key={index} className="rounded-md border px-3 py-2 text-xs text-muted-foreground" dangerouslySetInnerHTML={{ __html: link.label }} />)}</nav>
                </section>
            </main>
        </>
    );
}
