import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Check,
    ChevronLeft,
    ChevronRight,
    CircleHelp,
    Sparkles,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import {
    resolveContextualArticle,
    resolveContextualSpotlightTargets,
} from '@/lib/contextual-article-routes';
import {
    normalizeContextualHelpPath,
    resolveContextualHelpAccountSpotlightTargets,
    resolveContextualHelpGuide,
    type GuideId,
} from '@/lib/contextual-help-routes';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type ContextualHelpPageProps = {
    locale?: string;
    permissions?: {
        canRequest?: boolean;
    };
    canViewFinancials?: boolean;
    canManageFinancials?: boolean;
    canManage?: boolean;
    canManageConfiguration?: boolean;
    canCreate?: boolean;
    canManageRoles?: boolean;
    canManageInventory?: boolean;
    canPay?: boolean;
    uxPreferences?: {
        contextualHelpDismissed?: string[];
    };
};

const GUIDE_SPOTLIGHT_TARGETS: Record<GuideId, string[]> = {
    dashboard: [
        'dashboard-profile',
        'dashboard-layout',
        'dashboard-workspaces',
    ],
    appearance: [
        'appearance-mode',
        'appearance-palette',
        'appearance-language',
    ],
    assistant: ['assistant-chat', 'assistant-composer', 'assistant-context'],
    account: [
        'account-profile-form',
        'account-profile-fields',
        'account-profile-save',
    ],
    finance: ['finance-overview', 'finance-transactions', 'finance-reports'],
    store: ['store-overview', 'store-metrics', 'store-sections'],
    restaurant: [
        'restaurant-overview',
        'restaurant-metrics',
        'restaurant-workflows',
    ],
    hospitality: [
        'hospitality-overview',
        'hospitality-metrics',
        'hospitality-navigation',
    ],
    gaming: ['gaming-overview', 'gaming-metrics', 'gaming-primary-workspace'],
    manufacturing: [
        'manufacturing-overview',
        'manufacturing-schedule',
        'manufacturing-navigation',
    ],
    operations: [
        'operations-overview-overview',
        'operations-overview-metrics',
        'operations-overview-primary-task',
    ],
    procurement: [
        'procurement-overview',
        'procurement-create',
        'procurement-request-form',
        'procurement-requests',
    ],
    'cash-register': [
        'operations-cash-register-overview',
        'cash-register-open-shift',
        'cash-register-movement',
        'cash-register-shifts',
    ],
    pos: [
        'operations-pos-overview',
        'pos-sale-draft',
        'pos-finalization-account',
        'pos-finalization',
    ],
    purchasing: [
        'operations-purchasing-overview',
        'purchasing-order-draft',
        'purchasing-receive',
        'purchasing-orders',
    ],
    workspace: [
        'workspace-overview',
        'workspace-list',
        'workspace-actions',
        'workspace-members',
    ],
    admin: ['admin-overview', 'admin-users', 'admin-shortcuts'],
    general: ['general-overview', 'general-search', 'general-guides'],
    notifications: [
        'notification-settings-overview',
        'notification-settings-options',
    ],
    announcements: ['announcements-overview', 'announcements-inbox'],
};

const CONTEXTUAL_HELP_INTRO_DELAY_MS = 3000;
const CONTEXTUAL_HELP_INTRO_VISIBLE_MS = 6000;
const CONTEXTUAL_HELP_INTRO_COUNTDOWN_INTERVAL_MS = 200;
const CONTEXTUAL_HELP_INTRO_EXIT_MS = 840;

