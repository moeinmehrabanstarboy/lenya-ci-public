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

    const handleSubmit = (event: Event) => {
        // The progressive flow's capture listener prevents incomplete steps.
        if (event.defaultPrevented) return;

        submitIntent = true;
        window.queueMicrotask(() => {
            submitIntent = false;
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
            toast.success(flash.success);
            return;
        }

        toast.success('ثبت با موفقیت انجام شد', {
            description: 'اطلاعات شما با موفقیت ذخیره شد.',
            duration: 4200,
        });
    });

    const removeError = router.on('error', () => {
        requestStarted = false;
        submitIntent = false;
    });

    const removeFinish = router.on('finish', (event) => {
        const method = detailOf(event).visit?.method?.toLowerCase();
        if (requestStarted && method !== 'get') requestStarted = false;
        submitIntent = false;
    });

    form.addEventListener('submit', handleSubmit, true);

    return () => {
        form.removeEventListener('submit', handleSubmit, true);
        removeStart();
        removeSuccess();
        removeError();
        removeFinish();
    };
}
