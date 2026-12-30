import { Head, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { MessageSquareText, Send, ShieldCheck, Star } from 'lucide-react';

import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import {
    clearSessionFormDraft,
    readSessionFormDraft,
    writeSessionFormDraft,
} from '@/lib/session-form-drafts';

type Option = { value: string; label: string };

type FeedbackFormValues = {
    rating: number;
    category: string;
    module: string;
    feature_key: string;
};

const FEEDBACK_DRAFT_NAMESPACE = 'lenya.session-form-draft.product-feedback.v1';

function isFeedbackFormDraft(
    value: unknown,
    categories: ReadonlySet<string>,
    modules: ReadonlySet<string>,
    featureKeys: ReadonlySet<string>,
): value is FeedbackFormValues {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) {
        return false;
    }

    const draft = value as Record<string, unknown>;
    const allowedKeys = ['rating', 'category', 'module', 'feature_key'];

    return (
        Object.keys(draft).length === allowedKeys.length &&
        allowedKeys.every((key) =>
            Object.prototype.hasOwnProperty.call(draft, key),
        ) &&
        typeof draft.rating === 'number' &&
        Number.isInteger(draft.rating) &&
        draft.rating >= 0 &&
        draft.rating <= 5 &&
        typeof draft.category === 'string' &&
        (draft.category === '' || categories.has(draft.category)) &&
        typeof draft.module === 'string' &&
        (draft.module === '' || modules.has(draft.module)) &&
        typeof draft.feature_key === 'string' &&
        (draft.feature_key === '' || featureKeys.has(draft.feature_key))
    );
}

const moduleLabelKeys: Record<string, string> = {
    dashboard: 'feedback.module.dashboard',
    subscriptions: 'feedback.module.subscriptions',
    growth: 'feedback.module.growth',
    'personal-finance': 'feedback.module.personalFinance',
    workspace: 'feedback.module.workspace',
    projects: 'feedback.module.projects',
    store: 'feedback.module.store',
    operations: 'feedback.module.operations',
    manufacturing: 'feedback.module.manufacturing',
    restaurant: 'feedback.module.restaurant',
    hospitality: 'feedback.module.hospitality',
    gaming: 'feedback.module.gaming',
    payroll: 'feedback.module.payroll',
    reports: 'feedback.module.reports',
    settings: 'feedback.module.settings',
    members: 'feedback.module.members',
    integrations: 'feedback.module.integrations',
};

const featureLabelKeys: Record<string, string> = {
    'workspace.personal.provision': 'feedback.feature.workspacePersonal',
    'workspace.business.create': 'feedback.feature.workspaceBusiness',
    'workspace.branch.create': 'feedback.feature.workspaceBranch',
};

const categoryLabelKeys: Record<string, string> = {
    missing_feature: 'feedback.category.missing_feature',
    ease_of_use: 'feedback.category.ease_of_use',
    performance: 'feedback.category.performance',
    reliability: 'feedback.category.reliability',
    support: 'feedback.category.support',
    billing: 'feedback.category.billing',
    other: 'feedback.category.other',
};

type Props = {
    status: string | null;
    categories: Option[];
    modules: string[];
    featureKeys: string[];
};

