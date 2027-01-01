import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';

export type OnboardingStep =
    | 'profile'
    | 'appearance'
    | 'workspace'
    | 'learning';

const inFlightSteps = new Set<OnboardingStep>();
const completedStepsThisSession = new Set<OnboardingStep>();

export function forgetOnboardingStepCompletion(step: OnboardingStep): void {
    completedStepsThisSession.delete(step);
}

/**
 * Mark an onboarding step complete only after the product action or page visit
 * that fulfills it has actually succeeded. Server preferences remain the
 * source of truth; this module only avoids duplicate requests within this tab.
 */
export async function markOnboardingStepCompleted(
    step: OnboardingStep,
): Promise<boolean> {
    if (completedStepsThisSession.has(step)) return true;
    if (inFlightSteps.has(step)) return false;

    if (typeof document === 'undefined' || typeof fetch !== 'function') {
        return false;
    }

    const csrfToken = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;

    if (!csrfToken) return false;

    inFlightSteps.add(step);

    try {
        const response = await fetch('/settings/preferences/onboarding', {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ step, state: 'completed' }),
        });

        if (!response.ok) return false;

        completedStepsThisSession.add(step);
        recordPlatformFeatureUse(
            'experience',
            'experience.onboarding.step.complete',
        );

        if (typeof window !== 'undefined') {
            window.dispatchEvent(
                new CustomEvent('lenya:onboarding-step-completed', {
                    detail: { step },
                }),
            );
        }

        return true;
    } catch {
        return false;
    } finally {
        inFlightSteps.delete(step);
    }
}
