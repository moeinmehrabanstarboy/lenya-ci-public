import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type DeletionRequest = {
    public_id: string;
    status: 'pending_review' | 'needs_resolution' | 'approved_for_deletion' | 'rejected';
    reason_code: string;
    requested_at: string | null;
    user: { id: number; name: string; email: string } | null;
    blockers: Record<string, boolean>;
};

type ReviewStatus = 'needs_resolution' | 'approved_for_deletion' | 'rejected';

type Props = { requests: DeletionRequest[] };

const statusLabels: Record<string, string> = {
    pending_review: 'در انتظار بررسی',
    needs_resolution: 'نیازمند تعیین تکلیف',
    approved_for_deletion: 'تأیید شده؛ منتظر اقدام کاربر',
    rejected: 'رد شده',
};

const blockerLabels: Record<string, string> = {
    account_disabled: 'حساب غیرفعال است و امکان تأیید حذف خودکار ندارد',
    tenant_membership_history: 'سابقه عضویت در سازمان',
    workspace_membership_history: 'سابقه عضویت در فضای کاری',
    branch_membership_history: 'سابقه عضویت در شعبه',
    tenant_ownership_or_creation: 'مالکیت یا ایجاد سازمان',
    account_missing: 'حساب کاربری در دسترس نیست',
};

function RequestCard({ item }: { item: DeletionRequest }) {
    const form = useForm<{ status: ReviewStatus; decision_code: string }>({
        status: 'needs_resolution',
        decision_code: 'retention_review_required',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        form.patch('/admin/identity/deletion-requests/' + item.public_id, {
            preserveScroll: true,
        });
    }

    const blockers = Object.entries(item.blockers)
        .filter(([, blocked]) => blocked)
        .map(([key]) => blockerLabels[key] ?? key);

    return (
        <article className="space-y-4 rounded-2xl border bg-card p-5 shadow-sm">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="font-bold">{item.user?.name ?? 'حساب نامشخص'}</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {item.user?.email ?? 'ایمیل در دسترس نیست'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground" dir="ltr">
                        {item.public_id}
                    </p>
                </div>
                <span className="rounded-full border px-3 py-1 text-xs font-medium">
                    {statusLabels[item.status] ?? item.status}
                </span>
            </header>

            <div className="rounded-xl bg-muted/40 p-3 text-sm">
                <p className="font-semibold">روابطی که پیش از حذف باید بررسی شوند</p>
                {blockers.length === 0 ? (
                    <p className="mt-2 text-muted-foreground">
                        مانع عضویت یا مالکیت فعالی در بررسی فعلی پیدا نشد؛
                        صلاحیت حذف باید هنگام اجرای نهایی دوباره بررسی شود.
                    </p>
                ) : (
                    <ul className="mt-2 list-inside list-disc space-y-1 text-muted-foreground">
                        {blockers.map((blocker) => (
                            <li key={blocker}>{blocker}</li>
                        ))}
                    </ul>
                )}
            </div>

            <form onSubmit={submit} className="grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                <label className="grid gap-1 text-sm">
                    تصمیم
                    <select
                        required
                        value={form.data.status}
                        onChange={(event) => {
                            const status = event.target.value as ReviewStatus;
                            form.setData({
                                status,
                                decision_code:
                                    status === 'approved_for_deletion'
                                        ? 'ready_for_self_service_deletion'
                                        : status === 'rejected'
                                          ? 'request_rejected'
                                          : 'retention_review_required',
                            });
                        }}
                        className="h-10 rounded-lg border bg-background px-3"
                    >
                        <option value="needs_resolution">نیازمند تعیین تکلیف</option>
                        <option value="approved_for_deletion">تأیید بررسی؛ ادامه فقط با اقدام خود کاربر</option>
                        <option value="rejected">رد درخواست</option>
                    </select>
                    {form.errors.status && (
                        <span className="text-xs text-destructive">{form.errors.status}</span>
                    )}
                </label>

                <label className="grid gap-1 text-sm">
                    دلیل تصمیم
                    <select
                        required
                        value={form.data.decision_code}
                        onChange={(event) => form.setData('decision_code', event.target.value)}
                        className="h-10 rounded-lg border bg-background px-3"
                    >
                        <option value="owner_transfer_required">انتقال مالکیت لازم است</option>
                        <option value="membership_review_required">بررسی عضویت‌ها لازم است</option>
                        <option value="retention_review_required">بررسی نگهداری سوابق لازم است</option>
                        <option value="identity_verification_required">احراز هویت تکمیلی لازم است</option>
                        <option value="not_eligible">شرایط حذف احراز نشد</option>
                        <option value="request_rejected">درخواست رد شد</option>
                        <option value="ready_for_self_service_deletion">آماده حذف توسط خود کاربر</option>
                    </select>
                    {form.errors.decision_code && (
                        <span className="text-xs text-destructive">{form.errors.decision_code}</span>
                    )}
                </label>

                <div className="flex items-end">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="h-10 rounded-lg border px-4 text-sm font-semibold transition hover:bg-muted disabled:opacity-50"
                    >
                        ثبت تصمیم
                    </button>
                </div>
                {form.errors && Object.entries(form.errors).some(([key]) => !['status', 'decision_code'].includes(key)) && (
                    <p className="text-xs text-destructive sm:col-span-3">
                        {Object.values(form.errors).find(Boolean)}
                    </p>
                )}
            </form>
        </article>
    );
}

export default function AccountDeletionRequestsIndex({ requests }: Props) {
    return (
        <>
            <Head title="درخواست‌های حذف حساب | مدیریت لنیا" />
            <main dir="rtl" className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold tracking-wider text-muted-foreground">
                            LENYA / IDENTITY GOVERNANCE
                        </p>
                        <h1 className="mt-2 text-2xl font-black sm:text-3xl">
                            درخواست‌های حذف حساب
                        </h1>
                        <p className="mt-2 max-w-3xl text-sm leading-7 text-muted-foreground">
                            پیش از هر تصمیم، مالکیت‌ها، عضویت‌ها و سوابق مشترک را بررسی کنید.
                            این صفحه حساب یا داده‌ای را حذف نمی‌کند؛ حذف نهایی فقط از مسیر
                            خود کاربر و پس از بررسی دوباره صلاحیت امکان‌پذیر است.
                        </p>
                    </div>
                    <a href="/admin" className="rounded-lg border px-4 py-2 text-sm">
                        بازگشت به مدیریت کل
                    </a>
                </header>

                {requests.length === 0 ? (
                    <div className="rounded-2xl border bg-card p-8 text-center">
                        <h2 className="font-semibold">درخواست فعالی برای بررسی وجود ندارد</h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            درخواست‌های جدید پس از ثبت توسط کاربران در این بخش نمایش داده می‌شوند.
                        </p>
                    </div>
                ) : (
                    <section className="space-y-4" aria-label="درخواست‌های قابل بررسی">
                        {requests.map((item) => (
                            <RequestCard key={item.public_id} item={item} />
                        ))}
                    </section>
                )}
            </main>
        </>
    );
}
