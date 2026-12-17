import { usePage } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type ReactNode,
    type CSSProperties,
    type KeyboardEvent as ReactKeyboardEvent,
    type MouseEvent as ReactMouseEvent,
    type PointerEvent as ReactPointerEvent,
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

type LauncherPosition = { x: number; y: number };

type LauncherDragState = {
    pointerId: number;
    startX: number;
    startY: number;
    offsetX: number;
    offsetY: number;
    moved: boolean;
};

const launcherPositionStorageKey = 'lenya.ai.flame-launcher.position.v1';

function AssistantLauncher() {
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    const [awake, setAwake] = useState(false);
    const [experienceMode, setExperienceMode] =
        useState<AiExperienceMode>('text');
    const [assistantStatus, setAssistantStatus] =
        useState<FlameAssistantStatus>('sleeping');
    const triggerRef = useRef<HTMLButtonElement>(null);
    const launcherRef = useRef<HTMLDivElement>(null);
    const dragRef = useRef<LauncherDragState | null>(null);
    const suppressClickRef = useRef(false);
    const [launcherPosition, setLauncherPosition] =
        useState<LauncherPosition | null>(null);
    const [dragging, setDragging] = useState(false);
    const wasOpenRef = useRef(false);

    const clampLauncherPosition = useCallback((x: number, y: number) => {
        const bounds = launcherRef.current?.getBoundingClientRect();
        const maxX = Math.max(8, window.innerWidth - (bounds?.width ?? 160) - 8);
        const maxY = Math.max(8, window.innerHeight - (bounds?.height ?? 132) - 8);

        return {
            x: Math.min(maxX, Math.max(8, x)),
            y: Math.min(maxY, Math.max(8, y)),
        };
    }, []);

    useEffect(() => {
        try {
            const stored = window.localStorage.getItem(
                launcherPositionStorageKey,
            );
            if (!stored) return;

            const parsed = JSON.parse(stored) as Partial<LauncherPosition>;
            if (
                typeof parsed.x !== 'number' ||
                !Number.isFinite(parsed.x) ||
                typeof parsed.y !== 'number' ||
                !Number.isFinite(parsed.y)
            ) {
                return;
            }

            setLauncherPosition(
                clampLauncherPosition(parsed.x, parsed.y),
            );
        } catch {
            // Storage can be unavailable in private or restricted browser contexts.
        }
    }, [clampLauncherPosition]);

    useEffect(() => {
        if (!launcherPosition) return;

        try {
            window.localStorage.setItem(
                launcherPositionStorageKey,
                JSON.stringify(launcherPosition),
            );
        } catch {
            // Keep the in-memory position even when persistence is blocked.
        }
    }, [launcherPosition]);

    useEffect(() => {
        const handleViewportResize = () => {
            setLauncherPosition((current) =>
                current
                    ? clampLauncherPosition(current.x, current.y)
                    : current,
            );
        };

        window.addEventListener('resize', handleViewportResize, {
            passive: true,
        });
        return () =>
            window.removeEventListener('resize', handleViewportResize);
    }, [clampLauncherPosition]);

    const handleLauncherPointerDown = useCallback(
        (event: ReactPointerEvent<HTMLDivElement>) => {
            const target = event.target;
            if (
                !event.isPrimary ||
                event.button !== 0 ||
                !(target instanceof Element) ||
                !target.closest('.flame-assistant-visual__stage')
            ) {
                return;
            }

            const bounds = launcherRef.current?.getBoundingClientRect();
            if (!bounds) return;

            dragRef.current = {
                pointerId: event.pointerId,
                startX: event.clientX,
                startY: event.clientY,
                offsetX: event.clientX - bounds.left,
                offsetY: event.clientY - bounds.top,
                moved: false,
            };

            // Capture on the flame button so a simple press still activates it.
            triggerRef.current?.setPointerCapture(event.pointerId);
        },
        [],
    );

    const handleLauncherPointerMove = useCallback(
        (event: ReactPointerEvent<HTMLDivElement>) => {
            const drag = dragRef.current;
            if (!drag || drag.pointerId !== event.pointerId) return;

            if (
                !drag.moved &&
                Math.hypot(
                    event.clientX - drag.startX,
                    event.clientY - drag.startY,
                ) < 5
            ) {
                return;
            }

            if (!drag.moved) {
                drag.moved = true;
                setDragging(true);
            }

            event.preventDefault();
            setLauncherPosition(
                clampLauncherPosition(
                    event.clientX - drag.offsetX,
                    event.clientY - drag.offsetY,
                ),
            );
        },
        [clampLauncherPosition],
    );

    const handleLauncherPointerUp = useCallback(
        (event: ReactPointerEvent<HTMLDivElement>) => {
            const drag = dragRef.current;
            if (!drag || drag.pointerId !== event.pointerId) return;

            if (drag.moved) {
                setLauncherPosition(
                    clampLauncherPosition(
                        event.clientX - drag.offsetX,
                        event.clientY - drag.offsetY,
                    ),
                );
                suppressClickRef.current = true;
                window.setTimeout(() => {
                    suppressClickRef.current = false;
                }, 0);
            }

            dragRef.current = null;
            setDragging(false);
            if (triggerRef.current?.hasPointerCapture(event.pointerId)) {
                triggerRef.current.releasePointerCapture(event.pointerId);
            }
        },
        [clampLauncherPosition],
    );

    const handleLauncherPointerCancel = useCallback(
        (event: ReactPointerEvent<HTMLDivElement>) => {
            if (dragRef.current?.pointerId !== event.pointerId) return;
            dragRef.current = null;
            suppressClickRef.current = false;
            setDragging(false);
        },
        [],
    );

    const handleLauncherClickCapture = useCallback(
        (event: ReactMouseEvent<HTMLDivElement>) => {
            if (!suppressClickRef.current) return;
            event.preventDefault();
            event.stopPropagation();
            suppressClickRef.current = false;
        },
        [],
    );

    const handleLauncherKeyDown = useCallback(
        (event: ReactKeyboardEvent<HTMLDivElement>) => {
            if (!event.altKey) return;

            const step = event.shiftKey ? 40 : 18;
            const movement: Record<string, [number, number]> = {
                ArrowUp: [0, -step],
                ArrowDown: [0, step],
                ArrowLeft: [-step, 0],
                ArrowRight: [step, 0],
            };
            const delta = movement[event.key];
            if (!delta) return;

            const bounds = launcherRef.current?.getBoundingClientRect();
            if (!bounds) return;

            event.preventDefault();
            setLauncherPosition(
                clampLauncherPosition(
                    (launcherPosition?.x ?? bounds.left) + delta[0],
                    (launcherPosition?.y ?? bounds.top) + delta[1],
                ),
            );
        },
        [clampLauncherPosition, launcherPosition],
    );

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
            ref={launcherRef}
            className="flame-assistant-launcher fixed right-1 bottom-1 sm:right-3 sm:bottom-2"
            data-dragging={dragging ? 'true' : 'false'}
            style={
                {
                    zIndex: dragging ? 2147483001 : open ? 2 : 80,
                    ...(launcherPosition
                        ? {
                              left: `${launcherPosition.x}px`,
                              top: `${launcherPosition.y}px`,
                              right: 'auto',
                              bottom: 'auto',
                          }
                        : {}),
                } satisfies CSSProperties
            }
            onPointerDown={handleLauncherPointerDown}
            onPointerMove={handleLauncherPointerMove}
            onPointerUp={handleLauncherPointerUp}
            onPointerCancel={handleLauncherPointerCancel}
            onClickCapture={handleLauncherClickCapture}
            onKeyDown={handleLauncherKeyDown}
        >
            <FlameAssistantVisual
                stageButtonRef={triggerRef}
                active={awake}
                showMicrophone={!open}
                status={awake ? assistantStatus : 'sleeping'}
                variant="launcher"
                label={open ? 'بستن دستیار هوشمند' : 'باز کردن دستیار هوشمند'}
                onFlameClick={toggleAssistant}
                onMicrophoneClick={openVoiceComposer}
            />
        </div>
    );

    return (
        <AssistantFloatingPanel
            open={open}
            onClose={closeAssistant}
            experienceMode={experienceMode}
            onModeChange={setExperienceMode}
            onStatusChange={handleStatusChange}
            launcher={launcher}
        />
    );
}
