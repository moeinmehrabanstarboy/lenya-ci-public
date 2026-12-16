import { usePage } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type ReactNode,
} from 'react';

import AssistantFloatingPanel from '@/components/ai/assistant-floating-panel';
import FlameAssistantVisual, {
    type FlameAssistantStatus,
} from '@/components/ai/flame-assistant-visual';
import type { AiExperienceMode } from '@/lib/ai/types';

export function AssistantShell({ children }: { children: ReactNode }) {
    return (
        <>
            {children}
            <AssistantLauncher />
        </>
    );
}

function AssistantLauncher() {
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    const [awake, setAwake] = useState(false);
    const [experienceMode, setExperienceMode] =
        useState<AiExperienceMode>('text');
    const [assistantStatus, setAssistantStatus] =
        useState<FlameAssistantStatus>('sleeping');
    const triggerRef = useRef<HTMLButtonElement>(null);
    const wasOpenRef = useRef(false);

    useEffect(() => {
        if (wasOpenRef.current && !open) {
            triggerRef.current?.focus({ preventScroll: true });
        }
        wasOpenRef.current = open;
    }, [open]);

    const closeAssistant = useCallback(() => {
        setOpen(false);
        setAwake(false);
        setAssistantStatus('sleeping');
    }, []);

    const toggleAssistant = useCallback(() => {
        if (open || awake) {
            closeAssistant();
            return;
        }

        setExperienceMode('text');
        setAssistantStatus('waking');
        setAwake(true);
        setOpen(true);
    }, [awake, closeAssistant, open]);

    const openVoiceComposer = useCallback(() => {
        setExperienceMode('voice-message');
        setAssistantStatus('waking');
        setAwake(true);
        setOpen(true);
    }, []);

    const handleStatusChange = useCallback((status: FlameAssistantStatus) => {
        setAssistantStatus(status);
    }, []);

    if (url.split('?')[0] === '/ai') return null;

    const launcher = (
        <div
            className={`flame-assistant-launcher fixed right-1 bottom-1 ${open ? 'z-[2]' : 'z-[80]'} sm:right-3 sm:bottom-2`}
        >
            <FlameAssistantVisual
                    stageButtonRef={triggerRef}
                    active={awake}
                    showMicrophone={!open}
                    status={awake ? assistantStatus : 'sleeping'}
                    variant="launcher"
                label={
                    open ? 'بستن دستیار هوشمند' : 'باز کردن دستیار هوشمند'
                }
                onFlameClick={toggleAssistant}
                onMicrophoneClick={openVoiceComposer}
            />
        </div>
    );

    return (
        <>
            {open ? (
                <AssistantFloatingPanel
                    onClose={closeAssistant}
                    experienceMode={experienceMode}
                    onModeChange={setExperienceMode}
                    onStatusChange={handleStatusChange}
                    launcher={launcher}
                />
            ) : (
                launcher
            )}
        </>
    );
}
