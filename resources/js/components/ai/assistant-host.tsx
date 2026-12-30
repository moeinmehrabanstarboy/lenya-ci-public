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
import FlameLivingAvatar from '@/components/ai/flame-living-avatar';
import type { FlameAssistantStatus } from '@/components/ai/flame-avatar-state';
import type { AiExperienceMode, AiFlameExpression } from '@/lib/ai/types';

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
    lastX: number;
    lastY: number;
    lastTime: number;
    velocityX: number;
    velocityY: number;
};

const launcherPositionStorageKey = 'lenya.ai.flame-launcher.position.v2';

function AssistantLauncher() {
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    const [awake, setAwake] = useState(false);
    const [experienceMode, setExperienceMode] =
        useState<AiExperienceMode>('text');
    const [assistantStatus, setAssistantStatus] =
        useState<FlameAssistantStatus>('sleeping');
    const [assistantExpression, setAssistantExpression] =
        useState<AiFlameExpression | null>(null);
    const [audioLevel, setAudioLevel] = useState(0);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const launcherRef = useRef<HTMLDivElement>(null);
    const dragRef = useRef<LauncherDragState | null>(null);
    const suppressClickRef = useRef(false);
    const physicsFrameRef = useRef<number | null>(null);
    const physicsAnimatingRef = useRef(false);
    const [throwing, setThrowing] = useState(false);
    const [launcherPosition, setLauncherPosition] =
        useState<LauncherPosition | null>(null);
    const [dragging, setDragging] = useState(false);
    const wasOpenRef = useRef(false);

    const clampLauncherPosition = useCallback((x: number, y: number) => {
        const bounds = launcherRef.current?.getBoundingClientRect();
        const maxX = Math.max(
            8,
            window.innerWidth - (bounds?.width ?? 160) - 8,
        );
        const maxY = Math.max(
            8,
            window.innerHeight - (bounds?.height ?? 132) - 8,
        );

        return {
            x: Math.min(maxX, Math.max(8, x)),
            y: Math.min(maxY, Math.max(8, y)),
        };
    }, []);

    const launchWithInertia = useCallback(
        (
            startX: number,
            startY: number,
            velocityX: number,
            velocityY: number,
        ) => {
            const speed = Math.hypot(velocityX, velocityY);
            const reducedMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)',
            ).matches;
            if (reducedMotion || speed < 520) {
                physicsAnimatingRef.current = false;
                setThrowing(false);
                setLauncherPosition(clampLauncherPosition(startX, startY));
                return;
            }

            const velocityScale = Math.min(1, 2200 / speed);
            let vx = velocityX * velocityScale;
            let vy = velocityY * velocityScale;
            let x = startX;
            let y = startY;
            let previousTime = performance.now();
            const restitution = 0.58;
            const stopSpeed = 34;

            physicsAnimatingRef.current = true;
            setThrowing(true);

            const animate = (now: number) => {
                const delta = Math.min(
                    0.032,
                    Math.max(0.001, (now - previousTime) / 1000),
                );
                previousTime = now;
                const bounds = launcherRef.current?.getBoundingClientRect();
                const maxX = Math.max(
                    8,
                    window.innerWidth - (bounds?.width ?? 160) - 8,
                );
                const maxY = Math.max(
                    8,
                    window.innerHeight - (bounds?.height ?? 132) - 8,
                );

                x += vx * delta;
                y += vy * delta;

                if (x < 8 || x > maxX) {
                    x = Math.min(maxX, Math.max(8, x));
                    vx = -vx * restitution;
                }
                if (y < 8 || y > maxY) {
                    y = Math.min(maxY, Math.max(8, y));
                    vy = -vy * restitution;
                }

                const friction = Math.pow(0.982, delta * 60);
                vx *= friction;
                vy *= friction;
                setLauncherPosition({ x, y });

                if (Math.hypot(vx, vy) < stopSpeed) {
                    physicsAnimatingRef.current = false;
                    physicsFrameRef.current = null;
                    setThrowing(false);
                    setLauncherPosition(clampLauncherPosition(x, y));
                    return;
                }

                physicsFrameRef.current = window.requestAnimationFrame(animate);
            };

            if (physicsFrameRef.current !== null) {
                window.cancelAnimationFrame(physicsFrameRef.current);
            }
            physicsFrameRef.current = window.requestAnimationFrame(animate);
        },
        [clampLauncherPosition],
    );

    useEffect(
        () => () => {
            if (physicsFrameRef.current !== null) {
                window.cancelAnimationFrame(physicsFrameRef.current);
            }
            physicsAnimatingRef.current = false;
        },
        [],
    );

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

            setLauncherPosition(clampLauncherPosition(parsed.x, parsed.y));
        } catch {
            // Storage can be unavailable in private or restricted browser contexts.
        }
    }, [clampLauncherPosition]);

    useEffect(() => {
        if (!launcherPosition || physicsAnimatingRef.current) return;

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
                current ? clampLauncherPosition(current.x, current.y) : current,
            );
        };

        window.addEventListener('resize', handleViewportResize, {
            passive: true,
        });
        return () => window.removeEventListener('resize', handleViewportResize);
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

            if (physicsFrameRef.current !== null) {
                window.cancelAnimationFrame(physicsFrameRef.current);
                physicsFrameRef.current = null;
            }
            physicsAnimatingRef.current = false;
            setThrowing(false);

            const bounds = launcherRef.current?.getBoundingClientRect();
            if (!bounds) return;

            dragRef.current = {
                pointerId: event.pointerId,
                startX: event.clientX,
                startY: event.clientY,
                offsetX: event.clientX - bounds.left,
                offsetY: event.clientY - bounds.top,
                moved: false,
                lastX: event.clientX,
                lastY: event.clientY,
                lastTime: event.timeStamp,
                velocityX: 0,
                velocityY: 0,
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

            const elapsed = Math.max(
                8,
                Math.min(80, event.timeStamp - drag.lastTime),
            );
            const instantaneousX =
                ((event.clientX - drag.lastX) / elapsed) * 1000;
            const instantaneousY =
                ((event.clientY - drag.lastY) / elapsed) * 1000;
            drag.velocityX = drag.velocityX * 0.35 + instantaneousX * 0.65;
            drag.velocityY = drag.velocityY * 0.35 + instantaneousY * 0.65;
            drag.lastX = event.clientX;
            drag.lastY = event.clientY;
            drag.lastTime = event.timeStamp;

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
                const finalX = event.clientX - drag.offsetX;
                const finalY = event.clientY - drag.offsetY;
                setLauncherPosition(clampLauncherPosition(finalX, finalY));
                launchWithInertia(
                    finalX,
                    finalY,
                    drag.velocityX,
                    drag.velocityY,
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
        [clampLauncherPosition, launchWithInertia],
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
        setAssistantExpression(null);
        setAudioLevel(0);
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
            className="flame-assistant-launcher fixed right-2 top-1/2 sm:right-4"
            data-dragging={dragging ? 'true' : 'false'}
            data-throwing={throwing ? 'true' : 'false'}
            style={
                {
                    zIndex: dragging ? 2147483001 : open ? 2 : 80,
                    ...(launcherPosition
                        ? {
                              left: `${launcherPosition.x}px`,
                              top: `${launcherPosition.y}px`,
                              right: 'auto',
                              bottom: 'auto',
                              transform: 'none',
                          }
                        : { transform: 'translateY(-50%)' }),
                } satisfies CSSProperties
            }
            onPointerDown={handleLauncherPointerDown}
            onPointerMove={handleLauncherPointerMove}
            onPointerUp={handleLauncherPointerUp}
            onPointerCancel={handleLauncherPointerCancel}
            onClickCapture={handleLauncherClickCapture}
            onKeyDown={handleLauncherKeyDown}
        >
            <FlameLivingAvatar
                stageButtonRef={triggerRef}
                active={awake}
                showMicrophone={awake}
                status={awake ? assistantStatus : 'sleeping'}
                audioLevel={audioLevel}
                expression={assistantExpression}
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
            onAudioLevel={setAudioLevel}
            onAssistantExpressionChange={setAssistantExpression}
            launcher={launcher}
        />
    );
}
