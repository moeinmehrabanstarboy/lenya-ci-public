function announce(name: string): void {
    window.dispatchEvent(new Event(name));
}

export function registerPwa(): void {
    if (
        typeof window === 'undefined' ||
        !import.meta.env.PROD ||
        !('serviceWorker' in navigator)
    ) {
        return;
    }

    const register = (): void => {
        void navigator.serviceWorker
            .register('/sw.js', {
                scope: '/',
                updateViaCache: 'none',
            })
            .then((registration) => {
                const announceUpdate = (): void => {
                    announce('lenya:pwa-update-available');
                };

                if (
                    registration.waiting &&
                    navigator.serviceWorker.controller
                ) {
                    announceUpdate();
                }

                registration.addEventListener('updatefound', () => {
                    const worker = registration.installing;

                    worker?.addEventListener('statechange', () => {
                        if (
                            worker.state === 'installed' &&
                            navigator.serviceWorker.controller
                        ) {
                            announceUpdate();
                        }
                    });
                });

                navigator.serviceWorker.addEventListener(
                    'controllerchange',
                    () => {
                        announce('lenya:pwa-controller-change');
                    },
                );
            })
            .catch(() => {
                // PWA enhancement failure must never block the regular application.
            });
    };

    if (document.readyState === 'complete') {
        register();
    } else {
        window.addEventListener('load', register, { once: true });
    }
}
