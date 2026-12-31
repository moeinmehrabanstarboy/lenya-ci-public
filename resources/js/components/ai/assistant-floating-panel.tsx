import { useEffect, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';
import type { FlameAssistantStatus } from '@/components/ai/flame-assistant-visual';
import type { AiExperienceMode, AiFlameExpression } from '@/lib/ai/types';

import './assistant-floating-panel.css';
import './liquid-glass-ai.css';

const modes: Array<{ value: AiExperienceMode; label: string }> = [
    { value: 'text', label: 'متن' },
    { value: 'voice-message', label: 'صوتی' },
    { value: 'live-voice', label: 'زنده' },
];

export default function AssistantFloatingPanel({
    open,
    onClose,
    experienceMode,
    onModeChange,
    onStatusChange,
    onAudioLevel,
    onAssistantExpressionChange,
    launcher,
}: {
    open: boolean;
    onClose: () => void;
    experienceMode: AiExperienceMode;
    onModeChange: (mode: AiExperienceMode) => void;
    onStatusChange: (status: FlameAssistantStatus) => void;
    onAudioLevel: (level: number) => void;
    onAssistantExpressionChange: (expression: AiFlameExpression | null) => void;
    launcher: ReactNode;
}) {
    const dialogRef = useRef<HTMLDivElement>(null);
    const panelRef = useRef<HTMLElement>(null);
    const [portalReady, setPortalReady] = useState(false);

    useEffect(() => {
        setPortalReady(true);
    }, []);

    useEffect(() => {
        if (!open || !portalReady) return;

        const dialog = dialogRef.current;
        const panel = panelRef.current;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        panel
            ?.querySelector<HTMLTextAreaElement>(
                '#ai-message-composer, textarea',
            )
            ?.focus({ preventScroll: true });

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                onClose();
                return;
            }

            if (event.key !== 'Tab' || !dialog) return;

            const focusable = Array.from(
                dialog.querySelectorAll<HTMLElement>(
                    'a[href], button:not(:disabled), textarea:not(:disabled), input:not(:disabled), select:not(:disabled), [tabindex]:not([tabindex="-1"])',
                ),
            ).filter((element) => element.offsetParent !== null);

            if (focusable.length === 0) {
                event.preventDefault();
                dialog.focus();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => {
            window.removeEventListener('keydown', handleKeyDown);
            document.body.style.overflow = previousOverflow;
        };
    }, [open, onClose, portalReady]);

    if (!portalReady) return null;

    return createPortal(
        <div
            ref={dialogRef}
            className="flame-assistant-overlay"
            data-open={open ? 'true' : 'false'}
            role={open ? 'dialog' : undefined}
            aria-modal={open ? true : undefined}
            aria-label={open ? 'پنل شناور Lenya AI' : undefined}
            tabIndex={open ? -1 : undefined}
            onClick={(event) => {
                if (event.target === event.currentTarget) onClose();
            }}
        >
            <section
                ref={panelRef}
                id="lenya-ai-floating-panel"
                className="flame-assistant-panel dark flex min-h-0 w-full max-w-[760px] flex-col overflow-hidden rounded-[1.65rem] border shadow-2xl"
                aria-hidden={!open}
                inert={!open}
                dir="rtl"
            >
                <header className="flame-assistant-panel__header">
                    <div className="flame-assistant-panel__identity">
                        <span
                            className="flame-assistant-panel__mark"
                            aria-hidden="true"
                        >
                            <span />
                        </span>
                        <span className="flame-assistant-panel__title">
                            <strong>فاکی</strong>
                            <small>دستیار هوشمند Lenya</small>
                        </span>
                    </div>

                    <div className="flame-assistant-panel__header-actions">
                        <Link
                            href="/ai"
                            className="flame-assistant-panel__full-page"
                        >
                            صفحه کامل
                        </Link>
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="بستن پنجره گفتگو"
                            className="flame-assistant-panel__close"
                        >
                            <X aria-hidden="true" className="size-4" />
                        </button>
                    </div>

                    <nav
                        className="flame-assistant-panel__modes"
                        aria-label="روش گفتگو"
                    >
                        {modes.map((mode) => (
                            <button
                                key={mode.value}
                                type="button"
                                onClick={() => onModeChange(mode.value)}
                                aria-pressed={experienceMode === mode.value}
                                className="flame-assistant-panel__mode"
                            >
                                {mode.label}
                            </button>
                        ))}
                    </nav>
                </header>

                <div className="flame-assistant-panel__chat">
                    <AssistantChat
                        variant="panel"
                        hideHeader
                        experienceMode={experienceMode}
                        onAssistantStatusChange={onStatusChange}
                        onAudioLevel={onAudioLevel}
                        onAssistantExpressionChange={
                            onAssistantExpressionChange
                        }
                    />
                </div>
            </section>
            {launcher}
        </div>,
        document.body,
    );
}
