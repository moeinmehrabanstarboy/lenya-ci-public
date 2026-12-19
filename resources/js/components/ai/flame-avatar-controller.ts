import type { FlameAssistantStatus } from './flame-avatar-state';
import type { FlameAvatarAdapter } from './flame-avatar-adapter';

/**
 * Maps verified application lifecycle events to the avatar's independent
 * activity and feeling channels. The model never owns operational truth.
 */
export class FlameAvatarController {
    private lastStatus: FlameAssistantStatus | null = null;

    constructor(private readonly adapter: FlameAvatarAdapter) {}

    setStatus(active: boolean, status: FlameAssistantStatus): void {
        const nextStatus: FlameAssistantStatus = active ? status : 'sleeping';
        if (this.lastStatus === nextStatus) return;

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
                    break;
                case 'responding':
                    visi.setRestingMood('warm');
                    visi.think();
                    visi.feel('warm', { over: 0.42 });
                    break;
                case 'working':
                    visi.setRestingMood('warm');
                    visi.work();
                    visi.feel('curious', { over: 0.45 });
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
                    break;
                case 'error':
                    visi.setRestingMood('warm');
                    visi.idle();
                    visi.feel('unsure', { over: 0.35, hold: 3.2 });
                    break;
            }
        } catch {
            // Rendering feedback must never interrupt the assistant workflow.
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
        this.lastStatus = null;
        this.adapter.dispose();
    }
}
