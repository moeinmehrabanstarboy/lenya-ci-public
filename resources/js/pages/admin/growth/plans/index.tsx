import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AppLayout from '@/layouts/app-layout';

type AvailableModule = { key: string; label: string };
type PlanConfiguration = {
    id: number;
    code: string;
    name: string;
    isActive: boolean;
    isPublished: boolean;
    businessWorkspaceLimit: number | null;
    memberLimit: number | null;
    branchLimit: number | null;
    modules: string[];
    activeSubscriptions: number;
    pendingPayments: number;
    isProtected: boolean;
};
type Props = {
    plans: PlanConfiguration[];
    availableModules: AvailableModule[];
};

function PlanQuotaCard({
    plan,
    availableModules,
}: {
    plan: PlanConfiguration;
    availableModules: AvailableModule[];
}) {
    const form = useForm({
        business_workspace_limit: plan.businessWorkspaceLimit?.toString() ?? '',
        workspace_members_limit: plan.memberLimit?.toString() ?? '',
        workspace_branches_limit: plan.branchLimit?.toString() ?? '',
        modules: [...plan.modules],
    });

    function toggleModule(key: string, checked: boolean) {
        const next = new Set(form.data.modules);
        if (checked) next.add(key);
        else next.delete(key);
        form.setData('modules', Array.from(next));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (plan.isProtected || form.processing) return;

        form.patch('/admin/growth/plans/' + plan.id + '/quotas', {
            preserveScroll: true,
        });
    }

    return (
        <article className="space-y-5 rounded-2xl border bg-card p-5 shadow-sm sm:p-6">
            <header className="admin-growth-page-header flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-muted-foreground">
                        {plan.code}
                    </p>
                    <h2 className="mt-1 text-xl font-black">{plan.name}</h2>
                    <div className="mt-2 flex flex-wrap gap-2 text-xs">
                        <span className="rounded-full border px-2.5 py-1">
                            {plan.isPublished ? 'منتشرشده' : 'پیش‌نویس'}
                        </span>
                        <span className="rounded-full border px-2.5 py-1">
                            {plan.isActive ? 'فعال' : 'غیرفعال'}
                        </span>
                    </div>
                </div>
                <div className="rounded-xl bg-muted/60 px-3 py-2 text-left text-xs">
                    <p className="font-semibold tabular-nums">
                        {plan.activeSubscriptions.toLocaleString('fa-IR')}
                    </p>
                    <p className="text-muted-foreground">اشتراک فعال</p>
                    <p className="mt-2 font-semibold tabular-nums">
                        {plan.pendingPayments.toLocaleString('fa-IR')}
                    </p>
                    <p className="text-muted-foreground">پرداخت در جریان</p>
                </div>
            </header>

            {plan.isProtected && (
                <div
                    className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-sm leading-7"
                    role="status"
                >
                    این تعریف تا پایان اشتراک‌های فعال یا تعیین تکلیف پرداخت‌های
                    در جریان قفل است تا شرایط مالی و ظرفیت کاربران فعلی تغییر
                    نکند.
                </div>
            )}

            <form onSubmit={submit} className="space-y-5">
                <div className="grid gap-4 sm:grid-cols-3">
                    <label className="grid gap-2 text-sm font-medium">
                        ظرفیت فضای کسب‌وکاری
                        <input
                            required
                            type="number"
                            min="1"
                            max="10000"
                            value={form.data.business_workspace_limit}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                form.setData(
                                    'business_workspace_limit',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                            ظرفیت مشترک تجاری، صنعتی و پیمانکاری
                        </span>
                        {form.errors.business_workspace_limit && (
                            <span className="text-xs text-destructive">
                                {form.errors.business_workspace_limit}
                            </span>
                        )}
                    </label>

                    <label className="grid gap-2 text-sm font-medium">
                        سقف اعضای تیم
                        <input
                            type="number"
                            min="1"
                            max="100000"
                            value={form.data.workspace_members_limit}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                form.setData(
                                    'workspace_members_limit',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                            خالی بماند تا زمانی که سیاست آن مشخص شود
                        </span>
                        {form.errors.workspace_members_limit && (
                            <span className="text-xs text-destructive">
                                {form.errors.workspace_members_limit}
                            </span>
                        )}
                    </label>

                    <label className="grid gap-2 text-sm font-medium">
                        سقف شعب
                        <input
                            type="number"
                            min="1"
                            max="10000"
                            value={form.data.workspace_branches_limit}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                form.setData(
                                    'workspace_branches_limit',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                            خالی بماند تا زمانی که سیاست آن مشخص شود
                        </span>
                        {form.errors.workspace_branches_limit && (
                            <span className="text-xs text-destructive">
                                {form.errors.workspace_branches_limit}
                            </span>
                        )}
                    </label>
                </div>

                <fieldset className="space-y-3">
                    <legend className="text-sm font-bold">
                        ماژول‌های مجاز در این پلن
                    </legend>
                    <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {availableModules.map((module) => (
                            <label
                                key={module.key}
                                className="flex min-h-11 items-center gap-3 rounded-lg border px-3 py-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={form.data.modules.includes(
                                        module.key,
                                    )}
                                    disabled={plan.isProtected}
                                    onChange={(event) =>
                                        toggleModule(
                                            module.key,
                                            event.target.checked,
                                        )
                                    }
                                    className="size-4 accent-primary"
                                />
                                <span>{module.label}</span>
                            </label>
                        ))}
                    </div>
                    {form.errors.modules && (
                        <p className="text-xs text-destructive">
                            {form.errors.modules}
                        </p>
                    )}
                    {form.errors['modules.0'] && (
                        <p className="text-xs text-destructive">
                            {form.errors['modules.0']}
                        </p>
                    )}
                </fieldset>

                {(form.errors as Record<string, string | undefined>).plan && (
                    <p className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive">
                        {
                            (form.errors as Record<string, string | undefined>)
                                .plan
                        }
                    </p>
                )}

                <footer className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <p className="text-xs leading-6 text-muted-foreground">
                        قیمت‌گذاری، شناسه‌های درگاه و انتشار پلن در این بخش تغییر
                        نمی‌کنند.
                    </p>
                    <button
                        type="submit"
                        disabled={plan.isProtected || form.processing}
                        className="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {form.processing
                            ? 'در حال ذخیره…'
                            : 'ذخیره ظرفیت و ماژول‌ها'}
                    </button>
                </footer>
            </form>
        </article>
    );
}

