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
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type GuideId =
    | 'dashboard'
    | 'appearance'
    | 'assistant'
    | 'account'
    | 'finance'
    | 'workspace'
    | 'admin'
    | 'general';

type ContextualHelpPageProps = {
    locale?: string;
    uxPreferences?: {
        contextualHelpDismissed?: string[];
    };
};

function resolveGuide(url: string): GuideId {
    const path = url.split(/[?#]/, 1)[0].replace(/\/+$/, '') || '/';

    if (path === '/dashboard' || path.startsWith('/dashboard/')) {
        return 'dashboard';
    }

    if (path.startsWith('/settings/appearance')) {
        return 'appearance';
    }

    if (
        /^\/settings\/(?:profile|avatar|privacy|security|password|sessions)(?:\/|$)/.test(
            path,
        ) ||
        path === '/personal-account' ||
        path.startsWith('/personal-account/')
    ) {
        return 'account';
    }

    if (path.startsWith('/ai') || path.startsWith('/assistant')) {
        return 'assistant';
    }

    if (path.startsWith('/personal-finance')) {
        return 'finance';
    }

    if (path.startsWith('/admin')) {
        return 'admin';
    }

    if (
        path.startsWith('/tenant') ||
        path.startsWith('/workspace') ||
        path.startsWith('/workspaces') ||
        path === '/branches' ||
        path.startsWith('/branches/') ||
        path.startsWith('/organizations/') ||
        path.startsWith('/invitations/') ||
        path.startsWith('/workspace-ownership-transfers/') ||
        path.startsWith('/projects')
    ) {
        return 'workspace';
    }

    return 'general';
}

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
    workspace: [
        'workspace-overview',
        'workspace-list',
        'workspace-actions',
        'workspace-members',
    ],
    admin: ['admin-overview', 'admin-users', 'admin-shortcuts'],
    general: ['general-overview', 'general-search', 'general-guides'],
};

const CONTEXTUAL_GUIDE_ARTICLES: readonly {
    pattern: RegExp;
    slug: string;
}[] = [
    { pattern: /^\/features(?:\/|$)/, slug: 'start-with-lenya' },
    { pattern: /^\/personal-account(?:\/|$)/, slug: 'account-profile' },
    {
        pattern:
            /^\/settings\/(?:profile|avatar|privacy|security|password|sessions)(?:\/|$)/,
        slug: 'account-profile',
    },
    {
        pattern: /^\/settings\/notifications(?:\/|$)/,
        slug: 'notifications-and-activity',
    },
    { pattern: /^\/settings\/feedback(?:\/|$)/, slug: 'troubleshooting' },
    { pattern: /^\/search(?:\/|$)/, slug: 'dashboard-and-workspaces' },
    { pattern: /^\/(?:pricing)(?:\/|$)/, slug: 'plans-and-subscriptions' },
    { pattern: /^\/docs(?:\/|$)/, slug: 'getting-started' },
    {
        pattern: /^\/(?:plans|subscription)(?:\/|$)/,
        slug: 'plans-and-subscriptions',
    },
    { pattern: /^\/missions(?:\/|$)/, slug: 'missions-and-rewards' },
    { pattern: /^\/club\/flame(?:\/|$)/, slug: 'flame-assistant' },
    { pattern: /^\/club\/games(?:\/|$)/, slug: 'missions-and-rewards' },
    { pattern: /^\/rewards(?:\/|$)/, slug: 'missions-and-rewards' },
    { pattern: /^\/club(?:\/|$)/, slug: 'start-with-lenya' },
    { pattern: /^\/admin(?:\/|$)/, slug: 'platform-growth-management' },
    { pattern: /^\/personal-finance(?:\/|$)/, slug: 'personal-finance' },
    { pattern: /^\/(?:ai|assistant)(?:\/|$)/, slug: 'flame-assistant' },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/restaurant(?:\/|$)/,
        slug: 'restaurant-operations',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branches\/[^/]+\/hospitality(?:\/|$)/,
        slug: 'hospitality-operations',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/manufacturing(?:\/|$)/,
        slug: 'manufacturing-and-production',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/projects(?:\/|$)/,
        slug: 'project-accounting',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store-catalog(?:\/|$)/,
        slug: 'store-catalog-and-inventory',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/store(?:\/|$)/,
        slug: 'store-purchasing-and-sales',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/payroll(?:\/|$)/,
        slug: 'payroll-and-workforce',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/operations(?:\/|$)/,
        slug: 'business-operations',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/(?:financial-accounts|ledger|budgets|financial-categories|cost-centers|financial-reports)(?:\/|$)/,
        slug: 'advanced-finance',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/(?:members|roles|permissions|invitations)(?:\/|$)/,
        slug: 'members-and-access',
    },
    {
        pattern:
            /^\/workspaces\/[^/]+\/(?:settings|organization|branding|branches|industry-pack)(?:\/|$)/,
        slug: 'workspaces-and-branches',
    },
    {
        pattern:
            /^\/(?:invitations|workspace-ownership-transfers|workspace\/switch|tenant\/switch)(?:\/|$)/,
        slug: 'workspaces-and-branches',
    },
    {
        pattern: /^\/dashboard\/activity(?:\/|$)/,
        slug: 'notifications-and-activity',
    },
    {
        pattern: /^\/announcements(?:\/|$)/,
        slug: 'announcements',
    },
    {
        pattern: /^\/workspaces\/[^/]+\/branch-reports(?:\/|$)/,
        slug: 'financial-reports-and-data',
    },
    {
        pattern: /^\/branches\/[^/]+\/members(?:\/|$)/,
        slug: 'members-and-access',
    },
    {
        pattern: /^\/branches\/[^/]+\/transfers(?:\/|$)/,
        slug: 'workspaces-and-branches',
    },
    { pattern: /^\/tenant\/members(?:\/|$)/, slug: 'members-and-access' },
    { pattern: /^\/workspaces(?:\/|$)/, slug: 'workspaces-and-branches' },
];

