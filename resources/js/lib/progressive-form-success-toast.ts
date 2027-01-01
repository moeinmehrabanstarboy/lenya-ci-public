import { router } from '@inertiajs/react';
import { toast } from 'sonner';

type ProgressiveFormVisitDetail = {
    visit?: {
        method?: string;
    };
    page?: {
        props?: {
            flash?: {
                toast?: unknown;
                success?: unknown;
            };
        };
    };
};

function detailOf(event: Event): ProgressiveFormVisitDetail {
    return (event as CustomEvent<ProgressiveFormVisitDetail>).detail ?? {};
}

/**
 * Show one polished confirmation after an Inertia form submission succeeds.
 * Existing server-provided toast/flash messages take precedence.
 */
export function attachProgressiveFormSuccessToast(
    form: HTMLFormElement,
): () => void {
    let submitIntent = false;
    let requestStarted = false;
    let intentFrame: number | null = null;

    const clearSubmitIntent = () => {
        submitIntent = false;
        if (intentFrame !== null) {
            window.cancelAnimationFrame(intentFrame);
            intentFrame = null;
        }
    };

    const handleSubmit = (event: Event) => {
        // The progressive flow's capture listener prevents incomplete steps.
        if (event.defaultPrevented) return;

        clearSubmitIntent();
        submitIntent = true;
        // Inertia starts the visit during the same event turn; clearing on the
        // next frame avoids losing the intent before its start event is emitted.
        intentFrame = window.requestAnimationFrame(() => {
            submitIntent = false;
            intentFrame = null;
        });
    };

    const removeStart = router.on('start', (event) => {
        if (!submitIntent) return;

        const method = detailOf(event).visit?.method?.toLowerCase();
        if (!method || method === 'get') return;

        requestStarted = true;
        submitIntent = false;
    });

    const removeSuccess = router.on('success', (event) => {
        if (!requestStarted) return;

        requestStarted = false;
        const flash = detailOf(event).page?.props?.flash;

        // An explicit toast is already handled by the global flash-toast host.
        if (flash?.toast) return;

        if (typeof flash?.success === 'string' && flash.success.trim()) {
            toast.success('موفقیت', {
                description: flash.success,
                duration: 4200,
            });
            return;
        }

        toast.success('موفقیت', {
            description: 'اطلاعات شما با موفقیت ذخیره شد.',
            duration: 4200,
        });
    });

    const removeError = router.on('error', () => {
        requestStarted = false;
        clearSubmitIntent();
    });

    const removeFinish = router.on('finish', (event) => {
        const method = detailOf(event).visit?.method?.toLowerCase();
        if (requestStarted && method !== 'get') requestStarted = false;
        clearSubmitIntent();
    });

    form.addEventListener('submit', handleSubmit, true);

    return () => {
        form.removeEventListener('submit', handleSubmit, true);
        clearSubmitIntent();
        removeStart();
        removeSuccess();
        removeError();
        removeFinish();
    };
}
