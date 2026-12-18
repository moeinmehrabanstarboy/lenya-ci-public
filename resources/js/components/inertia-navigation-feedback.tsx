import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Persistent navigation feedback for authenticated Inertia visits.
 * The application shell stays mounted while this indicator communicates that
 * only the current page payload is being exchanged.
 */
export function InertiaNavigationFeedback() {
    const [isNavigating, setIsNavigating] = useState(false);

    useEffect(() => {
        const removeStartListener = router.on('start', () => {
            setIsNavigating(true);
        });
        const removeFinishListener = router.on('finish', () => {
            setIsNavigating(false);
        });

        return () => {
            removeStartListener();
            removeFinishListener();
        };
    }, []);

    if (!isNavigating) {
        return null;
    }

    return (
        <div
            className="lenya-inertia-navigation"
            role="progressbar"
            aria-label="در حال جابه‌جایی بین بخش‌ها"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuetext="در حال دریافت محتوای صفحه"
        >
            <span className="lenya-inertia-navigation-bar" />
            <span className="sr-only" role="status" aria-live="polite">
                در حال آماده‌سازی بخش بعدی
            </span>
        </div>
    );
}
