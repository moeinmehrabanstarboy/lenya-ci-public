import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import {
    openDraftCleanupChannel,
    purgeDraftsForUser,
    purgeExpiredDrafts,
} from '@/pwa/drafts';

type InstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{
        outcome: 'accepted' | 'dismissed';
        platform: string;
    }>;
};

const ACTIVE_USER_STORAGE_KEY = 'lenya:pwa:active-user-id';
const OFFLINE_LOCALE_STORAGE_KEY = 'lenya-locale';

let deferredInstallPrompt: InstallPromptEvent | null = null;

if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredInstallPrompt = event as InstallPromptEvent;
        window.dispatchEvent(new Event('lenya:pwa-install-ready'));
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        window.dispatchEvent(new Event('lenya:pwa-app-installed'));
    });
}

export function PwaStatus() {
    const pageProps = usePage<{
        auth: { user: { id: number } | null };
        locale?: string;
    }>().props;
    const userId = pageProps.auth.user?.id ?? null;
    const locale = normalizeLocale(pageProps.locale);
    const direction = localeDirection(locale);
    const [isOnline, setIsOnline] = useState(
        () => typeof navigator === 'undefined' || navigator.onLine,
    );
    const [installAvailable, setInstallAvailable] = useState(false);
    const [isAppleMobile, setIsAppleMobile] = useState(false);
    const [isStandalone, setIsStandalone] = useState(false);
    const [isInstalled, setIsInstalled] = useState(false);
    const [showInstallGuide, setShowInstallGuide] = useState(false);
    const [updateAvailable, setUpdateAvailable] = useState(false);
    const [updateActivated, setUpdateActivated] = useState(false);
    const updateRequested = useRef(false);

    useEffect(() => {
        try {
            window.localStorage.setItem(OFFLINE_LOCALE_STORAGE_KEY, locale);
        } catch {
            // Offline language preference is an enhancement; keep the server locale.
        }
    }, [locale]);

    useEffect(() => {
        const currentUserId = userId === null ? null : String(userId);
        const cleanupChannel = openDraftCleanupChannel((previousUserId) => {
            void purgeDraftsForUser(previousUserId).catch(() => undefined);
        });

        try {
            const previousUserId = window.sessionStorage.getItem(
                ACTIVE_USER_STORAGE_KEY,
            );

            if (previousUserId && previousUserId !== currentUserId) {
                void purgeDraftsForUser(previousUserId).catch(() => undefined);
                cleanupChannel?.announceUserPurge(previousUserId);
            }

            if (currentUserId) {
                window.sessionStorage.setItem(
                    ACTIVE_USER_STORAGE_KEY,
                    currentUserId,
                );
            } else {
                window.sessionStorage.removeItem(ACTIVE_USER_STORAGE_KEY);
            }
        } catch {
            // Session storage is optional; draft APIs still require an explicit scope.
        }

        void purgeExpiredDrafts().catch(() => undefined);

        return () => cleanupChannel?.close();
    }, [userId]);

    useEffect(() => {
        const syncOnline = () => setIsOnline(navigator.onLine);
        const syncInstallPrompt = () =>
            setInstallAvailable(Boolean(deferredInstallPrompt));
        const installed = () => {
            setIsInstalled(true);
            setInstallAvailable(false);
            setShowInstallGuide(false);
        };
        const updateReady = () => setUpdateAvailable(true);
        const controllerChanged = () => {
            if (updateRequested.current) {
                setUpdateAvailable(false);
                setUpdateActivated(true);
            }
        };

        const userAgent = navigator.userAgent;
        const appleMobile =
            /iPhone|iPad|iPod/i.test(userAgent) ||
            (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const standalone =
            window.matchMedia('(display-mode: standalone)').matches ||
            Boolean(
                (navigator as Navigator & { standalone?: boolean }).standalone,
            );

        setIsAppleMobile(appleMobile);
        setIsStandalone(standalone);
        syncInstallPrompt();
        syncOnline();

        window.addEventListener('online', syncOnline);
        window.addEventListener('offline', syncOnline);
        window.addEventListener('lenya:pwa-install-ready', syncInstallPrompt);
        window.addEventListener('lenya:pwa-app-installed', installed);
        window.addEventListener('lenya:pwa-update-available', updateReady);
        window.addEventListener(
            'lenya:pwa-controller-change',
            controllerChanged,
        );

        return () => {
            window.removeEventListener('online', syncOnline);
            window.removeEventListener('offline', syncOnline);
            window.removeEventListener(
                'lenya:pwa-install-ready',
                syncInstallPrompt,
            );
            window.removeEventListener('lenya:pwa-app-installed', installed);
            window.removeEventListener(
                'lenya:pwa-update-available',
                updateReady,
            );
            window.removeEventListener(
                'lenya:pwa-controller-change',
                controllerChanged,
            );
        };
    }, []);

    async function installApplication(): Promise<void> {
        if (!deferredInstallPrompt) {
            return;
        }

        try {
            await deferredInstallPrompt.prompt();
            const choice = await deferredInstallPrompt.userChoice;
            if (choice.outcome === 'accepted') {
                setIsInstalled(true);
            }
        } catch {
            // The browser may dismiss or invalidate an install prompt at any time.
        } finally {
            deferredInstallPrompt = null;
            setInstallAvailable(false);
        }
    }

    async function activateUpdate(): Promise<void> {
        const registration = await navigator.serviceWorker.getRegistration('/');

        if (registration?.waiting) {
            updateRequested.current = true;
            registration.waiting.postMessage({ type: 'LENYA_SKIP_WAITING' });
        }
    }

    const showInstallAction =
        !isStandalone && !isInstalled && (installAvailable || isAppleMobile);

    if (
        isOnline &&
        !showInstallAction &&
        !updateAvailable &&
        !updateActivated &&
        !showInstallGuide
    ) {
        return null;
    }

    return (
        <div
            className="fixed inset-x-4 bottom-4 z-[100] mx-auto flex max-w-xl flex-col gap-2"
            dir={direction}
        >
            {!isOnline && (
                <div
                    className="rounded-2xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white shadow-xl"
                    role="status"
                    aria-live="polite"
                >
                    {translate(locale, 'pwa.offline.message')}
                </div>
            )}

            {updateAvailable && (
                <div
                    className="flex items-center justify-between gap-3 rounded-2xl border border-teal-800 bg-teal-950 px-4 py-3 text-sm text-white shadow-xl"
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    <span>{translate(locale, 'pwa.update.available')}</span>
                    <button
                        type="button"
                        onClick={() => void activateUpdate()}
                        className="shrink-0 rounded-xl bg-white px-3 py-2 font-semibold text-teal-950 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    >
                        {translate(locale, 'pwa.update.action')}
                    </button>
                </div>
            )}

            {updateActivated && (
                <div
                    className="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    <span>{translate(locale, 'pwa.update.activated')}</span>
                    <button
                        type="button"
                        onClick={() => window.location.reload()}
                        className="shrink-0 rounded-xl bg-slate-900 px-3 py-2 font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 dark:bg-white dark:text-slate-900"
                    >
                        {translate(locale, 'pwa.update.reload')}
                    </button>
                </div>
            )}

            {showInstallAction && (
                <div className="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    <span>{translate(locale, 'pwa.install.description')}</span>
                    {installAvailable ? (
                        <button
                            type="button"
                            onClick={() => void installApplication()}
                            className="shrink-0 rounded-xl bg-slate-900 px-3 py-2 font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 dark:bg-white dark:text-slate-900"
                        >
                            {translate(locale, 'pwa.install.action')}
                        </button>
                    ) : (
                        <button
                            type="button"
                            onClick={() =>
                                setShowInstallGuide((visible) => !visible)
                            }
                            className="shrink-0 rounded-xl bg-slate-900 px-3 py-2 font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 dark:bg-white dark:text-slate-900"
                            aria-expanded={showInstallGuide}
                        >
                            {translate(locale, 'pwa.install.guideAction')}
                        </button>
                    )}
                </div>
            )}

            {showInstallGuide && isAppleMobile && (
                <div
                    className="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm leading-7 text-slate-700 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                    role="region"
                    aria-label={translate(locale, 'pwa.install.guide.label')}
                >
                    {translate(locale, 'pwa.install.guide.instruction')}
                </div>
            )}
        </div>
    );
}
