import { useEffect, useRef } from 'react';
import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';

export default function AssistantFloatingPanel({
    onClose,
}: {
    onClose: () => void;
}) {
    const panelRef = useRef<HTMLElement>(null);

    useEffect(() => {
        panelRef.current
            ?.querySelector<HTMLTextAreaElement>('textarea')
            ?.focus({ preventScroll: true });

        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                onClose();
            }
        };

        window.addEventListener('keydown', closeOnEscape);
        return () => window.removeEventListener('keydown', closeOnEscape);
    }, [onClose]);

    return (
        <section
            ref={panelRef}
            id="lenya-ai-floating-panel"
            role="dialog"
            aria-modal="false"
            aria-label="پنل شناور Lenya AI"
            className="fixed right-4 bottom-20 z-[70] flex h-[min(72dvh,42rem)] w-[calc(100vw-2rem)] max-w-md flex-col overflow-hidden rounded-2xl border bg-background shadow-2xl sm:right-6 sm:bottom-24"
        >
            <div className="flex shrink-0 items-center justify-between border-b px-3 py-2">
                <div className="flex items-center gap-3">
                    <p className="text-sm font-semibold">دستیار شناور</p>
                    <Link
                        href="/ai"
                        className="text-xs text-primary underline-offset-2 hover:underline"
                    >
                        صفحه کامل
                    </Link>
                </div>
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="بستن پنل دستیار"
                    className="flex size-9 items-center justify-center rounded-lg hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <X aria-hidden="true" className="size-4" />
                </button>
            </div>
            <div className="min-h-0 flex-1">
                <AssistantChat variant="panel" />
            </div>
        </section>
    );
}
