import { useEffect, useRef, useState, type ReactNode } from 'react';
import { MessageCircle, X } from 'lucide-react';

import AssistantFloatingPanel from '@/components/ai/assistant-floating-panel';

export function AssistantShell({ children }: { children: ReactNode }) {
    return (
        <>
            {children}
            <AssistantLauncher />
        </>
    );
}

function AssistantLauncher() {
    const [open, setOpen] = useState(false);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const wasOpenRef = useRef(false);

    useEffect(() => {
        if (wasOpenRef.current && !open) {
            triggerRef.current?.focus({ preventScroll: true });
        }
        wasOpenRef.current = open;
    }, [open]);

    return (
        <>
            {open ? (
                <AssistantFloatingPanel onClose={() => setOpen(false)} />
            ) : null}
            <button
                ref={triggerRef}
                type="button"
                onClick={() => setOpen((value) => !value)}
                aria-expanded={open}
                aria-controls={open ? 'lenya-ai-floating-panel' : undefined}
                aria-label={
                    open ? 'بستن دستیار هوشمند' : 'باز کردن دستیار هوشمند'
                }
                title="Lenya AI"
                className="fixed right-4 bottom-5 z-[80] flex size-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xl transition-transform hover:scale-105 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none sm:right-6 sm:bottom-6"
            >
                {open ? (
                    <X aria-hidden="true" className="size-5" />
                ) : (
                    <MessageCircle aria-hidden="true" className="size-6" />
                )}
            </button>
        </>
    );
}
