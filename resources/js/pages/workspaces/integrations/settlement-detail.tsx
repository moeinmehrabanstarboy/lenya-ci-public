import { Head, Link, router } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import WorkspaceCommerceSettlementController from '@/actions/App/Http/Controllers/Workspaces/WorkspaceCommerceSettlementController';
import WorkspaceIntegrationHealthController from '@/actions/App/Http/Controllers/Workspaces/WorkspaceIntegrationHealthController';
import {
    ArrowLeft,
    Banknote,
    CheckCircle2,
    CircleAlert,
    FileText,
    Link2,
    ReceiptText,
} from 'lucide-react';

type Candidate = {
    id: number;
    source_reference: string;
    amount?: string;
    currency?: string;
    total_amount?: string;
    matched_amount?: string;
    remaining_amount?: string;
};

type Line = {
    id: number;
    line_number: number;
    line_type: 'sale' | 'refund' | 'chargeback' | 'fee' | 'adjustment';
    line_reference: string | null;
    external_order_reference: string | null;
    gross_amount: string;
    discount_amount: string;
    fee_amount: string;
    refund_amount: string;
    adjustment_amount: string;
    net_amount: string;
    matched: boolean;
    match: null | {
        id: number;
        source_type: string;
        source_reference: string;
        amount: string;
        sale_order_id: number | null;
        credit_note_id: number | null;
        credit_note_refund_id: number | null;
        matched_at: string | null;
    };
    sale_candidates: Candidate[];
    credit_note_candidates: Candidate[];
    refund_record_candidates: Candidate[];
};

