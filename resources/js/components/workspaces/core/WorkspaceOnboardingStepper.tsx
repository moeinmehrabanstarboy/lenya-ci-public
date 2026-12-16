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
    return (
        <nav
            className="workspace-onboarding-stepper"
            aria-label="مراحل ایجاد فضای کسب‌وکار"
        >
            <ol className="workspace-onboarding-step-list grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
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
                                    'workspace-onboarding-step flex min-h-16 w-full items-center gap-2 rounded-lg border px-3 py-2 text-right text-sm transition-colors',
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
                                        : (index + 1).toLocaleString('fa-IR')}
                                </span>
                                <span className="leading-5">{step}</span>
                            </button>
                        </li>
                    );
                })}
            </ol>
            <p className="sr-only" aria-live="polite">
                مرحله {(activeStep + 1).toLocaleString('fa-IR')} از{' '}
                {steps.length.toLocaleString('fa-IR')}: {steps[activeStep]}
            </p>
        </nav>
    );
}
