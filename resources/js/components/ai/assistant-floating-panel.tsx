import { useEffect, useRef } from 'react';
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
            className="flame-assistant-panel fixed right-3 bottom-[12rem] z-[70] flex h-[min(70dvh,44rem)] w-[calc(100vw-1.5rem)] max-w-[440px] flex-col overflow-hidden rounded-[1.65rem] border shadow-2xl sm:right-6"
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
                    experienceMode={experienceMode}
                    onAssistantStatusChange={onStatusChange}
                />
            </div>
        </section>
    );
}
