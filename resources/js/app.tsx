import { createInertiaApp } from '@inertiajs/react';
import { initializePlatformIntelligenceTracking } from '@/lib/platform-intelligence';
import { Toaster } from '@/components/ui/sonner';
import { RequiredFieldMotionIndicators } from '@/components/required-field-motion-indicators';
import { TooltipProvider } from '@/components/ui/tooltip';
import { AssistantShell } from '@/components/ai/assistant-host';
import { initializeTheme } from '@/hooks/use-appearance';
import { initializeLenyaPalette } from '@/hooks/use-lenya-palette';
import '../css/article-content.css';
import { registerPwa } from '@/pwa/register';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicArticleLayout from '@/layouts/public-article-layout';
import DocsLayout from '@/layouts/docs-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name === 'ai/index':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('articles/'):
                return PublicArticleLayout;
            case name.startsWith('docs/'):
                return DocsLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout, AssistantShell];
            case name === 'club' || name.startsWith('club/'):
                // Club pages provide AppLayout themselves to preserve their
                // page-specific breadcrumbs; keep the shared assistant shell
                // without mounting a second navigation sidebar.
                return [AssistantShell];
            default:
                return [AppLayout, AssistantShell];
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                <>
                    <svg
                        aria-hidden="true"
                        className="lenya-page-glass-filter-defs"
                        width="0"
                        height="0"
                        focusable="false"
                    >
                        <defs>
                            <filter
                                id="lenya-page-glass-distortion"
                                x="0%"
                                y="0%"
                                width="100%"
                                height="100%"
                            >
                                <feTurbulence
                                    type="fractalNoise"
                                    baseFrequency="0.006 0.006"
                                    numOctaves="2"
                                    seed="92"
                                    result="noise"
                                />
                                <feGaussianBlur
                                    in="noise"
                                    stdDeviation="2"
                                    result="blurred"
                                />
                                <feDisplacementMap
                                    in="SourceGraphic"
                                    in2="blurred"
                                    scale="45"
                                    xChannelSelector="R"
                                    yChannelSelector="G"
                                />
                            </filter>
                        </defs>
                    </svg>
                    {app}
                    <RequiredFieldMotionIndicators />
                    <Toaster />
                </>
            </TooltipProvider>
        );
    },
    // Keep route changes inside the persistent app shell without global loading UI.
    progress: false,
});

function initializeFocusModality(): void {
    if (typeof document === 'undefined') return;

    const root = document.documentElement;
    root.dataset.inputModality = 'pointer';

    document.addEventListener(
        'pointerdown',
        () => {
            root.dataset.inputModality = 'pointer';
        },
        true,
    );

    document.addEventListener(
        'keydown',
        (event) => {
            if (
                event.key === 'Tab' ||
                !['Shift', 'Control', 'Alt', 'Meta'].includes(event.key)
            ) {
                root.dataset.inputModality = 'keyboard';
            }
        },
        true,
    );
}

initializeFocusModality();
initializeTheme();
initializeLenyaPalette();
registerPwa();
initializePlatformIntelligenceTracking();
