import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';
import type { FlameAssistantStatus } from '@/components/ai/flame-assistant-visual';
import type { AiExperienceMode } from '@/lib/ai/types';

import './assistant-floating-panel.css';

const modes: Array<{ value: AiExperienceMode; label: string }> = [
    { value: 'text', label: 'متن' },
    { value: 'voice-message', label: 'صوتی' },
    { value: 'live-voice', label: 'زنده' },
];

export default function AssistantFloatingPanel({
    onClose,
    experienceMode,
    onModeChange,
    onStatusChange,
}: {
    onClose: () => void;
    experienceMode: AiExperienceMode;
    onModeChange: (mode: AiExperienceMode) => void;
    onStatusChange: (status: FlameAssistantStatus) => void;
}) {
    const panelRef = useRef<HTMLElement>(null);

    useEffect(() => {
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

            if (event.key !== 'Tab' || !panel) return;

            const focusable = Array.from(
                panel.querySelectorAll<HTMLElement>(
                    'a[href], button:not(:disabled), textarea:not(:disabled), input:not(:disabled), select:not(:disabled), [tabindex]:not([tabindex="-1"])',
                ),
            ).filter((element) => element.offsetParent !== null);

            if (focusable.length === 0) {
                event.preventDefault();
                panel.focus();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (
                !event.shiftKey &&
                document.activeElement === last
            ) {
                event.preventDefault();
                first.focus();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => {
            window.removeEventListener('keydown', handleKeyDown);
            document.body.style.overflow = previousOverflow;
        };
    }, [onClose]);

    return createPortal(
        <div
            className="flame-assistant-overlay"
            onClick={(event) => {
                if (event.target === event.currentTarget) onClose();
            }}
        >
            <section
                ref={panelRef}
                id="lenya-ai-floating-panel"
                role="dialog"
                aria-modal="true"
                aria-label="پنل شناور Lenya AI"
                tabIndex={-1}
                className="flame-assistant-panel flex min-h-0 w-full max-w-[680px] flex-col overflow-hidden rounded-[1.65rem] border shadow-2xl"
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
                    />
                </div>
            </section>
        </div>,
        document.body,
    );
}