export default function ContextualHelp() {
    const { url, props } = usePage<ContextualHelpPageProps>();
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const preferences = props.uxPreferences;
    const guideId = resolveContextualHelpGuide(url);
    const contextualArticleSlug = resolveContextualArticle(url);
    const guideKey = 'contextualHelp.' + guideId;
    const guideText = (key: string) => translate(locale, guideKey + '.' + key);
    const commonText = (key: string) =>
        translate(locale, 'contextualHelp.' + key);
    const tips = guideText('tips')
        .split('\n')
        .map((tip) => tip.trim())
        .filter(Boolean);
    const currentPath = normalizeContextualHelpPath(url);
    const accountSpotlightTargets =
        resolveContextualHelpAccountSpotlightTargets(currentPath);
    const routeSpotlightTargets = resolveContextualSpotlightTargets(
        currentPath,
        {
            canManage: props.canManage,
            canManageConfiguration: props.canManageConfiguration,
            canCreate: props.canCreate,
            canManageRoles: props.canManageRoles,
            canManageInventory: props.canManageInventory,
            canPay: props.canPay,
        },
    );
    const isProcurementPage = guideId === 'procurement';
    const canCreateProcurementRequest = props.permissions?.canRequest !== false;
    const isCashRegisterPage = guideId === 'cash-register';
    const canViewCashRegister = props.canViewFinancials === true;
    const canManageCashRegister = props.canManageFinancials === true;
    const isPosPage = guideId === 'pos';
    const canManagePosOperations = props.canManage === true;
    const canManagePosFinancials = props.canManageFinancials === true;
    const isPurchasingPage = guideId === 'purchasing';
    const canManagePurchasing = props.canManage === true;
    const permissionScopedTargets =
        isProcurementPage && !canCreateProcurementRequest
            ? ['procurement-overview', 'procurement-requests']
            : isCashRegisterPage
              ? !canViewCashRegister
                  ? ['operations-cash-register-overview']
                  : canManageCashRegister
                    ? [
                          'operations-cash-register-overview',
                          'cash-register-open-shift',
                          'cash-register-movement',
                          'cash-register-shifts',
                      ]
                    : [
                          'operations-cash-register-overview',
                          'cash-register-shifts',
                      ]
              : isPosPage
                ? !canManagePosOperations
                    ? ['operations-pos-overview']
                    : canManagePosFinancials
                      ? [
                            'operations-pos-overview',
                            'pos-sale-draft',
                            'pos-finalization-account',
                            'pos-finalization',
                        ]
                      : ['operations-pos-overview', 'pos-sale-draft']
                : isPurchasingPage
                  ? canManagePurchasing
                      ? [
                            'operations-purchasing-overview',
                            'purchasing-order-draft',
                            'purchasing-receive',
                            'purchasing-orders',
                        ]
                      : ['operations-purchasing-overview', 'purchasing-orders']
                  : null;
    const spotlightTargets =
        guideId === 'account'
            ? accountSpotlightTargets
            : (permissionScopedTargets ??
              routeSpotlightTargets ??
              GUIDE_SPOTLIGHT_TARGETS[guideId]);
    const isTenantMembersPage = /^\/tenant\/members(?:\/|$)/.test(currentPath);
    const isWorkspaceMembersPage = /^\/workspaces\/[^/]+\/members$/.test(
        currentPath,
    );
    const stepNumbers = isTenantMembersPage
        ? [1, 2, 3, 4]
        : isWorkspaceMembersPage
          ? props.canManageRoles === true
              ? [1, 2, 3, 4]
              : [1, 2, 3]
          : isProcurementPage
            ? canCreateProcurementRequest
                ? [1, 2, 3, 4]
                : [1, 4]
            : isCashRegisterPage
              ? !canViewCashRegister
                  ? [1]
                  : canManageCashRegister
                    ? [1, 2, 3, 4]
                    : [1, 4]
              : isPosPage
                ? !canManagePosOperations
                    ? [1]
                    : canManagePosFinancials
                      ? [1, 2, 3, 4]
                      : [1, 2]
                : isPurchasingPage
                  ? canManagePurchasing
                      ? [1, 2, 3, 4]
                      : [1, 4]
                  : [1, 2, 3].slice(0, spotlightTargets.length);
    const steps = stepNumbers.map((step) => {
        const stepKey =
            isWorkspaceMembersPage && step === 4
                ? 'contextualHelp.workspaceMembers.step.4'
                : guideKey + '.step.' + step;

        return {
            title: translate(locale, stepKey + '.title'),
            description: translate(locale, stepKey + '.description'),
        };
    });
    const serverDismissed = Array.isArray(preferences?.contextualHelpDismissed)
        ? preferences.contextualHelpDismissed
        : [];
    const [sessionDismissed, setSessionDismissed] = useState<string[]>([]);
    const [open, setOpen] = useState(false);
    const [triggerMounted, setTriggerMounted] = useState(false);
    const [triggerVisible, setTriggerVisible] = useState(false);
    const [triggerExiting, setTriggerExiting] = useState(false);
    const [triggerCountdown, setTriggerCountdown] = useState(
        CONTEXTUAL_HELP_INTRO_VISIBLE_MS / 1000,
    );
    const [step, setStep] = useState(0);
    const [syncStatus, setSyncStatus] = useState<
        'saved' | 'local' | 'saving' | null
    >(null);
    useEffect(() => {
        const showTimer = window.setTimeout(() => {
            setTriggerCountdown(CONTEXTUAL_HELP_INTRO_VISIBLE_MS / 1000);
            setTriggerMounted(true);
            window.requestAnimationFrame(() => setTriggerVisible(true));
        }, CONTEXTUAL_HELP_INTRO_DELAY_MS);

        return () => window.clearTimeout(showTimer);
    }, []);

    useEffect(() => {
        if (!triggerVisible) return;

        const deadline = Date.now() + CONTEXTUAL_HELP_INTRO_VISIBLE_MS;
        const countdownTimer = window.setInterval(() => {
            const secondsRemaining = Math.max(
                0,
                Math.ceil((deadline - Date.now()) / 1000),
            );
            setTriggerCountdown(secondsRemaining);

            if (secondsRemaining === 0) {
                setTriggerVisible(false);
                setTriggerExiting(true);
                window.clearInterval(countdownTimer);
            }
        }, CONTEXTUAL_HELP_INTRO_COUNTDOWN_INTERVAL_MS);

        return () => window.clearInterval(countdownTimer);
    }, [triggerVisible]);

    useEffect(() => {
        if (!triggerMounted || !triggerExiting) return;

        const removeTimer = window.setTimeout(() => {
            setTriggerMounted(false);
            setTriggerExiting(false);
        }, CONTEXTUAL_HELP_INTRO_EXIT_MS);

        return () => window.clearTimeout(removeTimer);
    }, [triggerMounted, triggerExiting]);
    const dismissalInFlight = useRef(false);
    const spotlightTimer = useRef<number | null>(null);
    const spotlightElement = useRef<HTMLElement | null>(null);
    const spotlightAddedTabIndex = useRef(false);
    const spotlightPreviousTabIndex = useRef<string | null>(null);
    const dismissed =
        serverDismissed.includes(guideId) || sessionDismissed.includes(guideId);
    const currentStep = steps[step] ?? steps[0];
    const previousIcon =
        direction === 'rtl' ? (
            <ChevronRight className="size-4" aria-hidden="true" />
        ) : (
            <ChevronLeft className="size-4" aria-hidden="true" />
        );
    const nextIcon =
        direction === 'rtl' ? (
            <ChevronLeft className="size-4" aria-hidden="true" />
        ) : (
            <ChevronRight className="size-4" aria-hidden="true" />
        );

    const clearSpotlight = useCallback(() => {
        if (spotlightTimer.current !== null) {
            window.clearTimeout(spotlightTimer.current);
            spotlightTimer.current = null;
        }

        const activeElement = spotlightElement.current;

        if (activeElement?.isConnected) {
            activeElement.classList.remove('lenya-contextual-spotlight');

            if (spotlightAddedTabIndex.current) {
                activeElement.removeAttribute('tabindex');
            } else if (spotlightPreviousTabIndex.current !== null) {
                activeElement.setAttribute(
                    'tabindex',
                    spotlightPreviousTabIndex.current,
                );
            }
        }

        spotlightElement.current = null;
        spotlightAddedTabIndex.current = false;
        spotlightPreviousTabIndex.current = null;
    }, []);

    const spotlightCurrentStep = (): void => {
        const targetName = spotlightTargets[step];
        const guidedTarget = targetName
            ? document.querySelector<HTMLElement>(
                  '[data-lenya-tour-target="' + targetName + '"]',
              )
            : null;
        const target =
            guidedTarget ??
            document.querySelector<HTMLElement>('#main-content h1, main h1') ??
            document.getElementById('main-content') ??
            document.querySelector<HTMLElement>('main');

        if (!target) {
            toast.error(commonText('spotlightUnavailable'));
            return;
        }

        clearSpotlight();
        setOpen(false);

        spotlightTimer.current = window.setTimeout(() => {
            if (!target.isConnected) {
                toast.error(commonText('spotlightUnavailable'));
                clearSpotlight();
                return;
            }

            const reducedMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)',
            ).matches;
            const previousTabIndex = target.getAttribute('tabindex');
            const needsTemporaryTabIndex =
                previousTabIndex === null &&
                !target.matches(
                    'a, button, input, select, textarea, [tabindex]',
                );

            spotlightPreviousTabIndex.current = previousTabIndex;
            spotlightAddedTabIndex.current = needsTemporaryTabIndex;

            if (needsTemporaryTabIndex) {
                target.setAttribute('tabindex', '-1');
            }

            target.classList.add('lenya-contextual-spotlight');
            target.scrollIntoView({
                behavior: reducedMotion ? 'auto' : 'smooth',
                block: 'center',
                inline: 'nearest',
            });
            target.focus({ preventScroll: true });
            spotlightElement.current = target;
            toast.success(commonText('spotlightStarted'));

            spotlightTimer.current = window.setTimeout(clearSpotlight, 2600);
        }, 180);
    };

    useEffect(() => () => clearSpotlight(), [clearSpotlight]);

    useEffect(() => {
        setStep(0);
        setOpen(false);

        if (guideId !== 'dashboard' || dismissed) {
            return;
        }

        const key = 'lenya-contextual-guide-seen:' + guideId;

        try {
            if (window.sessionStorage.getItem(key)) {
                return;
            }

            window.sessionStorage.setItem(key, '1');
            setOpen(true);
        } catch {
            setOpen(true);
        }
    }, [guideId, dismissed, currentPath]);

    useEffect(() => {
        if (open) {
            recordPlatformFeatureUse(
                'experience',
                'experience.contextual_help.view',
            );
        }
    }, [open, guideId]);

    const saveDismissal = async (): Promise<void> => {
        if (dismissalInFlight.current) {
            return;
        }

        if (dismissed) {
            setOpen(false);
            return;
        }

        dismissalInFlight.current = true;
        setSyncStatus('saving');
        setSessionDismissed((current) =>
            current.includes(guideId) ? current : [...current, guideId],
        );
        setOpen(false);

        try {
            const csrfToken = document
                .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.getAttribute('content');

            if (!csrfToken) {
                setSyncStatus('local');
                return;
            }

            const response = await window.fetch(
                '/settings/preferences/contextual-help',
                {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        guide: guideId,
                        dismissed: true,
                    }),
                },
            );

            if (!response.ok) {
                setSyncStatus('local');
                return;
            }

            setSyncStatus('saved');
            recordPlatformFeatureUse(
                'experience',
                'experience.contextual_help.dismiss',
            );
        } catch {
            setSyncStatus('local');
        } finally {
            dismissalInFlight.current = false;
        }
    };

    return (
        <>
            {triggerMounted ? (
                <Button
                    type="button"
                    variant="outline"
                    className="lenya-contextual-help-trigger lenya-contextual-help-trigger--intro fixed right-auto bottom-24 left-4 z-40 flex size-12 items-center justify-center rounded-2xl p-0 shadow-lg sm:bottom-6"
                    data-visible={triggerVisible}
                    aria-hidden={!triggerVisible}
                    tabIndex={triggerVisible ? 0 : -1}
                    aria-label={commonText('openAria')}
                    onClick={() => {
                        setTriggerVisible(false);
                        setTriggerExiting(true);
                        setOpen(true);
                    }}
                >
                    <CircleHelp className="size-4" aria-hidden="true" />
                    <span
                        className="lenya-contextual-help-trigger-countdown"
                        aria-hidden="true"
                    >
                        {numberFormatter.format(triggerCountdown)}
                    </span>
                    <span className="sr-only">{commonText('button')}</span>
                </Button>
            ) : null}

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent
                    side={direction === 'rtl' ? 'right' : 'left'}
                    dir={direction}
                    className="w-full gap-0 overflow-hidden p-0 sm:max-w-md"
                >
                    <SheetHeader className="shrink-0 border-b border-border p-6 pt-10 text-start">
                        <div className="mb-2 flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <Sparkles className="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle>{guideText('title')}</SheetTitle>
                        <SheetDescription>
                            {guideText('description')}
                        </SheetDescription>
                    </SheetHeader>

                    <div className="min-h-0 flex-1 space-y-6 overflow-y-auto p-6 text-start">
                        <section aria-labelledby="contextual-help-tips">
                            <h3
                                id="contextual-help-tips"
                                className="mb-3 text-sm font-semibold"
                            >
                                {commonText('tipsHeading')}
                            </h3>
                            <ul className="space-y-3">
                                {tips.map((tip, index) => (
                                    <li
                                        key={index}
                                        className="flex gap-2 text-sm leading-7 text-muted-foreground"
                                    >
                                        <Check
                                            className="mt-1 size-4 shrink-0 text-primary"
                                            aria-hidden="true"
                                        />
                                        <span>{tip}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>

                        <section aria-labelledby="contextual-help-tour">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <h3
                                    id="contextual-help-tour"
                                    className="text-sm font-semibold"
                                >
                                    {commonText('tourHeading')}
                                </h3>
                                <span className="text-xs text-muted-foreground">
                                    {commonText('stepCount')
                                        .replace(
                                            '{current}',
                                            numberFormatter.format(step + 1),
                                        )
                                        .replace(
                                            '{total}',
                                            numberFormatter.format(
                                                steps.length,
                                            ),
                                        )}
                                </span>
                            </div>
                            <div
                                className="mb-4 h-1.5 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label={commonText('progressAria')}
                                aria-valuemin={0}
                                aria-valuemax={steps.length}
                                aria-valuenow={step + 1}
                            >
                                <div
                                    className="h-full rounded-full bg-primary transition-[width]"
                                    style={{
                                        width: `${((step + 1) / steps.length) * 100}%`,
                                    }}
                                />
                            </div>
                            <div className="rounded-xl border border-border bg-muted/30 p-4">
                                <p className="mb-1 text-sm font-semibold">
                                    {currentStep.title}
                                </p>
                                <p className="text-sm leading-7 text-muted-foreground">
                                    {currentStep.description}
                                </p>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <Button
                                    type="button"
                                    size="sm"
                                    className="min-h-11"
                                    variant="outline"
                                    onClick={spotlightCurrentStep}
                                >
                                    <Sparkles
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {commonText('spotlightAction')}
                                </Button>
                            </div>
                            <div className="mt-4 flex items-center justify-between gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={step === 0}
                                    onClick={() =>
                                        setStep((current) =>
                                            Math.max(0, current - 1),
                                        )
                                    }
                                >
                                    {previousIcon}
                                    {commonText('previous')}
                                </Button>
                                {step < steps.length - 1 ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        onClick={() =>
                                            setStep((current) =>
                                                Math.min(
                                                    steps.length - 1,
                                                    current + 1,
                                                ),
                                            )
                                        }
                                    >
                                        {commonText('next')}
                                        {nextIcon}
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        disabled={syncStatus === 'saving'}
                                        onClick={() => void saveDismissal()}
                                    >
                                        {commonText('finish')}
                                        <Check
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                )}
                            </div>
                        </section>
                    </div>
                    <div className="shrink-0 space-y-3 border-t border-border bg-background px-6 py-4">
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={syncStatus === 'saving'}
                            className="min-h-11 w-full justify-start"
                            onClick={() => void saveDismissal()}
                        >
                            {commonText('dismissAuto')}
                        </Button>
                        {contextualArticleSlug ? (
                            <Link
                                href={'/docs/' + contextualArticleSlug}
                                className="flex min-h-11 w-full items-center gap-2 rounded-md px-2 text-sm font-medium text-primary underline-offset-4 hover:bg-accent/50 hover:underline"
                            >
                                <BookOpen
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {commonText('relatedGuide')}
                            </Link>
                        ) : null}
                        <Link
                            href="/docs"
                            className="flex min-h-11 w-full items-center gap-2 rounded-md px-2 text-sm font-medium text-primary underline-offset-4 hover:bg-accent/50 hover:underline"
                        >
                            <BookOpen className="size-4" aria-hidden="true" />
                            {commonText('learningCenter')}
                        </Link>
                        <p
                            className="min-h-5 text-xs text-muted-foreground"
                            role="status"
                            aria-live="polite"
                        >
                            {syncStatus ? commonText(syncStatus) : ''}
                        </p>
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