function resolveContextualArticle(url: string): string | null {
    const path = url.split(/[?#]/, 1)[0].replace(/\/+$/, '') || '/';

    return (
        CONTEXTUAL_GUIDE_ARTICLES.find(({ pattern }) => pattern.test(path))
            ?.slug ?? null
    );
}

export default function ContextualHelp() {
    const { url, props } = usePage<ContextualHelpPageProps>();
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const preferences = props.uxPreferences;
    const guideId = resolveGuide(url);
    const contextualArticleSlug = resolveContextualArticle(url);
    const guideKey = 'contextualHelp.' + guideId;
    const guideText = (key: string) => translate(locale, guideKey + '.' + key);
    const commonText = (key: string) =>
        translate(locale, 'contextualHelp.' + key);
    const tips = guideText('tips')
        .split('\n')
        .map((tip) => tip.trim())
        .filter(Boolean);
    const currentPath = url.split(/[?#]/, 1)[0];
    const accountSpotlightTargets = currentPath.startsWith('/settings/security')
        ? [
              'account-security-password',
              'account-security-sessions',
              'account-security-methods',
          ]
        : currentPath.startsWith('/settings/privacy')
          ? [
                'account-privacy-consent',
                'account-privacy-export',
                'account-privacy-account-links',
            ]
          : [
                'account-profile-form',
                'account-profile-fields',
                'account-profile-save',
            ];
    const spotlightTargets =
        guideId === 'account'
            ? accountSpotlightTargets
            : GUIDE_SPOTLIGHT_TARGETS[guideId];
    const isTenantMembersPage = /^\/tenant\/members(?:\/|$)/.test(currentPath);
    const stepNumbers = isTenantMembersPage ? [1, 2, 3, 4] : [1, 2, 3];
    const steps = stepNumbers.map((step) => ({
        title: guideText('step.' + step + '.title'),
        description: guideText('step.' + step + '.description'),
    }));
    const serverDismissed = Array.isArray(preferences?.contextualHelpDismissed)
        ? preferences.contextualHelpDismissed
        : [];
    const [sessionDismissed, setSessionDismissed] = useState<string[]>([]);
    const [open, setOpen] = useState(false);
    const [step, setStep] = useState(0);
    const [syncStatus, setSyncStatus] = useState<
        'saved' | 'local' | 'saving' | null
    >(null);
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
    }, [guideId, dismissed]);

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
            <Button
                type="button"
                variant="outline"
                className={
                    'fixed bottom-24 z-40 h-12 rounded-full px-4 shadow-lg sm:bottom-6 ' +
                    (direction === 'rtl' ? 'right-4' : 'left-4')
                }
                aria-label={commonText('openAria')}
                onClick={() => setOpen(true)}
            >
                <CircleHelp className="size-4" aria-hidden="true" />
                <span>{commonText('button')}</span>
            </Button>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent
                    side={direction === 'rtl' ? 'right' : 'left'}
                    dir={direction}
                    className="w-full overflow-y-auto p-0 sm:max-w-md"
                >
                    <SheetHeader className="border-b border-border p-6 pt-10 text-start">
                        <div className="mb-2 flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <Sparkles className="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle>{guideText('title')}</SheetTitle>
                        <SheetDescription>
                            {guideText('description')}
                        </SheetDescription>
                    </SheetHeader>

                    <div className="space-y-6 p-6 text-start">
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

                        <div className="space-y-3 border-t border-border pt-4">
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
                                    className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary underline-offset-4 hover:underline"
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
                                className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary underline-offset-4 hover:underline"
                            >
                                <BookOpen
                                    className="size-4"
                                    aria-hidden="true"
                                />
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
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
