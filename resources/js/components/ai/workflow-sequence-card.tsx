import { useEffect, useState } from 'react';
import {
    CheckCircle2,
    Circle,
    LoaderCircle,
    RefreshCw,
    ShieldCheck,
    XCircle,
} from 'lucide-react';

import { AiApiError, aiClient } from '@/lib/ai/client';

type WorkflowStep = {
    id: string;
    key: string;
    sequence: number;
    title: string;
    tool_key: string;
    status: string;
};

type WorkflowImpact = {
    label: string;
    value: string;
};

type WorkflowActionPreview = {
    id: string;
    snapshot_hash: string;
    status: string;
    title: string;
    summary: string;
    risk: string;
    impact: WorkflowImpact[];
};

type WorkflowCurrentStep = {
    id: string;
    key: string;
    sequence: number;
    title: string;
    status: string;
    can_retry: boolean;
    action_preview: WorkflowActionPreview | null;
};

type WorkflowState = {
    workflow_id: string;
    status: string;
    steps_total: number;
    steps_completed: number;
    steps: WorkflowStep[];
    current_step: WorkflowCurrentStep | null;
    failure_code?: string;
    completed_at?: string;
    cancelled_at?: string;
    completed_effects_reversed: boolean;
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function asWorkflow(value: unknown): WorkflowState | null {
    if (
        !isRecord(value) ||
        typeof value.workflow_id !== 'string' ||
        typeof value.status !== 'string' ||
        !Array.isArray(value.steps)
    ) {
        return null;
    }

    return value as unknown as WorkflowState;
}

function statusLabel(status: string): string {
    const labels: Record<string, string> = {
        preparing: 'در حال آماده‌سازی',
        awaiting_step_approval: 'در انتظار تأیید این مرحله',
        awaiting_step_execution: 'تأیید شده؛ آماده اجرا',
        executing: 'در حال اجرا',
        completed: 'تکمیل‌شده',
        failed: 'متوقف‌شده برای بررسی',
        cancelled: 'لغوشده',
        waiting: 'در انتظار',
        pending_approval: 'در انتظار تأیید',
        approved: 'تأیید شده',
    };

    return labels[status] ?? status;
}

export default function WorkflowSequenceCard({
    workflowId,
}: {
    workflowId: string;
}) {
    const [workflow, setWorkflow] = useState<WorkflowState | null>(null);
    const [reviewed, setReviewed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function refresh(): Promise<void> {
        const response = await aiClient.getWorkflow<unknown>(workflowId);
        const state = asWorkflow(response);
        if (!state) {
            throw new AiApiError(
                'ساختار وضعیت گردش‌کار از سرور معتبر نیست.',
                502,
                'invalid_workflow_state',
            );
        }
        setWorkflow(state);
        setReviewed(false);
    }

    useEffect(() => {
        let active = true;
        setBusy(true);
        setError(null);

        void aiClient
            .getWorkflow<unknown>(workflowId)
            .then((response) => {
                if (!active) {
                    return;
                }
                const state = asWorkflow(response);
                if (!state) {
                    throw new AiApiError(
                        'ساختار وضعیت گردش‌کار از سرور معتبر نیست.',
                        502,
                        'invalid_workflow_state',
                    );
                }
                setWorkflow(state);
            })
            .catch((reason: unknown) => {
                if (!active) {
                    return;
                }
                setError(
                    reason instanceof AiApiError
                        ? reason.message
                        : 'وضعیت گردش‌کار دریافت نشد.',
                );
            })
            .finally(() => {
                if (active) {
                    setBusy(false);
                }
            });

        return () => {
            active = false;
        };
    }, [workflowId]);

    async function approveAndExecute(): Promise<void> {
        const current = workflow?.current_step;
        const action = current?.action_preview;

        if (!workflow || !current || !reviewed || busy) {
            return;
        }

        if (current.status === 'pending_approval' && !action) {
            setError('پیش‌نمایش مرحله در دسترس نیست؛ وضعیت را تازه‌سازی کنید.');
            return;
        }

        if (current.status === 'failed' && !current.can_retry) {
            setError('این مرحله قابل تلاش دوباره نیست؛ یک گردش‌کار تازه بسازید.');
            return;
        }

        setBusy(true);
        setError(null);

        try {
            if (current.status === 'pending_approval') {
                const approved = asWorkflow(
                    await aiClient.approveWorkflowStep(
                        workflow.workflow_id,
                        current.id,
                        action!.snapshot_hash,
                    ),
                );

                if (!approved || approved.current_step?.status !== 'approved') {
                    throw new AiApiError(
                        'تأیید مستقل مرحله از سوی سرور ثبت نشد.',
                        409,
                        'workflow_step_approval_failed',
                    );
                }

                setWorkflow(approved);
            }

            const executed = asWorkflow(
                await aiClient.executeWorkflowStep(
                    workflow.workflow_id,
                    current.id,
                ),
            );

            if (!executed) {
                throw new AiApiError(
                    'پاسخ اجرای مرحله معتبر نیست.',
                    502,
                    'invalid_workflow_execution',
                );
            }

            setWorkflow(executed);
            setReviewed(false);
        } catch (reason) {
            setError(
                reason instanceof AiApiError
                    ? reason.message
                    : 'اجرای این مرحله تأیید نشد؛ وضعیت را دوباره از سرور دریافت کنید.',
            );
        } finally {
            setBusy(false);
        }
    }

    async function cancelWorkflow(): Promise<void> {
        if (
            !workflow ||
            busy ||
            ['completed', 'cancelled'].includes(workflow.status)
        ) {
            return;
        }

        setBusy(true);
        setError(null);

        try {
            const response = asWorkflow(
                await aiClient.cancelWorkflow(workflow.workflow_id),
            );
            if (!response) {
                throw new AiApiError(
                    'پاسخ لغو گردش‌کار معتبر نیست.',
                    502,
                    'invalid_workflow_cancel',
                );
            }
            setWorkflow(response);
            setReviewed(false);
        } catch (reason) {
            setError(
                reason instanceof AiApiError
                    ? reason.message
                    : 'لغو گردش‌کار انجام نشد.',
            );
        } finally {
            setBusy(false);
        }
    }

    const current = workflow?.current_step ?? null;
    const action = current?.action_preview ?? null;
    const canProceed =
        current !== null &&
        (current.status === 'pending_approval' ||
            current.status === 'approved' ||
            (current.status === 'failed' && current.can_retry));

    return (
        <section
            className="mt-4 rounded-xl border border-primary/20 bg-muted/30 p-4"
            aria-label="گردش‌کار چندمرحله‌ای"
            dir="rtl"
        >
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="font-semibold">گردش‌کار چندمرحله‌ای شعله</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {workflow
                            ? workflow.steps_completed.toLocaleString('fa-IR') +
                              ' از ' +
                              workflow.steps_total.toLocaleString('fa-IR') +
                              ' مرحله تکمیل شده'
                            : 'در حال دریافت وضعیت مراحل'}
                    </p>
                </div>
                {workflow ? (
                    <span className="rounded-full border px-2.5 py-1 text-xs">
                        {statusLabel(workflow.status)}
                    </span>
                ) : null}
            </div>

            {workflow ? (
                <ol className="mt-3 space-y-2">
                    {workflow.steps.map((step) => (
                        <li
                            key={step.id}
                            className="flex items-center gap-2 text-sm"
                        >
                            {step.status === 'completed' ? (
                                <CheckCircle2
                                    aria-hidden="true"
                                    className="size-4 shrink-0 text-emerald-600"
                                />
                            ) : step.status === 'failed' ||
                              step.status === 'cancelled' ? (
                                <XCircle
                                    aria-hidden="true"
                                    className="size-4 shrink-0 text-destructive"
                                />
                            ) : step.id === current?.id ? (
                                <LoaderCircle
                                    aria-hidden="true"
                                    className="size-4 shrink-0 animate-spin text-primary"
                                />
                            ) : (
                                <Circle
                                    aria-hidden="true"
                                    className="size-4 shrink-0 text-muted-foreground"
                                />
                            )}
                            <span className="min-w-0 flex-1">{step.title}</span>
                            <span className="text-xs text-muted-foreground">
                                {statusLabel(step.status)}
                            </span>
                        </li>
                    ))}
                </ol>
            ) : null}

            {current ? (
                <div className="mt-4 rounded-lg border bg-background p-3">
                    <div className="flex items-start gap-2">
                        <ShieldCheck
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0 text-primary"
                        />
                        <div className="min-w-0">
                            <p className="text-sm font-semibold">
                                مرحله {current.sequence.toLocaleString('fa-IR')}
                                : {current.title}
                            </p>
                            {action?.summary ? (
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    {action.summary}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    {action?.impact.length ? (
                        <dl className="mt-3 grid gap-2 sm:grid-cols-2">
                            {action.impact.map((item, index) => (
                                <div
                                    key={item.label + '-' + index}
                                    className="rounded-md bg-muted/60 p-2"
                                >
                                    <dt className="text-xs text-muted-foreground">
                                        {item.label}
                                    </dt>
                                    <dd className="mt-1 text-sm font-medium">
                                        {item.value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    ) : null}

                    {canProceed ? (
                        <>
                            <label className="mt-3 flex cursor-pointer items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={reviewed}
                                    onChange={(event) =>
                                        setReviewed(event.target.checked)
                                    }
                                    className="mt-1 size-4 accent-primary"
                                />
                                <span>
                                    جزئیات همین مرحله را بررسی کرده‌ام و اجرای
                                    مستقل آن را تأیید می‌کنم.
                                </span>
                            </label>
                            <button
                                type="button"
                                onClick={() => void approveAndExecute()}
                                disabled={!reviewed || busy}
                                className="mt-3 inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {busy ? (
                                    <LoaderCircle
                                        aria-hidden="true"
                                        className="size-4 animate-spin"
                                    />
                                ) : current.status === 'failed' ? (
                                    <RefreshCw
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                ) : (
                                    <CheckCircle2
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                )}
                                {current.status === 'failed'
                                    ? 'تلاش دوباره'
                                    : current.status === 'approved'
                                      ? 'اجرای مرحله تأییدشده'
                                      : 'تأیید و اجرای این مرحله'}
                            </button>
                        </>
                    ) : (
                        <p
                            className="mt-3 text-xs text-muted-foreground"
                            role="status"
                        >
                            وضعیت این مرحله: {statusLabel(current.status)}
                        </p>
                    )}
                </div>
            ) : workflow?.status === 'completed' ? (
                <p
                    className="mt-3 text-sm text-emerald-700 dark:text-emerald-300"
                    role="status"
                >
                    همه مراحل با تأیید جداگانه تکمیل شدند.
                </p>
            ) : workflow?.status === 'cancelled' ? (
                <p className="mt-3 text-sm text-muted-foreground" role="status">
                    گردش‌کار لغو شد؛ عملیات مراحل تکمیل‌شده به‌صورت خودکار
                    بازگردانده نمی‌شوند.
                </p>
            ) : workflow?.status === 'failed' ? (
                <p className="mt-3 text-sm text-destructive" role="status">
                    گردش‌کار در مرحله جاری متوقف شده است. وضعیت و مجوزها را بررسی
                    کنید.
                </p>
            ) : null}

            {workflow &&
            !['completed', 'cancelled'].includes(workflow.status) ? (
                <button
                    type="button"
                    onClick={() => void cancelWorkflow()}
                    disabled={busy || workflow.status === 'executing'}
                    className="mt-3 min-h-9 rounded-lg border px-3 py-1.5 text-xs font-medium text-muted-foreground disabled:cursor-not-allowed disabled:opacity-50"
                >
                    لغو ادامه گردش‌کار
                </button>
            ) : null}

            <button
                type="button"
                onClick={() =>
                    void refresh().catch((reason: unknown) =>
                        setError(
                            reason instanceof AiApiError
                                ? reason.message
                                : 'تازه‌سازی وضعیت انجام نشد.',
                        ),
                    )
                }
                disabled={busy}
                className="mt-3 mr-2 inline-flex min-h-9 items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium disabled:opacity-50"
            >
                <RefreshCw aria-hidden="true" className="size-3.5" />
                تازه‌سازی وضعیت
            </button>

            {error ? (
                <p className="mt-3 text-sm text-destructive" role="alert">
                    {error}
                </p>
            ) : null}
            <p className="mt-3 text-xs text-muted-foreground">
                هر مرحله پس از بررسی دوباره مجوز و داده‌های فعلی اجرا می‌شود. لغو
                ادامه مسیر، اثر مراحل تکمیل‌شده را برنمی‌گرداند.
            </p>
        </section>
    );
}
