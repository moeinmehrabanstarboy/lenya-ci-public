import { useState } from 'react';
import {
    AlertTriangle,
    CheckCircle2,
    LoaderCircle,
    ShieldCheck,
} from 'lucide-react';

import { AiApiError, aiClient } from '@/lib/ai/client';
import type { AiActionPreview } from '@/lib/ai/types';

export default function ActionPreviewCard({
    preview,
}: {
    preview: AiActionPreview;
}) {
    const [reviewed, setReviewed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const risk = (preview.risk || 'medium').toLowerCase();
    const requiresStrongerApproval = risk !== 'low' && risk !== 'medium';

    async function approveAndExecute() {
        if (!reviewed || busy || requiresStrongerApproval) {
            return;
        }

        setBusy(true);
        setError(null);

        try {
            await aiClient.approveAction(String(preview.id));
            await aiClient.executeAction(String(preview.id));
            setResult('عملیات توسط سرور ثبت شد.');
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
                    {preview.impact.map((item) => (
                        <div
                            key={item.label}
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
                    این عملیات پرخطر است و باید از مسیر تأیید تقویتی سمت سرور
                    انجام شود.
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
                        disabled={!reviewed || busy || Boolean(result)}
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