export default function ProductFeedback({
    status,
    categories,
    modules,
    featureKeys,
}: Props) {
    const { locale: localePreference, auth } = usePage<{
        locale?: string;
        auth?: { user?: { id?: number | string | null } | null };
    }>().props;
    const draftUserId = auth?.user?.id ?? null;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const form = useForm({
        rating: 0,
        category: '',
        module: '',
        feature_key: '',
    });
    const allowedCategories = useMemo(
        () => new Set(categories.map((item) => item.value)),
        [categories],
    );
    const allowedModules = useMemo(() => new Set(modules), [modules]);
    const allowedFeatures = useMemo(() => new Set(featureKeys), [featureKeys]);
    const [draftReady, setDraftReady] = useState(false);
    const [availableDraft, setAvailableDraft] =
        useState<FeedbackFormValues | null>(null);
    const [draftStatus, setDraftStatus] = useState<
        'saved' | 'restored' | 'discarded' | 'storageError' | null
    >(null);
    const validation = useSmartFormValidation(
        form.data,
        {
            rating: {
                label: translate(locale, 'feedback.rating.label'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
                max: 5,
            },
            category: {
                label: translate(locale, 'feedback.category.label'),
                required: true,
            },
        },
        locale,
    );

    const successMessage = status === 'feedback-submitted';
    const formLocked =
        !draftReady || availableDraft !== null || form.processing;

    useEffect(() => {
        setDraftReady(false);

        if (successMessage) {
            clearSessionFormDraft(FEEDBACK_DRAFT_NAMESPACE, draftUserId);
            setAvailableDraft(null);
            setDraftReady(true);
            return;
        }

        const draft = readSessionFormDraft(
            FEEDBACK_DRAFT_NAMESPACE,
            draftUserId,
            (value): value is FeedbackFormValues =>
                isFeedbackFormDraft(
                    value,
                    allowedCategories,
                    allowedModules,
                    allowedFeatures,
                ),
        );

        setAvailableDraft(draft);
        setDraftReady(true);
    }, [
        allowedCategories,
        allowedFeatures,
        allowedModules,
        draftUserId,
        successMessage,
    ]);

    useEffect(() => {
        if (
            !draftReady ||
            availableDraft !== null ||
            draftUserId === null ||
            form.processing
        ) {
            return;
        }

        const values: FeedbackFormValues = {
            rating: form.data.rating,
            category: form.data.category,
            module: form.data.module,
            feature_key: form.data.feature_key,
        };
        const hasValues =
            values.rating > 0 ||
            values.category !== '' ||
            values.module !== '' ||
            values.feature_key !== '';

        if (!hasValues) {
            clearSessionFormDraft(FEEDBACK_DRAFT_NAMESPACE, draftUserId);
            return;
        }

        const timeout = window.setTimeout(() => {
            const saved = writeSessionFormDraft(
                FEEDBACK_DRAFT_NAMESPACE,
                draftUserId,
                values,
            );

            setDraftStatus(saved ? 'saved' : 'storageError');
        }, 450);

        return () => window.clearTimeout(timeout);
    }, [
        availableDraft,
        draftReady,
        draftUserId,
        form.data.category,
        form.data.feature_key,
        form.data.module,
        form.data.rating,
        form.processing,
    ]);

    const restoreDraft = (): void => {
        if (availableDraft === null) {
            return;
        }

        form.setData(availableDraft);
        validation.clearErrors();
        setAvailableDraft(null);
        setDraftStatus('restored');
    };

    const discardDraft = (): void => {
        clearSessionFormDraft(FEEDBACK_DRAFT_NAMESPACE, draftUserId);
        form.reset();
        validation.clearErrors();
        setAvailableDraft(null);
        setDraftStatus('discarded');
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (formLocked) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#product-feedback-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.post('/settings/feedback', {
            preserveScroll: true,
            onSuccess: () => {
                clearSessionFormDraft(FEEDBACK_DRAFT_NAMESPACE, draftUserId);
                form.reset();
                validation.clearErrors();
                setDraftStatus(null);
            },
            onError: () => {
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#product-feedback-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    };

    return (
        <>
            <Head title={translate(locale, 'feedback.page.title')} />
            <PageContextHeader
                eyebrow={translate(locale, 'settings.layout.title')}
                title={translate(locale, 'feedback.heading.title')}
                description={translate(locale, 'feedback.heading.description')}
            />
            <div className="space-y-7" dir={direction}>
                {successMessage ? (
                    <div
                        className="flex items-center gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-4 text-sm"
                        role="status"
                    >
                        <ShieldCheck
                            className="size-5 text-emerald-600"
                            aria-hidden="true"
                        />
                        {translate(locale, 'feedback.success')}
                    </div>
                ) : null}

                {availableDraft !== null ? (
                    <section
                        className="flex flex-col gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 sm:flex-row sm:items-center sm:justify-between"
                        role="region"
                        aria-labelledby="feedback-draft-title"
                    >
                        <h2
                            id="feedback-draft-title"
                            className="text-sm leading-6 font-semibold"
                        >
                            {translate(locale, 'feedback.draft.available')}
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                className="min-h-11"
                                onClick={restoreDraft}
                            >
                                {translate(locale, 'feedback.draft.restore')}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                className="min-h-11"
                                onClick={discardDraft}
                            >
                                {translate(locale, 'feedback.draft.discard')}
                            </Button>
                        </div>
                    </section>
                ) : null}

                <form
                    id="product-feedback-form"
                    noValidate
                    onSubmit={submit}
                    className="space-y-6 rounded-2xl border bg-card p-5 sm:p-6"
                >
                    <fieldset className="space-y-3">
                        <legend className="text-sm font-bold">
                            {translate(locale, 'feedback.rating.label')}
                        </legend>
                        <div
                            className="flex flex-wrap gap-2"
                            role="group"
                            tabIndex={
                                Object.keys(validation.errors).includes(
                                    'rating',
                                ) || form.errors.rating
                                    ? -1
                                    : undefined
                            }
                            aria-invalid={Boolean(
                                validation.errors.rating || form.errors.rating,
                            )}
                            aria-describedby={
                                form.errors.rating || validation.errors.rating
                                    ? 'feedback-rating-error'
                                    : undefined
                            }
                            aria-label={translate(
                                locale,
                                'feedback.rating.aria',
                            )}
                        >
                            {[1, 2, 3, 4, 5].map((rating) => (
                                <Button
                                    key={rating}
                                    type="button"
                                    variant={
                                        form.data.rating === rating
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={form.data.rating === rating}
                                    disabled={formLocked}
                                    onClick={() => {
                                        form.setData('rating', rating);
                                        form.clearErrors('rating');
                                        validation.clearFieldError('rating');
                                    }}
                                >
                                    <Star
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {numberFormatter.format(rating)}
                                </Button>
                            ))}
                        </div>
                        <InputError
                            id="feedback-rating-error"
                            role="alert"
                            message={
                                form.errors.rating ?? validation.errors.rating
                            }
                        />
                    </fieldset>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <label className="grid gap-2 text-sm font-semibold">
                            {translate(locale, 'feedback.category.label')}
                            <select
                                required
                                aria-invalid={Boolean(
                                    form.errors.category ??
                                    validation.errors.category,
                                )}
                                aria-describedby="feedback-category-error"
                                className="h-11 rounded-xl border bg-background px-3"
                                value={form.data.category}
                                disabled={formLocked}
                                onBlur={() =>
                                    validation.validateField('category')
                                }
                                onChange={(event) => {
                                    form.setData(
                                        'category',
                                        event.target.value,
                                    );
                                    form.clearErrors('category');
                                    validation.clearFieldError('category');
                                }}
                            >
                                <option value="">
                                    {translate(
                                        locale,
                                        'feedback.category.placeholder',
                                    )}
                                </option>
                                {categories.map((category) => (
                                    <option
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {translate(
                                            locale,
                                            categoryLabelKeys[category.value] ??
                                                category.label,
                                        )}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                id="feedback-category-error"
                                role="alert"
                                message={
                                    form.errors.category ??
                                    validation.errors.category
                                }
                            />
                        </label>

                        <label className="grid gap-2 text-sm font-semibold">
                            {translate(locale, 'feedback.module.label')}
                            <select
                                className="h-11 rounded-xl border bg-background px-3"
                                value={form.data.module}
                                disabled={formLocked}
                                onChange={(event) =>
                                    form.setData('module', event.target.value)
                                }
                            >
                                <option value="">
                                    {translate(locale, 'feedback.none')}
                                </option>
                                {modules.map((module) => (
                                    <option key={module} value={module}>
                                        {moduleLabelKeys[module]
                                            ? translate(
                                                  locale,
                                                  moduleLabelKeys[module],
                                              )
                                            : module}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>

                    <label className="grid gap-2 text-sm font-semibold">
                        {translate(locale, 'feedback.feature.label')}
                        <select
                            className="h-11 rounded-xl border bg-background px-3"
                            value={form.data.feature_key}
                            disabled={formLocked}
                            onChange={(event) =>
                                form.setData('feature_key', event.target.value)
                            }
                        >
                            <option value="">
                                {translate(locale, 'feedback.none')}
                            </option>
                            {featureKeys.map((feature) => (
                                <option key={feature} value={feature}>
                                    {featureLabelKeys[feature]
                                        ? translate(
                                              locale,
                                              featureLabelKeys[feature],
                                          )
                                        : feature}
                                </option>
                            ))}
                        </select>
                    </label>

                    <div className="flex items-start gap-2 rounded-xl bg-muted/50 p-3 text-xs leading-6 text-muted-foreground">
                        <MessageSquareText
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {translate(locale, 'feedback.privacyNotice')}
                    </div>

                    {draftStatus !== null ? (
                        <p
                            role="status"
                            aria-live="polite"
                            className="text-xs text-muted-foreground"
                        >
                            {translate(locale, 'feedback.draft.' + draftStatus)}
                        </p>
                    ) : null}

                    {(Object.keys(form.errors).length > 0 ||
                        Object.keys(validation.errors).length > 0) && (
                        <p role="alert" className="text-sm text-destructive">
                            {translate(locale, 'forms.validation.summary')}
                        </p>
                    )}

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={
                                formLocked ||
                                form.data.rating === 0 ||
                                !form.data.category
                            }
                        >
                            <Send className="size-4" aria-hidden="true" />
                            {form.processing
                                ? translate(
                                      locale,
                                      'feedback.action.submitting',
                                  )
                                : translate(locale, 'feedback.action.submit')}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
