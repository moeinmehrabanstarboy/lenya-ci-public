import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { formatCurrencyAmount } from '@/lib/finance';

type RateOption = {
    id: number;
    rate: string;
    effectiveOn: string;
    expiresOn: string | null;
    revision: number;
    source: string;
    sourceReference: string | null;
};

type LegacyEntry = {
    id: number;
    branchId: number | null;
    branchName: string | null;
    type: 'income' | 'expense';
    amount: string;
    currency: string;
    description: string;
    occurredAt: string;
    effectiveOn: string;
    rateOptions: RateOption[];
    suggestedRateId: number | null;
};

type Props = {
    workspace: { id: number; name: string };
    baseCurrency: string;
    timezone: string;
    entries: LegacyEntry[];
    hasMore: boolean;
    page: number;
    canManage: boolean;
    cutoff: string;
};

function sourceLabel(source: string): string {
    return (
        (
            {
                manual: 'ثبت دستی',
                central_bank_reference: 'مرجع بانک مرکزی',
                licensed_provider_reference: 'مرجع ارائه‌دهنده مجاز',
                contractual_reference: 'مرجع قراردادی',
            } as Record<string, string>
        )[source] ?? source
    );
}

function LegacyFxEntryCard({
    workspaceId,
    entry,
    canManage,
}: {
    workspaceId: number;
    entry: LegacyEntry;
    canManage: boolean;
}) {
    const [idempotencyKey] = useState(
        () =>
            'legacy-fx-' +
            entry.id +
            '-' +
            Math.random().toString(36).slice(2, 22),
    );
    const form = useForm({
        source_exchange_rate_id: entry.suggestedRateId
            ? String(entry.suggestedRateId)
            : '',
        reason: '',
        idempotency_key: idempotencyKey,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(
            '/workspaces/' + workspaceId + '/financial-legacy-fx/' + entry.id,
            { preserveScroll: true },
        );
    }

    return (
        <article className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <div className="font-semibold">
                        #{entry.id} ·{' '}
                        {entry.type === 'income' ? 'درآمد' : 'هزینه'} ·{' '}
                        {entry.currency}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {entry.description || 'بدون شرح'} ·{' '}
                        {entry.branchName || 'سطح Workspace'}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        تاریخ مؤثر: {entry.effectiveOn} · زمان ثبت:{' '}
                        {entry.occurredAt}
                    </p>
                </div>
                <div className="shrink-0 text-left font-semibold" dir="ltr">
                    {formatCurrencyAmount(entry.amount, entry.currency)}
                </div>
            </div>

            {canManage ? (
                <form
                    onSubmit={submit}
                    className="mt-4 grid gap-3 md:grid-cols-2"
                >
                    <label className="space-y-1 text-sm">
                        <span className="font-medium">
                            نرخ مرجع معتبر برای تاریخ ثبت
                        </span>
                        <select
                            className="h-10 w-full rounded-md border bg-background px-3"
                            value={form.data.source_exchange_rate_id}
                            onChange={(event) =>
                                form.setData(
                                    'source_exchange_rate_id',
                                    event.target.value,
                                )
                            }
                            required
                            disabled={
                                entry.rateOptions.length === 0 ||
                                form.processing
                            }
                        >
                            <option value="">انتخاب نرخ</option>
                            {entry.rateOptions.map((rate) => (
                                <option key={rate.id} value={String(rate.id)}>
                                    {rate.rate} · {rate.effectiveOn} · نسخه{' '}
                                    {rate.revision} · {sourceLabel(rate.source)}
                                    {rate.sourceReference
                                        ? ' · ' + rate.sourceReference
                                        : ''}
                                </option>
                            ))}
                        </select>
                        <InputError
                            message={form.errors.source_exchange_rate_id}
                        />
                    </label>

                    <label className="space-y-1 text-sm">
                        <span className="font-medium">
                            دلیل ثبت Snapshot اصلاحی
                        </span>
                        <input
                            className="h-10 w-full rounded-md border bg-background px-3"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            maxLength={255}
                            required
                            disabled={form.processing}
                            placeholder="مثلاً تکمیل نرخ تاریخی بر اساس مرجع ثبت‌شده"
                        />
                        <InputError message={form.errors.reason} />
                    </label>

                    <div className="flex flex-wrap items-center justify-between gap-3 md:col-span-2">
                        <p
                            className="text-xs text-muted-foreground"
                            role="status"
                        >
                            {entry.rateOptions.length > 0
                                ? 'نرخ انتخابی به سند تاریخی متصل و غیرقابل‌ویرایش خواهد شد.'
                                : 'برای این ارز و تاریخ، نرخ مرجع معتبر ثبت نشده است.'}
                        </p>
                        <Button
                            type="submit"
                            disabled={
                                !form.data.source_exchange_rate_id ||
                                form.processing ||
                                !form.data.reason.trim() ||
                                entry.rateOptions.length === 0
                            }
                        >
                            {form.processing
                                ? 'در حال ثبت…'
                                : 'ثبت Snapshot ارزی'}
                        </Button>
                    </div>
                    <InputError
                        message={
                            (
                                form.errors as unknown as Record<
                                    string,
                                    string | undefined
                                >
                            ).entry
                        }
                    />
                    <InputError message={form.errors.idempotency_key} />
                </form>
            ) : (
                <p
                    role="status"
                    className="mt-4 rounded-lg border border-dashed p-3 text-sm text-muted-foreground"
                >
                    دسترسی شما فقط مشاهده است؛ برای ثبت Snapshot اصلاحی به مجوز
                    مدیریت مالی در سطح Workspace نیاز دارید.
                </p>
            )}
        </article>
    );
}

export default function FinancialLegacyFxPage(props: Props) {
    return (
        <>
            <Head title={'تکمیل نرخ ارز تاریخی ـ ' + props.workspace.name} />
            <main dir="rtl" className="mx-auto max-w-6xl space-y-6 p-4 md:p-8">
                <PageContextHeader
                                    title={<>تکمیل Snapshot ارز ثبت‌های تاریخی</>}
                                    description={<>{props.workspace.name} · ارز مبنا{' '}
                                            {props.baseCurrency} · منطقه زمانی {props.timezone}</>}
                                    backAction={<>
                <Link
                                        href={
                                            '/workspaces/' +
                                            props.workspace.id +
                                            '/financial-reports'
                                        }
                                        className="text-sm text-muted-foreground hover:underline"
                                    >
                                        بازگشت به گزارش مالی
                                    </Link>
                </>}
                                >
                                    <div className="space-y-3">
                <p className="max-w-4xl text-sm leading-7 text-muted-foreground">
                                        این فرایند دفترکل قطعی را تغییر نمی‌دهد. نرخ باید از جدول
                                        نرخ‌های ثبت‌شده همین Workspace و معتبر برای تاریخ سند
                                        انتخاب شود؛ Snapshot فقط به‌صورت الحاقی ثبت می‌شود. اسناد
                                        واقع در دوره حسابداری بسته برای بازنویسی پذیرفته نمی‌شوند
                                        و باید در دوره باز با سند تعدیلی اصلاح شوند.
                                    </p>
                                    </div>
                                </PageContextHeader>

                <BusinessTaskSection
                    title="ثبت‌های ارزی فاقد Snapshot"
                    description="فقط ثبت‌های درآمد/هزینه تاریخی، غیرمعکوس و واقع در دوره باز نمایش داده می‌شوند."
                >
                    {props.entries.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            ثبت تاریخی واجد شرایطی برای تکمیل Snapshot وجود
                            ندارد.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {props.entries.map((entry) => (
                                <LegacyFxEntryCard
                                    key={entry.id}
                                    workspaceId={props.workspace.id}
                                    entry={entry}
                                    canManage={props.canManage}
                                />
                            ))}
                        </div>
                    )}
                </BusinessTaskSection>

                {props.hasMore || props.page > 1 ? (
                    <nav
                        aria-label="صفحه‌بندی ثبت‌های تاریخی"
                        className="flex items-center justify-between gap-3"
                    >
                        {props.page > 1 ? (
                            <Link
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-legacy-fx?page=' +
                                    (props.page - 1)
                                }
                                preserveScroll
                                className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                            >
                                موارد قبلی
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span className="text-xs text-muted-foreground">
                            صفحه {props.page}
                        </span>
                        {props.hasMore ? (
                            <Link
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-legacy-fx?page=' +
                                    (props.page + 1)
                                }
                                preserveScroll
                                className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                            >
                                موارد بعدی
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>
                ) : null}
                <p className="text-xs text-muted-foreground">
                    تعریف Legacy در این نسخه: ثبت ایجادشده پیش از {props.cutoff}{' '}
                    UTC که هنوز Snapshot تبدیل ارز ندارد.
                </p>
            </main>
        </>
    );
}
