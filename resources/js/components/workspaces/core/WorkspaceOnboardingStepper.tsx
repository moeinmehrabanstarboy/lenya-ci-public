import { usePage } from '@inertiajs/react';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type Props = {
    steps: string[];
    activeStep: number;
    onStepChange: (step: number) => void;
};

export default function WorkspaceOnboardingStepper({
    steps,
    activeStep,
    onStepChange,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );

    return (
        <nav
            dir={direction}
            className="workspace-onboarding-stepper"
            aria-label={translate(locale, 'workspace.onboardingStepper.aria')}
        >
            <ol className={steps.length <= 4 ? 'workspace-onboarding-step-list grid grid-cols-2 gap-2 sm:grid-cols-4' : 'workspace-onboarding-step-list grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6'}>
                {steps.map((step, index) => {
                    const active = index === activeStep;
                    const complete = index < activeStep;
                    return (
                        <li key={step}>
                            <button
                                type="button"
                                aria-current={active ? 'step' : undefined}
                                onClick={() => onStepChange(index)}
                                className={[
                                    'workspace-onboarding-step flex min-h-16 w-full items-center gap-2 rounded-lg border px-3 py-2 text-start text-sm transition-colors',
                                    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                                    active
                                        ? 'border-primary bg-primary/5 text-foreground'
                                        : 'border-border bg-card text-muted-foreground hover:bg-muted',
                                ].join(' ')}
                            >
                                <span
                                    className={[
                                        'workspace-onboarding-step-number flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                                        active || complete
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-muted text-muted-foreground',
                                    ].join(' ')}
                                >
                                    {complete
                                        ? '✓'
                                        : numberFormatter.format(index + 1)}
                                </span>
                                <span className="leading-5">{step}</span>
                            </button>
                        </li>
                    );
                })}
            </ol>
            <p className="sr-only" aria-live="polite">
                {translate(locale, 'workspace.onboardingStepper.announce', {
                    current: numberFormatter.format(activeStep + 1),
                    total: numberFormatter.format(steps.length),
                    step: steps[activeStep] ?? '',
                })}
            </p>
        </nav>
    );
}
