import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import WorkspaceIntegrationHealthController from '@/actions/App/Http/Controllers/Workspaces/WorkspaceIntegrationHealthController';
import WorkspaceCommerceSettlementController from '@/actions/App/Http/Controllers/Workspaces/WorkspaceCommerceSettlementController';
import type { ReactNode } from 'react';
import {
    ArrowLeft,
    Banknote,
    CalendarDays,
    CheckCircle2,
    Clock3,
    FileText,
    Link2,
    ReceiptText,
} from 'lucide-react';

type Batch = {
    id: number;
    provider: string;
    provider_account_reference: string | null;
    settlement_reference: string;
    payout_reference: string | null;
    branch_id: number | null;
    financial_account_id: number;
    financial_account_name: string;
    period_start: string;
    period_end: string;
    currency: string;
    gross_total: string;
    discount_total: string;
    fee_total: string;
    refund_total: string;
    adjustment_total: string;
    net_payout: string;
    line_count: number;
    matched_source_line_count: number;
    unmatched_source_line_count: number;
    bank_payout_matched: boolean;
    imported_at: string;
};

type Props = {
    workspace: { id: number; name: string };
    summary: {
        batch_count: number;
        unmatched_source_lines: number;
        unlinked_payouts: number;
    };
    batches: Batch[];
};

function Amount({ value, currency }: { value: string; currency: string }) {
    return (
        <span className="font-semibold tabular-nums" dir="ltr">
            {value}{' '}
            <span className="text-xs font-normal text-muted-foreground">
                {currency}
            </span>
        </span>
    );
}

function Metric({
    label,
    value,
    icon,
}: {
    label: string;
    value: number;
    icon: ReactNode;
}) {
    return (
        <div className="rounded-2xl border bg-card p-4">
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                {icon}
                {label}
            </div>
            <p className="mt-2 text-2xl font-semibold tabular-nums">
                {value.toLocaleString('fa-IR')}
            </p>
        </div>
    );
}