export default function GrowthPlans({ plans, availableModules }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'رشد لنیا', href: '/admin/growth' },
                { title: 'پلن‌ها و ظرفیت‌ها', href: '/admin/growth/plans' },
            ]}
        >
            <Head title="مدیریت ظرفیت پلن‌ها | Lenya" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--plans space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-sm font-bold tracking-widest text-[var(--lenya-color-success)]">
                            LENYA BILLING / PLAN CONTROL
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            مدیریت پلن‌ها و ظرفیت‌ها
                        </h1>
                        <p className="mt-2 max-w-3xl text-sm leading-7 text-muted-foreground">
                            ظرفیت مشترک فضاهای کسب‌وکاری و دسترسی ماژول‌ها را از
                            یک مرجع مرکزی مدیریت کنید. هر پلن برای فضاهای تجاری،
                            صنعتی و پیمانکاری از همین سهمیه استفاده می‌کند.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm"
                    >
                        بازگشت به مرکز رشد
                    </Link>
                </header>

                <section className="rounded-2xl border bg-muted/30 p-4 text-sm leading-7">
                    تغییر تعریف یک پلن دارای مشترک فعال یا پرداخت در جریان مسدود
                    است. برای حفظ شرایط کاربران فعلی، تعریف پلن فعال بدون مسیر
                    نسخه‌بندی تغییر نمی‌کند. سقف اعضا و شعب تا زمان تصویب سیاست
                    تجاری اختیاری باقی می‌ماند. این صفحه قیمت یا شناسه درگاه
                    تولید نمی‌کند و Enterprise را منتشر نمی‌کند.
                </section>

                <section className="grid gap-5 xl:grid-cols-2">
                    {plans.map((plan) => (
                        <PlanQuotaCard
                            key={plan.id}
                            plan={plan}
                            availableModules={availableModules}
                        />
                    ))}
                </section>
            </div>
        </AppLayout>
    );
}
