import type { FigureName } from 'visi-react';
import type { FlameAssistantStatus } from './flame-avatar-state';
import type { FlameAvatarAdapter } from './flame-avatar-adapter';

const idleGestures = [
    'glance',
    'look-away',
    'tilt',
    'eye-lead',
    'soft-nod',
] as const;

/**
 * Maps verified application lifecycle events to the avatar's independent
 * activity and feeling channels. The model never owns operational truth.
 */
export class FlameAvatarController {
    private lastStatus: FlameAssistantStatus | null = null;
    private idleMotionTimer: ReturnType<typeof setTimeout> | null = null;
    private idleGestureIndex = 0;

    constructor(private readonly adapter: FlameAvatarAdapter) {}

    private stopIdleMotion(): void {
        if (this.idleMotionTimer !== null) {
            clearTimeout(this.idleMotionTimer);
            this.idleMotionTimer = null;
        }
    }

    private scheduleIdleMotion(): void {
        this.stopIdleMotion();
        if (this.lastStatus !== 'ready') return;

        const delay = 3200 + Math.floor(Math.random() * 2600);
        this.idleMotionTimer = setTimeout(() => {
            this.idleMotionTimer = null;
            if (this.lastStatus !== 'ready') return;

            const gesture =
                idleGestures[this.idleGestureIndex % idleGestures.length];
            this.idleGestureIndex += 1;

            try {
                this.adapter.visi.accent(gesture);
            } catch {
                // A visual gesture must never interrupt the assistant workflow.
            }

            this.scheduleIdleMotion();
        }, delay);
    }

    setStatus(active: boolean, status: FlameAssistantStatus): void {
        const nextStatus: FlameAssistantStatus = active ? status : 'sleeping';
        if (this.lastStatus === nextStatus) return;

        this.stopIdleMotion();
        this.lastStatus = nextStatus;
        const visi = this.adapter.visi;

        try {
            switch (nextStatus) {
                case 'sleeping':
                    visi.setRestingMood('calm');
                    visi.idle();
                    visi.feel(null);
                    break;
                case 'waking':
                case 'ready':
                    visi.setRestingMood('warm');
                    visi.idle();
                    visi.feel('warm', { over: 0.55 });
                    if (nextStatus === 'ready') this.scheduleIdleMotion();
                    break;
                case 'listening':
                    visi.setRestingMood('warm');
                    visi.listen();
                    visi.feel('curious', { over: 0.38 });
                    visi.accent('soft-nod');
                    break;
                case 'processing':
                case 'thinking':
                    visi.setRestingMood('warm');
                    visi.think();
                    visi.feel('curious', { over: 0.5 });
                    visi.accent('eye-lead');
                    break;
                case 'responding':
                    visi.setRestingMood('warm');
                    visi.think();
                    visi.feel('warm', { over: 0.42 });
                    visi.accent('lean-in');
                    break;
                case 'working':
                    visi.setRestingMood('warm');
                    visi.work();
                    visi.feel('curious', { over: 0.45 });
                    visi.accent('up-nod');
                    break;
                case 'speaking':
                    visi.setRestingMood('warm');
                    visi.speak();
                    visi.feel('delighted', { over: 0.42 });
                    visi.accent('small-beat');
                    break;
                case 'success':
                    visi.setRestingMood('warm');
                    visi.idle();
                    visi.feel('delighted', { over: 0.28, hold: 1.8 });
                    visi.accent('up-nod');
                    break;
                case 'error':
                    visi.setRestingMood('warm');
                    visi.idle();
                    visi.feel('unsure', { over: 0.35, hold: 3.2 });
                    visi.accent('look-away');
                    break;
            }
        } catch {
            // Rendering feedback must never interrupt the assistant workflow.
        }
    }

    setFigure(figure: FigureName): void {
        try {
            this.adapter.setFigure(figure);
        } catch {
            // A character change must not interrupt an active assistant task.
        }
    }

    setVoice(
        status: FlameAssistantStatus,
        level: number,
        enabled: boolean,
    ): void {
        if (!enabled || status !== 'speaking' || !Number.isFinite(level)) {
            this.adapter.setVoice(null);
            return;
        }

        this.adapter.setVoice(level);
    }

    /**
     * A safe extension point for a future, explicitly registered model tool.
     * Visi's expressTool validates its own input and never throws.
     */
    express(input: unknown): string {
        return this.adapter.expressiveTool.run(input);
    }

    dispose(): void {
        this.stopIdleMotion();
        this.lastStatus = null;
        this.adapter.dispose();
    }
}
