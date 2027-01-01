import { Link, usePage } from '@inertiajs/react';
import {
    ArrowUpLeft,
    ArrowUpRight,
    Check,
    Circle,
    CircleCheck,
    Clock3,
    Sparkles,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { forgetOnboardingStepCompletion } from '@/lib/onboarding-progress';
import type { Tenancy } from '@/types';

type StepId = 'profile' | 'appearance' | 'workspace' | 'learning';
type StepState = 'completed' | 'skipped';
type StepStatus = Partial<Record<StepId, StepState>>;
const EMPTY_STEP_STATUS: StepStatus = {};

type PreferencePageProps = {
    uxPreferences?: {
        onboardingChecklist?: StepStatus;
    };
    tenancy?: Pick<Tenancy, 'subscription'>;
    locale?: string;
};

const STEPS: {
    id: StepId;
    titleKey: string;
    descriptionKey: string;
    href: string;
    actionKey: string;
}[] = [
    {
        id: 'profile',
        titleKey: 'onboarding.step.profile.title',
        descriptionKey: 'onboarding.step.profile.description',
        href: '/settings/profile',
        actionKey: 'onboarding.step.profile.action',
    },
    {
        id: 'appearance',
        titleKey: 'onboarding.step.appearance.title',
        descriptionKey: 'onboarding.step.appearance.description',
        href: '/settings/appearance',
        actionKey: 'onboarding.step.appearance.action',
    },
    {
        id: 'workspace',
        titleKey: 'onboarding.step.workspace.title',
        descriptionKey: 'onboarding.step.workspace.description',
        href: '/workspaces',
        actionKey: 'onboarding.step.workspace.action',
    },
    {
        id: 'learning',
        titleKey: 'onboarding.step.learning.title',
        descriptionKey: 'onboarding.step.learning.description',
        href: '/docs',
        actionKey: 'onboarding.step.learning.action',
    },
];

export default function ProgressiveOnboardingChecklist() {
    const { props } = usePage<PreferencePageProps>();
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const workspaceQuota = props.tenancy?.subscription?.businessWorkspace;
    const workspaceDescriptionKey =
        workspaceQuota?.mode === 'none'
            ? 'onboarding.step.workspace.personalDescription'
            : workspaceQuota?.canCreate === true
              ? 'onboarding.step.workspace.availableDescription'
              : workspaceQuota?.mode === 'limited' &&
                  workspaceQuota.limit !== null &&
                  workspaceQuota.used >= workspaceQuota.limit
                ? 'onboarding.step.workspace.limitDescription'
                : 'onboarding.step.workspace.description';
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const percentFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
        { style: 'percent', maximumFractionDigits: 0 },
    );
    const serverStatuses =
        props.uxPreferences?.onboardingChecklist ?? EMPTY_STEP_STATUS;
    const serverStatusesSignature = STEPS.map(
        ({ id }) => id + ':' + (serverStatuses[id] ?? ''),
    ).join('|');
    const lastServerStatusesSignature = useRef(serverStatusesSignature);
    const [statuses, setStatuses] = useState<StepStatus>(serverStatuses);
    const [pendingStep, setPendingStep] = useState<StepId | null>(null);
    const [message, setMessage] = useState('');

    useEffect(() => {
        if (lastServerStatusesSignature.current === serverStatusesSignature) {
            return;
        }

        lastServerStatusesSignature.current = serverStatusesSignature;
        setStatuses((current) => {
            const next = { ...serverStatuses };

            if (pendingStep !== null) {
                if (current[pendingStep] === undefined) {
                    delete next[pendingStep];
                } else {
                    next[pendingStep] = current[pendingStep];
                }
            }

            return next;
        });
    }, [serverStatuses, serverStatusesSignature, pendingStep]);

    useEffect(() => {
        const handleCompleted = (event: Event) => {
            const step = (event as CustomEvent<{ step?: StepId }>).detail?.step;

            if (!step || !STEPS.some((item) => item.id === step)) return;

            setStatuses((current) =>
                current[step] === 'completed'
                    ? current
                    : { ...current, [step]: 'completed' },
            );
            setMessage(translate(locale, 'onboarding.message.saved'));
        };

        window.addEventListener(
            'lenya:onboarding-step-completed',
            handleCompleted,
        );

        return () =>
            window.removeEventListener(
                'lenya:onboarding-step-completed',
                handleCompleted,
            );
    }, [locale]);

    const completedCount = STEPS.filter(
        (step) => statuses[step.id] === 'completed',
    ).length;
    const resolvedCount = STEPS.filter(
        (step) => statuses[step.id] !== undefined,
    ).length;
    const progress = Math.round((resolvedCount / STEPS.length) * 100);

    const updateStep = async (
        step: StepId,
        state: StepState | 'pending',
    ): Promise<void> => {
        if (pendingStep !== null) {
            return;
        }

        const previous = statuses[step];
        if (state !== 'completed') {
            forgetOnboardingStepCompletion(step);
        }
        const next = { ...statuses };

        if (state === 'pending') {
            delete next[step];
        } else {
            next[step] = state;
        }

        setStatuses(next);
        setPendingStep(step);
        setMessage('');

        const csrfToken = document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content');

        if (!csrfToken) {
            setStatuses((current) => ({ ...current, [step]: previous }));
            setPendingStep(null);
            setMessage(translate(locale, 'onboarding.message.missingToken'));
            return;
        }

        try {
            const response = await window.fetch(
                '/settings/preferences/onboarding',
                {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ step, state }),
                },
            );

            if (!response.ok) {
                throw new Error('Unable to persist onboarding progress.');
            }

            if (state === 'completed') {
                recordPlatformFeatureUse(
                    'experience',
                    'experience.onboarding.step.complete',
                );
            } else if (state === 'skipped') {
                recordPlatformFeatureUse(
                    'experience',
                    'experience.onboarding.step.skip',
                );
            }

            setMessage(translate(locale, 'onboarding.message.saved'));
        } catch {
            setStatuses((current) => {
                const restored = { ...current };

                if (previous === undefined) {
                    delete restored[step];
                } else {
                    restored[step] = previous;
                }

                return restored;
            });
            setMessage(translate(locale, 'onboarding.message.failed'));
        } finally {
            setPendingStep(null);
        }
    };

    return (
        <section
            dir={direction}
            className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            aria-labelledby="onboarding-checklist-title"
            data-dashboard-reveal
        >
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="flex items-start gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Sparkles className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <h2
                            id="onboarding-checklist-title"
                            className="text-base font-bold tracking-tight"
                        >
                            {translate(locale, 'onboarding.title')}
                        </h2>
                        <p className="mt-1 text-sm leading-6 text-muted-foreground">
                            {translate(locale, 'onboarding.description')}
                        </p>
                    </div>
                </div>
                <span className="shrink-0 rounded-full bg-primary/10 px-3 py-1 text-sm font-semibold text-primary">
                    {translate(locale, 'onboarding.summary', {
                        completed: numberFormatter.format(completedCount),
                        total: numberFormatter.format(STEPS.length),
                    })}
                </span>
            </div>

            <div className="mt-5">
                <div className="mb-2 flex items-center justify-between text-xs text-muted-foreground">
                    <span>{translate(locale, 'onboarding.progress')}</span>
                    <span>{percentFormatter.format(progress / 100)}</span>
                </div>
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label={translate(locale, 'onboarding.progressAria')}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={progress}
                >
                    <div
                        className="h-full rounded-full bg-primary transition-[width]"
                        style={{ width: `${progress}%` }}
                    />
                </div>
            </div>

            <div className="dashboard-onboarding-step-grid mt-5 grid gap-3 sm:grid-cols-2">
                {STEPS.map((step) => {
                    const state = statuses[step.id];
                    const isPending = pendingStep === step.id;

                    return (
                        <article
                            key={step.id}
                            className="min-w-0 rounded-xl border border-border bg-background/70 p-4"
                        >
                            <div className="flex items-start gap-3">
                                <span
                                    className={
                                        state === 'completed'
                                            ? 'mt-0.5 text-primary'
                                            : 'mt-0.5 text-muted-foreground'
                                    }
                                    aria-hidden="true"
                                >
                                    {state === 'completed' ? (
                                        <CircleCheck className="size-5" />
                                    ) : state === 'skipped' ? (
                                        <Clock3 className="size-5" />
                                    ) : (
                                        <Circle className="size-5" />
                                    )}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <h3 className="text-sm font-semibold">
                                        {translate(locale, step.titleKey)}
                                    </h3>
                                    <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                        {translate(
                                            locale,
                                            step.id === 'workspace'
                                                ? workspaceDescriptionKey
                                                : step.descriptionKey,
                                        )}
                                    </p>
                                    <Link
                                        href={step.href}
                                        className="mt-2 inline-flex min-h-11 items-center gap-1 text-xs font-semibold text-primary underline-offset-4 hover:underline"
                                    >
                                        {translate(locale, step.actionKey)}
                                        {direction === 'rtl' ? (
                                            <ArrowUpLeft
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <ArrowUpRight
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </Link>
                                </div>
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                {state !== 'completed' && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        disabled={pendingStep !== null}
                                        onClick={() =>
                                            void updateStep(
                                                step.id,
                                                'completed',
                                            )
                                        }
                                    >
                                        <Check
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {translate(
                                            locale,
                                            'onboarding.state.completed',
                                        )}
                                    </Button>
                                )}
                                {state === undefined && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        variant="ghost"
                                        disabled={pendingStep !== null}
                                        onClick={() =>
                                            void updateStep(step.id, 'skipped')
                                        }
                                    >
                                        {translate(
                                            locale,
                                            'onboarding.state.later',
                                        )}
                                    </Button>
                                )}
                                {state !== undefined && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        variant="ghost"
                                        disabled={pendingStep !== null}
                                        onClick={() =>
                                            void updateStep(step.id, 'pending')
                                        }
                                    >
                                        {translate(
                                            locale,
                                            'onboarding.state.restore',
                                        )}
                                    </Button>
                                )}
                                {isPending && (
                                    <span className="text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'onboarding.state.saving',
                                        )}
                                    </span>
                                )}
                                {state === 'skipped' && (
                                    <span className="text-xs text-muted-foreground">
                                        {translate(
                                            locale,
                                            'onboarding.state.skipped',
                                        )}
                                    </span>
                                )}
                            </div>
                        </article>
                    );
                })}
            </div>

            <p
                className="mt-4 min-h-5 text-xs text-muted-foreground"
                role="status"
                aria-live="polite"
            >
                {message}
            </p>
        </section>
    );
}
