import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Eye, LoaderCircle, Redo2, Save, Undo2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { AiApiError, aiClient } from '@/lib/ai/client';
import { useUndoRedo } from '@/hooks/use-undo-redo';
import ActionPreviewCard from '@/components/ai/action-preview-card';
import type {
    AiActionImpact,
    AiActionPreview,
    AiFormDraft,
    AiFormPreviewResult,
} from '@/lib/ai/types';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type FormValue = string | number | boolean;
type UnknownRecord = Record<string, unknown>;

function cloneFormValues(
    values: Record<string, FormValue>,
): Record<string, FormValue> {
    return { ...values };
}

function isRecord(value: unknown): value is UnknownRecord {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function normalizePreview(value: unknown, locale: string): AiFormPreviewResult {
    const root = isRecord(value) ? value : {};
    const action = isRecord(root.action) ? root.action : null;
    const preview =
        action && isRecord(action.preview)
            ? action.preview
            : isRecord(root.preview)
              ? root.preview
              : root;
    const actionId = action?.id;
    const snapshotHash =
        typeof action?.snapshot_hash === 'string' ? action.snapshot_hash : '';
    const actionPreview =
        (typeof actionId === 'string' || typeof actionId === 'number') &&
        snapshotHash
            ? ({
                  id: actionId,
                  title:
                      typeof preview.title === 'string'
                          ? preview.title
                          : typeof preview.summary === 'string'
                            ? preview.summary
                            : translate(locale, 'ai.previewFallbackTitle'),
                  summary:
                      typeof preview.summary === 'string'
                          ? preview.summary
                          : undefined,
                  risk:
                      typeof preview.risk === 'string'
                          ? preview.risk
                          : typeof preview.risk_level === 'string'
                            ? preview.risk_level
                            : undefined,
                  status:
                      typeof action?.status === 'string'
                          ? action.status
                          : undefined,
                  snapshot_hash: snapshotHash,
              } satisfies AiActionPreview)
            : undefined;
    const rawImpact = Array.isArray(preview.impact)
        ? preview.impact
        : Array.isArray(preview.effects)
          ? preview.effects
          : [];
    const impact = rawImpact.flatMap((item): AiActionImpact[] => {
        if (!isRecord(item) || typeof item.label !== 'string') {
            return [];
        }

        const displayValue = item.value ?? item.after ?? item.amount;
        if (
            typeof displayValue !== 'string' &&
            typeof displayValue !== 'number' &&
            typeof displayValue !== 'boolean'
        ) {
            return [];
        }

        return [{ label: item.label, value: String(displayValue) }];
    });

    return {
        summary:
            typeof preview.summary === 'string'
                ? preview.summary
                : typeof preview.message === 'string'
                  ? preview.message
                  : undefined,
        status: typeof preview.status === 'string' ? preview.status : undefined,
        warnings: Array.isArray(preview.warnings)
            ? preview.warnings.filter(
                  (warning): warning is string => typeof warning === 'string',
              )
            : [],
        impact,
        actionPreview,
    };
}

export default function FormDraftCard({ draft }: { draft: AiFormDraft }) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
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
    const [values, setValues] =
        useState<Record<string, FormValue>>(initialValues);
    const [persistedValues, setPersistedValues] =
        useState<Record<string, FormValue>>(initialValues);
    const [busy, setBusy] = useState<'save' | 'autosave' | 'preview' | null>(
        null,
    );
    const pendingPreview = useRef(false);
    const editorRef = useRef<HTMLElement | null>(null);
    const [autoSaveBlockedSignature, setAutoSaveBlockedSignature] = useState<
        string | null
    >(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [validationErrors, setValidationErrors] = useState<
        Record<string, string>
    >({});
    const [dismissedServerFieldErrors, setDismissedServerFieldErrors] =
        useState<Set<string>>(() => new Set());
    const [preview, setPreview] = useState<AiFormPreviewResult | null>(null);

    const applyHistoryValues = useCallback(
        (nextValues: Record<string, FormValue>) => {
            const changedKeys = Object.keys({
                ...values,
                ...nextValues,
            }).filter((key) => values[key] !== nextValues[key]);

            setValues(nextValues);
            setAutoSaveBlockedSignature(null);
            setValidationErrors((current) => {
                if (changedKeys.every((key) => !(key in current))) {
                    return current;
                }

                const next = { ...current };
                for (const key of changedKeys) delete next[key];
                return next;
            });
            setDismissedServerFieldErrors((current) => {
                if (changedKeys.every((key) => current.has(key))) {
                    return current;
                }

                const next = new Set(current);
                for (const key of changedKeys) next.add(key);
                return next;
            });
            setError(null);
            setPreview(null);
            setNotice(null);
        },
        [values],
    );
    const undoRedo = useUndoRedo(
        values,
        applyHistoryValues,
        cloneFormValues,
        20,
    );

    useEffect(() => {
        pendingPreview.current = false;
        setValues(initialValues);
        setPersistedValues(initialValues);
        setValidationErrors({});
        setDismissedServerFieldErrors(new Set());
        setPreview(null);
        setAutoSaveBlockedSignature(null);
        setNotice(null);
        setError(null);
        undoRedo.reset();
    }, [initialValues, undoRedo.reset]);

    useEffect(() => {
        const editor = editorRef.current;
        if (!editor) return;

        const handleHistoryShortcut = (event: KeyboardEvent) => {
            const key = event.key.toLowerCase();
            const hasHistoryModifier =
                (event.ctrlKey || event.metaKey) && !event.altKey;
            const isUndoShortcut =
                hasHistoryModifier && key === 'z' && !event.shiftKey;
            const isRedoShortcut =
                hasHistoryModifier &&
                ((key === 'z' && event.shiftKey) ||
                    (event.ctrlKey && key === 'y' && !event.shiftKey));

            if (
                (!isUndoShortcut && !isRedoShortcut) ||
                busy !== null ||
                Boolean(preview?.actionPreview) ||
                event.defaultPrevented ||
                event.repeat ||
                event.isComposing
            ) {
                return;
            }

            const target = event.target;
            if (
                target instanceof HTMLElement &&
                (target.isContentEditable ||
                    target.closest(
                        'input, textarea, select, [contenteditable="true"]',
                    ))
            ) {
                return;
            }

            if (isRedoShortcut) {
                if (!undoRedo.canRedo) return;
                event.preventDefault();
                undoRedo.redo();
                return;
            }

            if (!undoRedo.canUndo) return;
            event.preventDefault();
            undoRedo.undo();
        };

        editor.addEventListener('keydown', handleHistoryShortcut);
        return () =>
            editor.removeEventListener('keydown', handleHistoryShortcut);
    }, [
        busy,
        preview?.actionPreview,
        undoRedo.canRedo,
        undoRedo.canUndo,
        undoRedo.redo,
        undoRedo.undo,
    ]);

    const valuesSignature = useMemo(() => JSON.stringify(values), [values]);
    const persistedValuesSignature = useMemo(
        () => JSON.stringify(persistedValues),
        [persistedValues],
    );
    const hasUnsavedChanges = valuesSignature !== persistedValuesSignature;

    const missingFields = useMemo(
        () =>
            draft.fields.filter((field) => {
                if (!field.required) {
                    return false;
                }
                const value = values[field.key];
                return (
                    value === undefined ||
                    value === null ||
                    value === '' ||
                    (typeof value === 'string' && value.trim() === '')
                );
            }),
        [draft.fields, values],
    );

    const saveDraft = useCallback(
        async (showPreview: boolean, automatic = false): Promise<void> => {
            if (busy) {
                if (showPreview && busy === 'autosave') {
                    pendingPreview.current = true;
                }

                return;
            }

            if (showPreview && missingFields.length > 0) {
                const requiredErrors = Object.fromEntries(
                    missingFields.map((field) => [
                        field.key,
                        translate(locale, 'ai.requiredField'),
                    ]),
                );

                setValidationErrors((current) => ({
                    ...current,
                    ...requiredErrors,
                }));
                setError(null);
                setNotice(null);
                setPreview(null);
                document
                    .getElementById(
                        'ai-field-' + draft.id + '-' + missingFields[0].key,
                    )
                    ?.focus();

                return;
            }

            const submittedValues = values;
            const submittedSignature = valuesSignature;
            let draftWasPersisted = false;

            setBusy(showPreview ? 'preview' : automatic ? 'autosave' : 'save');
            setNotice(null);
            setError(null);
            if (!automatic) {
                setValidationErrors({});
                setAutoSaveBlockedSignature(null);
            }

            try {
                const submittedEntries: Array<[string, FormValue | null]> = [];

                for (const [key, value] of Object.entries(submittedValues)) {
                    if (value !== '') {
                        submittedEntries.push([key, value]);
                        continue;
                    }

                    const previouslyPersisted = persistedValues[key];

                    if (
                        previouslyPersisted !== undefined &&
                        previouslyPersisted !== ''
                    ) {
                        submittedEntries.push([key, null]);
                    }
                }

                const submittedPayload = Object.fromEntries(submittedEntries);

                await aiClient.updateFormDraft(
                    String(draft.id),
                    submittedPayload,
                );
                draftWasPersisted = true;
                setPersistedValues(submittedValues);
                setAutoSaveBlockedSignature(null);

                if (showPreview) {
                    const result = await aiClient.previewFormDraft<unknown>(
                        String(draft.id),
                    );
                    setPreview(normalizePreview(result, locale));
                    setNotice(translate(locale, 'ai.previewReceived'));
                } else {
                    setPreview(null);
                    setNotice(
                        translate(
                            locale,
                            automatic ? 'ai.autoSavedDraft' : 'ai.draftSaved',
                        ),
                    );
                }
            } catch (reason) {
                let hasMappedFieldErrors = false;

                if (reason instanceof AiApiError) {
                    const mappedErrors: Record<string, string> = {};

                    for (const path of Object.keys(reason.fieldErrors)) {
                        const message = reason.fieldErrors[path];
                        const key = path.startsWith('fields.')
                            ? path.slice('fields.'.length)
                            : path;

                        if (draft.fields.some((field) => field.key === key)) {
                            mappedErrors[key] = message;
                        }
                    }

                    setValidationErrors(mappedErrors);
                    hasMappedFieldErrors = Object.keys(mappedErrors).length > 0;

                    const firstInvalidField = Object.keys(mappedErrors)[0];
                    if (firstInvalidField && !automatic) {
                        document
                            .getElementById(
                                'ai-field-' +
                                    draft.id +
                                    '-' +
                                    firstInvalidField,
                            )
                            ?.focus();
                    }
                }

                if (!draftWasPersisted) {
                    setAutoSaveBlockedSignature(submittedSignature);
                }

                setError(
                    hasMappedFieldErrors
                        ? null
                        : automatic
                          ? translate(locale, 'ai.autoSaveFailed')
                          : reason instanceof Error
                            ? reason.message
                            : translate(locale, 'ai.saveFailed'),
                );
            } finally {
                setBusy(null);
            }
        },
        [
            busy,
            draft.fields,
            draft.id,
            locale,
            missingFields,
            persistedValues,
            values,
            valuesSignature,
        ],
    );

    useEffect(() => {
        if (busy !== null || !pendingPreview.current) {
            return;
        }

        pendingPreview.current = false;
        void saveDraft(true);
    }, [busy, saveDraft]);

    useEffect(() => {
        if (
            !hasUnsavedChanges ||
            busy !== null ||
            Boolean(preview?.actionPreview) ||
            autoSaveBlockedSignature === valuesSignature
        ) {
            return;
        }

        const timeout = window.setTimeout(() => {
            void saveDraft(false, true);
        }, 800);

        return () => window.clearTimeout(timeout);
    }, [
        autoSaveBlockedSignature,
        busy,
        hasUnsavedChanges,
        preview?.actionPreview,
        saveDraft,
        valuesSignature,
    ]);

    function updateValue(key: string, value: FormValue) {
        undoRedo.commit({ ...values, [key]: value });
    }

    return (
        <section
            ref={editorRef}
            className="mt-4 rounded-xl border bg-card p-4"
            dir={direction}
            aria-label={translate(locale, 'ai.formInteractive')}
        >
            <div>
                <h3 className="font-semibold">{draft.title}</h3>
                {draft.description ? (
                    <p className="mt-1 text-sm text-muted-foreground">
                        {draft.description}
                    </p>
                ) : null}
            </div>

            <div className="mt-4 grid gap-3">
                {draft.fields.map((field) => {
                    const value = values[field.key] ?? '';
                    const fieldId = `ai-field-${draft.id}-${field.key}`;
                    const fieldErrorId = `ai-field-error-${draft.id}-${field.key}`;
                    const initialServerError = dismissedServerFieldErrors.has(
                        field.key,
                    )
                        ? undefined
                        : (field.error ?? draft.validationErrors?.[field.key]);
                    const fieldError =
                        validationErrors[field.key] ?? initialServerError;
                    const describedBy = fieldError ? fieldErrorId : undefined;

                    return (
                        <div key={field.key} className="grid gap-1.5">
                            <label
                                htmlFor={fieldId}
                                className="text-sm font-medium"
                            >
                                {field.label}
                                {field.required ? (
                                    <span className="text-destructive"> *</span>
                                ) : null}
                            </label>

                            {field.type === 'textarea' ? (
                                <textarea
                                    id={fieldId}
                                    aria-invalid={Boolean(fieldError)}
                                    aria-describedby={describedBy}
                                    aria-required={Boolean(field.required)}
                                    value={String(value)}
                                    onChange={(event) =>
                                        updateValue(
                                            field.key,
                                            event.target.value,
                                        )
                                    }
                                    disabled={
                                        busy === 'preview' ||
                                        Boolean(preview?.actionPreview) ||
                                        field.readOnly
                                    }
                                    placeholder={field.placeholder}
                                    rows={3}
                                    className="min-h-20 w-full resize-y rounded-lg border bg-background px-3 py-2 text-sm"
                                />
                            ) : field.type === 'select' ? (
                                <select
                                    id={fieldId}
                                    aria-invalid={Boolean(fieldError)}
                                    aria-describedby={describedBy}
                                    aria-required={Boolean(field.required)}
                                    value={String(value)}
                                    onChange={(event) =>
                                        updateValue(
                                            field.key,
                                            event.target.value,
                                        )
                                    }
                                    disabled={
                                        busy === 'preview' ||
                                        Boolean(preview?.actionPreview) ||
                                        field.readOnly
                                    }
                                    className="min-h-11 w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">
                                        {translate(locale, 'ai.selectOption')}
                                    </option>
                                    {(field.options ?? []).map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            ) : field.type === 'checkbox' ? (
                                <label className="flex min-h-11 items-center gap-2 rounded-lg border px-3">
                                    <input
                                        id={fieldId}
                                        aria-invalid={Boolean(fieldError)}
                                        aria-describedby={describedBy}
                                        aria-required={Boolean(field.required)}
                                        type="checkbox"
                                        checked={Boolean(value)}
                                        onChange={(event) =>
                                            updateValue(
                                                field.key,
                                                event.target.checked,
                                            )
                                        }
                                        disabled={
                                            busy === 'preview' ||
                                            Boolean(preview?.actionPreview) ||
                                            field.readOnly
                                        }
                                        className="size-4 accent-primary"
                                    />
                                    <span className="text-sm">
                                        {field.label}
                                    </span>
                                </label>
                            ) : (
                                <input
                                    id={fieldId}
                                    aria-invalid={Boolean(fieldError)}
                                    aria-describedby={describedBy}
                                    aria-required={Boolean(field.required)}
                                    type={
                                        field.type === 'number' ||
                                        field.type === 'date'
                                            ? field.type
                                            : 'text'
                                    }
                                    value={String(value)}
                                    onChange={(event) =>
                                        updateValue(
                                            field.key,
                                            field.type === 'number' &&
                                                event.target.value !== ''
                                                ? Number(event.target.value)
                                                : event.target.value,
                                        )
                                    }
                                    disabled={
                                        busy === 'preview' ||
                                        Boolean(preview?.actionPreview) ||
                                        field.readOnly
                                    }
                                    placeholder={field.placeholder}
                                    className="min-h-11 w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                />
                            )}

                            {fieldError ? (
                                <p
                                    id={fieldErrorId}
                                    className="text-xs text-destructive"
                                    role="alert"
                                >
                                    {fieldError}
                                </p>
                            ) : null}
                        </div>
                    );
                })}
            </div>

            {missingFields.length > 0 ? (
                <p className="mt-3 text-sm text-amber-700 dark:text-amber-300">
                    {translate(locale, 'ai.requiredFieldsSummary', {
                        count: new Intl.NumberFormat(locale).format(
                            missingFields.length,
                        ),
                    })}
                </p>
            ) : null}
            {draft.missingFields?.length ? (
                <p className="mt-2 text-xs text-muted-foreground">
                    {translate(locale, 'ai.serverMissingFields', {
                        fields: draft.missingFields.join(
                            locale === 'fa' ? '، ' : ', ',
                        ),
                    })}
                </p>
            ) : null}
            {Object.keys(validationErrors).length > 0 ? (
                <p
                    className="mt-3 text-sm text-destructive"
                    role="alert"
                    aria-live="assertive"
                >
                    {translate(locale, 'ai.reviewRequiredFields')}
                </p>
            ) : null}

            {busy === 'autosave' ? (
                <p
                    className="mt-3 text-sm text-muted-foreground"
                    role="status"
                    aria-live="polite"
                >
                    {translate(locale, 'ai.autoSavingDraft')}
                </p>
            ) : hasUnsavedChanges ? (
                <p
                    className="mt-3 text-sm text-muted-foreground"
                    role="status"
                    aria-live="polite"
                >
                    {translate(locale, 'ai.unsavedDraftChanges')}
                </p>
            ) : null}

            <div className="mt-4 flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="min-h-11"
                    disabled={
                        !undoRedo.canUndo ||
                        busy !== null ||
                        Boolean(preview?.actionPreview)
                    }
                    onClick={undoRedo.undo}
                    aria-keyshortcuts="Control+Z Meta+Z"
                >
                    <Undo2 aria-hidden="true" className="size-4" />
                    {translate(locale, 'dashboard.layout.undo')}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="min-h-11"
                    disabled={
                        !undoRedo.canRedo ||
                        busy !== null ||
                        Boolean(preview?.actionPreview)
                    }
                    onClick={undoRedo.redo}
                    aria-keyshortcuts="Control+Shift+Z Meta+Shift+Z Control+Y"
                >
                    <Redo2 aria-hidden="true" className="size-4" />
                    {translate(locale, 'dashboard.layout.redo')}
                </Button>
                <button
                    type="button"
                    onClick={() => void saveDraft(false)}
                    disabled={Boolean(busy) || Boolean(preview?.actionPreview)}
                    className="inline-flex min-h-11 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium disabled:opacity-50"
                >
                    {busy === 'save' ? (
                        <LoaderCircle className="size-4 animate-spin" />
                    ) : (
                        <Save className="size-4" />
                    )}
                    {busy === 'save'
                        ? translate(locale, 'ai.savingDraft')
                        : translate(locale, 'ai.saveDraft')}
                </button>
                <button
                    type="button"
                    onClick={() => void saveDraft(true)}
                    disabled={
                        (busy !== null && busy !== 'autosave') ||
                        Boolean(preview?.actionPreview)
                    }
                    className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                >
                    {busy === 'preview' ? (
                        <LoaderCircle className="size-4 animate-spin" />
                    ) : (
                        <Eye className="size-4" />
                    )}
                    {busy === 'preview'
                        ? translate(locale, 'ai.preparingPreview')
                        : translate(locale, 'ai.preview')}
                </button>
            </div>

            {notice && !hasUnsavedChanges ? (
                <p
                    className="mt-3 text-sm text-emerald-700 dark:text-emerald-300"
                    role="status"
                >
                    {notice}
                </p>
            ) : null}
            {error ? (
                <p className="mt-3 text-sm text-destructive" role="alert">
                    {error}
                </p>
            ) : null}

            {preview ? (
                <section
                    className="mt-4 rounded-xl border border-primary/20 bg-muted/30 p-3"
                    aria-label={translate(locale, 'ai.previewResult')}
                >
                    <h4 className="text-sm font-semibold">
                        {translate(locale, 'ai.previewResult')}
                    </h4>
                    {preview.summary ? (
                        <p className="mt-2 text-sm leading-6">
                            {preview.summary}
                        </p>
                    ) : (
                        <p className="mt-2 text-sm text-muted-foreground">
                            {translate(locale, 'ai.previewFallbackDetails')}
                        </p>
                    )}
                    {preview.status ? (
                        <p className="mt-2 text-xs text-muted-foreground">
                            {translate(locale, 'ai.previewStatus')}:{' '}
                            {preview.status}
                        </p>
                    ) : null}
                    {preview.impact?.length ? (
                        <dl className="mt-3 grid gap-2 sm:grid-cols-2">
                            {preview.impact.map((item, index) => (
                                <div
                                    key={`${item.label}-${index}`}
                                    className="rounded-lg bg-background p-2"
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
                    {preview.warnings?.length ? (
                        <ul className="mt-3 list-disc space-y-1 pr-5 text-xs text-amber-700 dark:text-amber-300">
                            {preview.warnings.map((warning, index) => (
                                <li key={index}>{warning}</li>
                            ))}
                        </ul>
                    ) : null}
                    {preview.actionPreview ? (
                        <ActionPreviewCard preview={preview.actionPreview} />
                    ) : null}
                </section>
            ) : null}

            <p className="mt-3 text-xs text-muted-foreground">
                {translate(locale, 'ai.previewNotExecution')}
            </p>
        </section>
    );
}
