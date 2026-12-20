import { useEffect, useState } from 'react';
import {
    AlertTriangle,
    CheckCircle2,
    LoaderCircle,
    ShieldCheck,
} from 'lucide-react';

import { AiApiError, aiClient } from '@/lib/ai/client';
import type { AiActionPreview } from '@/lib/ai/types';
import WorkflowSequenceCard from '@/components/ai/workflow-sequence-card';

type UnknownRecord = Record<string, unknown>;

function isRecord(value: unknown): value is UnknownRecord {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function responseStatus(value: unknown): string {
    const root = isRecord(value) ? value : {};
    const action = isRecord(root.action) ? root.action : root;

    return typeof action.status === 'string' ? action.status : '';
}

export default function ActionPreviewCard({
    preview,
}: {
    preview: AiActionPreview;
}) {
    const [reviewed, setReviewed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [workflowId, setWorkflowId] = useState<string | null>(null);

    const risk = (preview.risk ?? '').toLowerCase();
    const knownRisk =
        risk === 'low' ||
        risk === 'medium' ||
        risk === 'high' ||
        risk === 'critical';
    const requiresStrongerApproval =
        !knownRisk || risk === 'high' || risk === 'critical';
    const snapshotHash = preview.snapshot_hash ?? '';
    const hasSnapshot =
        (typeof preview.id === 'string' || typeof preview.id === 'number') &&
        String(preview.id).trim() !== '' &&
        /^[a-f0-9]{64}$/.test(snapshotHash);
    useEffect(() => {
        if (preview.toolKey !== 'workflow.sequence.prepare' || !preview.id) {
            return;
        }

        let active = true;
        void aiClient
            .getAction<unknown>(String(preview.id))
            .then((action) => {
                if (active && responseStatus(action) === 'completed') {
                    setWorkflowId(String(preview.id));
                }
            })
            .catch(() => undefined);

        return () => {
            active = false;
        };
    }, [preview.id, preview.toolKey]);

    const canApprove =
        hasSnapshot &&
        preview.status === 'pending_approval' &&
        !requiresStrongerApproval;

    async function approveAndExecute() {
        if (!reviewed || busy || !canApprove || !preview.id) {
            return;
        }

        setBusy(true);
        setError(null);

        try {
            const approved = await aiClient.approveAction<unknown>(
                String(preview.id),
                snapshotHash,
            );

            if (responseStatus(approved) !== 'approved') {
                throw new AiApiError(
                    'سرور این پیش‌نمایش را تأیید نکرد؛ اجرای عملیات متوقف شد.',
                    409,
                    'approval_not_granted',
                );
            }

            const executed = await aiClient.executeAction<unknown>(
                String(preview.id),
                snapshotHash,
            );

            if (responseStatus(executed) !== 'completed') {
                throw new AiApiError(
                    'سرور عملیات را کامل‌شده اعلام نکرد. وضعیت را از سرور بررسی کنید.',
                    409,
                    'execution_not_completed',
                );
            }

            setResult('عملیات با وضعیت تکمیل‌شده از سرور تأیید شد.');
            if (preview.toolKey === 'workflow.sequence.prepare') {
                setWorkflowId(String(preview.id));
            }
        } catch (reason) {
            setError(
                reason instanceof AiApiError
                    ? reason.message
                    : 'اجرای عملیات تأیید نشد. وضعیت را از سرور بررسی کنید.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <section
            className="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/5 p-4"
            aria-label="پیش‌نمایش عملیات"
            dir="rtl"
        >
            <div className="flex items-start gap-3">
                <div className="rounded-lg bg-amber-500/10 p-2 text-amber-700 dark:text-amber-300">
                    <ShieldCheck aria-hidden="true" className="size-5" />
                </div>
                <div className="min-w-0 flex-1">
                    <p className="font-semibold">
                        {preview.title || 'پیش‌نمایش عملیات'}
                    </p>
                    {preview.summary ? (
                        <p className="mt-1 text-sm leading-6 text-muted-foreground">
                            {preview.summary}
                        </p>
                    ) : null}
                </div>
            </div>

            {preview.impact?.length ? (
                <dl className="mt-3 grid gap-2 sm:grid-cols-2">
                    {preview.impact.map((item, index) => (
                        <div
                            key={`${item.label}-${index}`}
                            className="rounded-lg bg-background/80 p-2"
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

            {requiresStrongerApproval ? (
                <p className="mt-3 flex items-start gap-2 text-sm text-amber-800 dark:text-amber-200">
                    <AlertTriangle
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    {knownRisk
                        ? 'این عملیات پرخطر است و به مسیر تأیید تقویتی نیاز دارد؛ اجرای مستقیم از این کارت غیرفعال است.'
                        : 'سطح ریسک این عملیات مشخص نیست؛ برای جلوگیری از اجرای ناایمن، تأیید از این کارت غیرفعال است.'}
                </p>
            ) : !hasSnapshot ? (
                <p
                    className="mt-3 text-sm text-amber-800 dark:text-amber-200"
                    role="status"
                >
                    این پیام هنوز شناسه عملیات و Snapshot معتبر سمت سرور ندارد؛
                    فقط پیش‌نمایش خواندنی است و قابل اجرا نیست.
                </p>
            ) : preview.status !== 'pending_approval' ? (
                <p className="mt-3 text-sm text-muted-foreground" role="status">
                    وضعیت عملیات «{preview.status || 'نامشخص'}» است و در انتظار
                    تأیید جدید نیست.
                </p>
            ) : (
                <>
                    <label className="mt-4 flex cursor-pointer items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={reviewed}
                            onChange={(event) =>
                                setReviewed(event.target.checked)
                            }
                            className="mt-1 size-4 accent-primary"
                        />
                        <span>
                            جزئیات و اثر این عملیات را بررسی کرده‌ام و درخواست
                            اجرای آن را دارم.
                        </span>
                    </label>
                    <button
                        type="button"
                        onClick={() => void approveAndExecute()}
                        disabled={
                            !reviewed || busy || !canApprove || Boolean(result)
                        }
                        className="mt-3 inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {busy ? (
                            <LoaderCircle
                                aria-hidden="true"
                                className="size-4 animate-spin"
                            />
                        ) : (
                            <CheckCircle2
                                aria-hidden="true"
                                className="size-4"
                            />
                        )}
                        تأیید و اجرای عملیات
                    </button>
                </>
            )}

            {workflowId ? (
                <WorkflowSequenceCard workflowId={workflowId} />
            ) : null}
            {result ? (
                <p
                    className="mt-3 text-sm text-emerald-700 dark:text-emerald-300"
                    role="status"
                >
                    {result}
                </p>
            ) : null}
            {error ? (
                <p className="mt-3 text-sm text-destructive" role="alert">
                    {error}
                </p>
            ) : null}
            <p className="mt-3 text-xs text-muted-foreground">
                تأیید رابط کاربری جایگزین کنترل مجوز و اعتبارسنجی مجدد سرور
                نیست.
            </p>
        </section>
    );
}