export default function CommerceSettlements({
    workspace,
    summary,
    batches,
}: Props) {
    return (
        <>
            <Head title={'تسویه کانال‌های فروش — ' + workspace.name} />
            <main
                dir="rtl"
                className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8"
            >
                <PageContextHeader
                                    title={<>تطبیق تسویه کانال‌های فروش</>}
                                    description={<>شواهد تسویه Provider با فروش، بازپرداخت و واریز
                                                بانکی تطبیق داده می‌شوند. ثبت این شواهد به‌تنهایی
                                                سند درآمد یا هزینهٔ جدید ایجاد نمی‌کند.</>}
                                    eyebrow={<>{workspace.name}</>}
                                    actions={<>
                <div className="flex items-start gap-3">
                                        <div className="rounded-2xl border bg-muted p-3">
                                            <ReceiptText className="size-5" />
                                        </div>
                                        <div>
                                            
                                            
                                            
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                خلاصه مربوط به کل دامنهٔ دسترسی شماست؛ فهرست
                                                جزئیات، ۱۰۰ بستهٔ اخیر را نمایش می‌دهد.
                                            </p>
                                        </div>
                                    </div>
                                    <Link
                                        href={WorkspaceIntegrationHealthController.index.url({
                                            workspace: workspace.id,
                                        })}
                                        className="inline-flex h-10 items-center gap-2 rounded-xl border px-3 text-sm transition hover:bg-muted"
                                    >
                                        <ArrowLeft className="size-4" />
                                        سلامت اتصال‌ها
                                    </Link>
                </>}
                                ></PageContextHeader>

                <section className="grid gap-3 sm:grid-cols-3">
                    <Metric
                        label="بسته‌های تسویه"
                        value={summary.batch_count}
                        icon={<FileText className="size-4" />}
                    />
                    <Metric
                        label="ریزخط‌های نیازمند تطبیق"
                        value={summary.unmatched_source_lines}
                        icon={<Clock3 className="size-4" />}
                    />
                    <Metric
                        label="واریزهای لینک‌نشده"
                        value={summary.unlinked_payouts}
                        icon={<Banknote className="size-4" />}
                    />
                </section>

                {batches.length === 0 ? (
                    <section className="rounded-2xl border border-dashed bg-card p-8 text-center">
                        <ReceiptText className="mx-auto size-8 text-muted-foreground" />
                        <h2 className="mt-3 font-semibold">
                            هنوز بستهٔ تسویه‌ای وارد نشده است
                        </h2>
                        <p className="mx-auto mt-2 max-w-xl text-sm leading-6 text-muted-foreground">
                            پس از اتصال تأییدشدهٔ Provider و دریافت گزارش تسویه،
                            بسته‌ها در این بخش ثبت می‌شوند. تا پیش از اتصال واقعی،
                            وضعیت سرویس به‌عنوان متصل فرض نمی‌شود.
                        </p>
                    </section>
                ) : (
                    <section className="space-y-3">
                        {batches.map((batch) => (
                            <article
                                key={batch.id}
                                className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2
                                                className="font-semibold"
                                                dir="ltr"
                                            >
                                                {batch.provider}
                                            </h2>
                                            <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
                                                #{batch.id}
                                            </span>
                                        </div>
                                        <p
                                            className="mt-1 text-sm break-all text-muted-foreground"
                                            dir="ltr"
                                        >
                                            {batch.settlement_reference}
                                        </p>
                                        <p className="mt-2 flex items-center gap-2 text-xs text-muted-foreground">
                                            <CalendarDays className="size-3.5" />
                                            {batch.period_start} تا{' '}
                                            {batch.period_end}
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-start gap-1">
                                        <span className="text-xs text-muted-foreground">
                                            خالص تسویه
                                        </span>
                                        <Amount
                                            value={batch.net_payout}
                                            currency={batch.currency}
                                        />
                                        <span className="text-xs text-muted-foreground">
                                            {batch.financial_account_name}
                                        </span>
                                    </div>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <div className="rounded-xl bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            فروش ناخالص
                                        </p>
                                        <div className="mt-1">
                                            <Amount
                                                value={batch.gross_total}
                                                currency={batch.currency}
                                            />
                                        </div>
                                    </div>
                                    <div className="rounded-xl bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            کارمزد
                                        </p>
                                        <div className="mt-1">
                                            <Amount
                                                value={batch.fee_total}
                                                currency={batch.currency}
                                            />
                                        </div>
                                    </div>
                                    <div className="rounded-xl bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            بازپرداخت
                                        </p>
                                        <div className="mt-1">
                                            <Amount
                                                value={batch.refund_total}
                                                currency={batch.currency}
                                            />
                                        </div>
                                    </div>
                                    <div className="rounded-xl bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            تعدیلات
                                        </p>
                                        <div className="mt-1">
                                            <Amount
                                                value={batch.adjustment_total}
                                                currency={batch.currency}
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-3">
                                    <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                                        <span>
                                            {batch.line_count.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            ریزخط
                                        </span>
                                        <span>
                                            {batch.matched_source_line_count.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            تطبیق‌شده
                                        </span>
                                        <span>
                                            {batch.unmatched_source_line_count.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            باقی‌مانده
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <Link
                                            href={WorkspaceCommerceSettlementController.show.url(
                                                {
                                                    workspace: workspace.id,
                                                    batch: batch.id,
                                                },
                                            )}
                                            className="inline-flex h-9 items-center rounded-xl border px-3 text-xs font-medium transition hover:bg-muted"
                                        >
                                            جزئیات و تطبیق
                                        </Link>
                                        <span
                                            className={
                                                batch.bank_payout_matched
                                                    ? 'inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs text-emerald-700 dark:text-emerald-300'
                                                    : 'inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2.5 py-1 text-xs text-amber-700 dark:text-amber-300'
                                            }
                                        >
                                            {batch.bank_payout_matched ? (
                                                <CheckCircle2 className="size-3.5" />
                                            ) : (
                                                <Link2 className="size-3.5" />
                                            )}
                                            {batch.bank_payout_matched
                                                ? 'واریز بانکی لینک شده'
                                                : 'واریز بانکی لینک نشده'}
                                        </span>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </section>
                )}
            </main>
        </>
    );
}