type Props = {
    workspace: { id: number; name: string };
    batch: {
        id: number;
        provider: string;
        settlement_reference: string;
        payout_reference: string | null;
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
        imported_at: string;
    };
    lines: Line[];
    bank_match: null | {
        match_id: number;
        bank_transaction_id: number;
        transaction_date: string;
        amount: string;
        currency: string;
        external_reference: string | null;
    };
    bank_candidates: Array<{
        id: number;
        transaction_date: string;
        amount: string;
        currency: string;
        external_reference: string | null;
        description: string | null;
    }>;
    can_manage: boolean;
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

function lineTypeLabel(type: Line['line_type']) {
    return {
        sale: 'فروش',
        refund: 'بازپرداخت',
        chargeback: 'برگشت وجه',
        fee: 'کارمزد',
        adjustment: 'تعدیل',
    }[type];
}

export default function SettlementDetail({
    workspace,
    batch,
    lines,
    bank_match,
    bank_candidates,
    can_manage,
}: Props) {
    const postMatch = (url: string, payload: Record<string, number>) => {
        router.post(url, payload, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <>
            <Head title={'جزئیات تسویه ' + batch.settlement_reference} />
            <main
                dir="rtl"
                className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8"
            >
                <PageContextHeader
                                    title={<>جزئیات و تطبیق تسویه</>}
                                    description={<>{batch.settlement_reference}</>}
                                    eyebrow={<>{workspace.name} · {batch.provider}</>}
                                    actions={<>
                <div className="flex items-start gap-3">
                                        <div className="rounded-2xl border bg-muted p-3">
                                            <ReceiptText className="size-5" />
                                        </div>
                                        
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Link
                                            href={WorkspaceIntegrationHealthController.index.url(
                                                {
                                                    workspace: workspace.id,
                                                },
                                            )}
                                            className="inline-flex h-10 items-center gap-2 rounded-xl border px-3 text-sm transition hover:bg-muted"
                                        >
                                            سلامت اتصال‌ها
                                        </Link>
                                        <Link
                                            href={WorkspaceCommerceSettlementController.index.url(
                                                {
                                                    workspace: workspace.id,
                                                },
                                            )}
                                            className="inline-flex h-10 items-center gap-2 rounded-xl border px-3 text-sm transition hover:bg-muted"
                                        >
                                            <ArrowLeft className="size-4" />
                                            فهرست تسویه‌ها
                                        </Link>
                                    </div>
                </>}
                                ></PageContextHeader>

                <section className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <p className="text-xs text-muted-foreground">
                            حساب بانکی
                        </p>
                        <p className="mt-1 font-medium">
                            {batch.financial_account_name}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            دوره تسویه
                        </p>
                        <p className="mt-1 text-sm tabular-nums" dir="ltr">
                            {batch.period_start} — {batch.period_end}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            فروش ناخالص
                        </p>
                        <p className="mt-1">
                            <Amount
                                value={batch.gross_total}
                                currency={batch.currency}
                            />
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            خالص واریز
                        </p>
                        <p className="mt-1 text-lg">
                            <Amount
                                value={batch.net_payout}
                                currency={batch.currency}
                            />
                        </p>
                    </div>
                </section>

                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <FileText className="size-4" />
                            ریزخط‌های Provider
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            {lines.length.toLocaleString('fa-IR')} ریزخط
                        </span>
                    </div>

                    {lines.map((line) => (
                        <article
                            key={line.id}
                            className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="rounded-lg bg-muted px-2 py-1 text-xs tabular-nums">
                                            #{line.line_number}
                                        </span>
                                        <h3 className="font-semibold">
                                            {lineTypeLabel(line.line_type)}
                                        </h3>
                                        {line.line_reference ? (
                                            <span
                                                className="text-xs text-muted-foreground"
                                                dir="ltr"
                                            >
                                                {line.line_reference}
                                            </span>
                                        ) : null}
                                    </div>
                                    {line.external_order_reference ? (
                                        <p
                                            className="mt-2 text-xs text-muted-foreground"
                                            dir="ltr"
                                        >
                                            {line.external_order_reference}
                                        </p>
                                    ) : null}
                                </div>
                                <div className="text-left">
                                    <p className="text-xs text-muted-foreground">
                                        مبلغ خالص ریزخط
                                    </p>
                                    <Amount
                                        value={line.net_amount}
                                        currency={batch.currency}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-2 text-sm sm:grid-cols-4">
                                <div className="rounded-xl bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        ناخالص
                                    </p>
                                    <Amount
                                        value={line.gross_amount}
                                        currency={batch.currency}
                                    />
                                </div>
                                <div className="rounded-xl bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        تخفیف
                                    </p>
                                    <Amount
                                        value={line.discount_amount}
                                        currency={batch.currency}
                                    />
                                </div>
                                <div className="rounded-xl bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        کارمزد
                                    </p>
                                    <Amount
                                        value={line.fee_amount}
                                        currency={batch.currency}
                                    />
                                </div>
                                <div className="rounded-xl bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        بازپرداخت
                                    </p>
                                    <Amount
                                        value={line.refund_amount}
                                        currency={batch.currency}
                                    />
                                </div>
                            </div>

                            {line.matched && line.match ? (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3">
                                    <div className="flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-300">
                                        <CheckCircle2 className="size-4" />
                                        تطبیق ثبت‌شده · {line.match.source_type}
                                    </div>
                                    <div className="text-sm" dir="ltr">
                                        {line.match.source_reference} ·{' '}
                                        {line.match.amount} {batch.currency}
                                    </div>
                                </div>
                            ) : line.line_type === 'sale' ||
                              line.line_type === 'refund' ||
                              line.line_type === 'chargeback' ? (
                                <div className="space-y-3 border-t pt-3">
                                    <div className="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-300">
                                        <CircleAlert className="size-4" />
                                        این ریزخط هنوز به سند محلی متصل نشده
                                        است.
                                    </div>

                                    {line.line_type === 'sale' ? (
                                        <div className="space-y-2">
                                            {line.sale_candidates.length ? (
                                                line.sale_candidates.map(
                                                    (candidate) => (
                                                        <div
                                                            key={candidate.id}
                                                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3"
                                                        >
                                                            <div className="text-sm">
                                                                <p className="font-medium">
                                                                    سفارش فروش #
                                                                    {
                                                                        candidate.id
                                                                    }
                                                                </p>
                                                                <p
                                                                    className="mt-1 text-xs text-muted-foreground"
                                                                    dir="ltr"
                                                                >
                                                                    {
                                                                        candidate.source_reference
                                                                    }
                                                                </p>
                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                    مانده قابل
                                                                    تطبیق:{' '}
                                                                    <Amount
                                                                        value={
                                                                            candidate.remaining_amount ??
                                                                            '0.0000'
                                                                        }
                                                                        currency={
                                                                            batch.currency
                                                                        }
                                                                    />
                                                                </p>
                                                            </div>
                                                            {can_manage ? (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        postMatch(
                                                                            WorkspaceCommerceSettlementController.matchSaleLine.url(
                                                                                {
                                                                                    workspace:
                                                                                        workspace.id,
                                                                                    batch: batch.id,
                                                                                    line: line.id,
                                                                                },
                                                                            ),
                                                                            {
                                                                                sale_order_id:
                                                                                    candidate.id,
                                                                            },
                                                                        )
                                                                    }
                                                                    className="inline-flex h-9 items-center rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground transition hover:opacity-90"
                                                                >
                                                                    تطبیق سفارش
                                                                </button>
                                                            ) : null}
                                                        </div>
                                                    ),
                                                )
                                            ) : (
                                                <p className="text-xs text-muted-foreground">
                                                    سفارش نهایی‌شده‌ای با شناسه
                                                    مبدأ، ارز و مانده سازگار
                                                    پیدا نشد.
                                                </p>
                                            )}
                                        </div>
                                    ) : (
                                        <div className="grid gap-3 lg:grid-cols-2">
                                            <div className="space-y-2">
                                                <p className="text-sm font-medium">
                                                    اعتبارنامه با بازپرداخت فوری
                                                </p>
                                                {line.credit_note_candidates
                                                    .length ? (
                                                    line.credit_note_candidates.map(
                                                        (candidate) => (
                                                            <div
                                                                key={
                                                                    candidate.id
                                                                }
                                                                className="flex items-center justify-between gap-2 rounded-xl border p-3"
                                                            >
                                                                <div className="text-sm">
                                                                    اعتبارنامه #
                                                                    {
                                                                        candidate.id
                                                                    }
                                                                    <p
                                                                        className="text-xs text-muted-foreground"
                                                                        dir="ltr"
                                                                    >
                                                                        {
                                                                            candidate.source_reference
                                                                        }
                                                                    </p>
                                                                </div>
                                                                {can_manage ? (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            postMatch(
                                                                                WorkspaceCommerceSettlementController.matchCreditNoteRefundLine.url(
                                                                                    {
                                                                                        workspace:
                                                                                            workspace.id,
                                                                                        batch: batch.id,
                                                                                        line: line.id,
                                                                                    },
                                                                                ),
                                                                                {
                                                                                    credit_note_id:
                                                                                        candidate.id,
                                                                                },
                                                                            )
                                                                        }
                                                                        className="inline-flex h-9 items-center rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground"
                                                                    >
                                                                        تطبیق
                                                                    </button>
                                                                ) : null}
                                                            </div>
                                                        ),
                                                    )
                                                ) : (
                                                    <p className="text-xs text-muted-foreground">
                                                        اعتبارنامه نقدی با مبلغ
                                                        و ارز دقیق پیدا نشد.
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-2">
                                                <p className="text-sm font-medium">
                                                    سند بازپرداخت مستقل
                                                </p>
                                                {line.refund_record_candidates
                                                    .length ? (
                                                    line.refund_record_candidates.map(
                                                        (candidate) => (
                                                            <div
                                                                key={
                                                                    candidate.id
                                                                }
                                                                className="flex items-center justify-between gap-2 rounded-xl border p-3"
                                                            >
                                                                <div className="text-sm">
                                                                    بازپرداخت #
                                                                    {
                                                                        candidate.id
                                                                    }
                                                                    <p
                                                                        className="text-xs text-muted-foreground"
                                                                        dir="ltr"
                                                                    >
                                                                        {
                                                                            candidate.source_reference
                                                                        }
                                                                    </p>
                                                                </div>
                                                                {can_manage ? (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            postMatch(
                                                                                WorkspaceCommerceSettlementController.matchRefundRecordLine.url(
                                                                                    {
                                                                                        workspace:
                                                                                            workspace.id,
                                                                                        batch: batch.id,
                                                                                        line: line.id,
                                                                                    },
                                                                                ),
                                                                                {
                                                                                    refund_record_id:
                                                                                        candidate.id,
                                                                                },
                                                                            )
                                                                        }
                                                                        className="inline-flex h-9 items-center rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground"
                                                                    >
                                                                        تطبیق
                                                                    </button>
                                                                ) : null}
                                                            </div>
                                                        ),
                                                    )
                                                ) : (
                                                    <p className="text-xs text-muted-foreground">
                                                        سند بازپرداخت مستقل با
                                                        مبلغ و ارز دقیق پیدا
                                                        نشد.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            ) : null}
                        </article>
                    ))}
                </section>

                <section className="space-y-3 rounded-2xl border bg-card p-4 sm:p-5">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Banknote className="size-4" />
                            تطبیق واریز بانکی
                        </h2>
                        {bank_match ? (
                            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs text-emerald-700 dark:text-emerald-300">
                                <CheckCircle2 className="size-3.5" />
                                لینک شده
                            </span>
                        ) : (
                            <span className="text-xs text-muted-foreground">
                                در انتظار تطبیق
                            </span>
                        )}
                    </div>

                    {bank_match ? (
                        <div className="rounded-xl border p-3 text-sm">
                            <p className="font-medium">
                                تراکنش بانکی #{bank_match.bank_transaction_id}
                            </p>
                            <p className="mt-1 text-muted-foreground" dir="ltr">
                                {bank_match.transaction_date} ·{' '}
                                {bank_match.external_reference ?? 'بدون مرجع'}
                            </p>
                            <p className="mt-2">
                                <Amount
                                    value={bank_match.amount}
                                    currency={bank_match.currency}
                                />
                            </p>
                        </div>
                    ) : bank_candidates.length ? (
                        <div className="space-y-2">
                            {bank_candidates.map((candidate) => (
                                <div
                                    key={candidate.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3"
                                >
                                    <div className="text-sm">
                                        <p className="font-medium">
                                            تراکنش بانکی #{candidate.id}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {candidate.transaction_date} ·{' '}
                                            {candidate.description ??
                                                'بدون توضیح'}
                                        </p>
                                        {candidate.external_reference ? (
                                            <p
                                                className="text-xs text-muted-foreground"
                                                dir="ltr"
                                            >
                                                {candidate.external_reference}
                                            </p>
                                        ) : null}
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <Amount
                                            value={candidate.amount}
                                            currency={candidate.currency}
                                        />
                                        {can_manage ? (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    postMatch(
                                                        WorkspaceCommerceSettlementController.linkBankPayout.url(
                                                            {
                                                                workspace:
                                                                    workspace.id,
                                                                batch: batch.id,
                                                            },
                                                        ),
                                                        {
                                                            bank_transaction_id:
                                                                candidate.id,
                                                        },
                                                    )
                                                }
                                                className="inline-flex h-9 items-center gap-2 rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground transition hover:opacity-90"
                                            >
                                                <Link2 className="size-3.5" />
                                                لینک واریز
                                            </button>
                                        ) : null}
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            تراکنش بانکی با حساب، ارز، دوره، مبلغ و مرجع دقیق
                            این بسته پیدا نشد.
                        </p>
                    )}
                </section>
            </main>
        </>
    );
}
