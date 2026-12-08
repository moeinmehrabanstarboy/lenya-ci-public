import { useEffect, useMemo, useState } from 'react';
import { Eye, LoaderCircle, Save } from 'lucide-react';

import { aiClient } from '@/lib/ai/client';
import type { AiFormDraft } from '@/lib/ai/types';

type FormValue = string | number | boolean;

export default function FormDraftCard({ draft }: { draft: AiFormDraft }) {
    const initialValues = useMemo(
        () =>
            Object.fromEntries(
                draft.fields.map((field) => [
                    field.key,
                    field.value ?? (field.type === 'checkbox' ? false : ''),
                ]),
            ) as Record<string, FormValue>,
        [draft.fields],
    );
    const [values, setValues] = useState<Record<string, FormValue>>(initialValues);
    const [busy, setBusy] = useState<'save' | 'preview' | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        setValues(initialValues);
    }, [initialValues]);

    const missingFields = useMemo(
        () =>
            draft.fields.filter((field) => {
                if (!field.required) {
                    return false;
                }
                const value = values[field.key];
                return value === undefined || value === null || value === '' ||
                    (typeof value === 'string' && value.trim() === '');
            }),
        [draft.fields, values],
    );

    async function saveDraft(preview: boolean) {
        if (busy) {
            return;
        }

        setBusy(preview ? 'preview' : 'save');
        setNotice(null);
        setError(null);

        try {
            await aiClient.updateFormDraft(String(draft.id), values);
            if (preview) {
                await aiClient.previewFormDraft(String(draft.id));
                setNotice('پیش‌نمایش برای بررسی سمت سرور ارسال شد.');
            } else {
                setNotice('پیش‌نویس ذخیره شد؛ هنوز هیچ عملیاتی ثبت نشده است.');
            }
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'ذخیره پیش‌نویس انجام نشد.',
            );
        } finally {
            setBusy(null);
        }
    }

    function updateValue(key: string, value: FormValue) {
        setValues((current) => ({ ...current, [key]: value }));
    }

    return (
        <section className="mt-4 rounded-xl border bg-card p-4" dir="rtl" aria-label="فرم تعاملی">
            <div>
                <h3 className="font-semibold">{draft.title}</h3>
                {draft.description ? (
                    <p className="mt-1 text-sm text-muted-foreground">{draft.description}</p>
                ) : null}
            </div>

            <div className="mt-4 grid gap-3">
                {draft.fields.map((field) => {
                    const value = values[field.key] ?? '';

                    return (
                        <div key={field.key} className="grid gap-1.5">
                            <label htmlFor={`ai-field-${draft.id}-${field.key}`} className="text-sm font-medium">
                                {field.label}
                                {field.required ? <span className="text-destructive"> *</span> : null}
                            </label>

                            {field.type === 'textarea' ? (
                                <textarea
                                    id={`ai-field-${draft.id}-${field.key}`}
                                    value={String(value)}
                                    onChange={(event) => updateValue(field.key, event.target.value)}
                                    disabled={field.readOnly}
                                    placeholder={field.placeholder}
                                    rows={3}
                                    className="min-h-20 w-full resize-y rounded-lg border bg-background px-3 py-2 text-sm"
                                />
                            ) : field.type === 'select' ? (
                                <select
                                    id={`ai-field-${draft.id}-${field.key}`}
                                    value={String(value)}
                                    onChange={(event) => updateValue(field.key, event.target.value)}
                                    disabled={field.readOnly}
                                    className="min-h-10 w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">انتخاب کنید</option>
                                    {(field.options ?? []).map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            ) : field.type === 'checkbox' ? (
                                <label className="flex min-h-10 items-center gap-2 rounded-lg border px-3">
                                    <input
                                        id={`ai-field-${draft.id}-${field.key}`}
                                        type="checkbox"
                                        checked={Boolean(value)}
                                        onChange={(event) => updateValue(field.key, event.target.checked)}
                                        disabled={field.readOnly}
                                        className="size-4 accent-primary"
                                    />
                                    <span className="text-sm">{field.label}</span>
                                </label>
                            ) : (
                                <input
                                    id={`ai-field-${draft.id}-${field.key}`}
                                    type={field.type === 'number' || field.type === 'date' ? field.type : 'text'}
                                    value={String(value)}
                                    onChange={(event) =>
                                        updateValue(
                                            field.key,
                                            field.type === 'number' && event.target.value !== ''
                                                ? Number(event.target.value)
                                                : event.target.value,
                                        )
                                    }
                                    disabled={field.readOnly}
                                    placeholder={field.placeholder}
                                    className="min-h-10 w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                />
                            )}

                            {field.error || draft.validationErrors?.[field.key] ? (
                                <p className="text-xs text-destructive">
                                    {field.error || draft.validationErrors?.[field.key]}
                                </p>
                            ) : null}
                        </div>
                    );
                })}
            </div>

            {missingFields.length > 0 ? (
                <p className="mt-3 text-sm text-amber-700 dark:text-amber-300">
                    {missingFields.length.toLocaleString('fa-IR')} فیلد ضروری هنوز تکمیل نشده است.
                </p>
            ) : null}
            {draft.missingFields?.length ? (
                <p className="mt-2 text-xs text-muted-foreground">
                    موارد ناقص سمت سرور: {draft.missingFields.join('، ')}
                </p>
            ) : null}

            <div className="mt-4 flex flex-wrap gap-2">
                <button
                    type="button"
                    onClick={() => void saveDraft(false)}
                    disabled={Boolean(busy)}
                    className="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium disabled:opacity-50"
                >
                    {busy === 'save' ? (
                        <LoaderCircle className="size-4 animate-spin" />
                    ) : (
                        <Save className="size-4" />
                    )}
                    ذخیره پیش‌نویس
                </button>
                <button
                    type="button"
                    onClick={() => void saveDraft(true)}
                    disabled={Boolean(busy) || missingFields.length > 0}
                    className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                >
                    {busy === 'preview' ? (
                        <LoaderCircle className="size-4 animate-spin" />
                    ) : (
                        <Eye className="size-4" />
                    )}
                    بررسی و پیش‌نمایش
                </button>
            </div>

            {notice ? <p className="mt-3 text-sm text-emerald-700 dark:text-emerald-300" role="status">{notice}</p> : null}
            {error ? <p className="mt-3 text-sm text-destructive" role="alert">{error}</p> : null}
            <p className="mt-3 text-xs text-muted-foreground">
                تکمیل و پیش‌نمایش فرم، ثبت نهایی یا اجرای عملیات محسوب نمی‌شود.
            </p>
        </section>
    );
}
