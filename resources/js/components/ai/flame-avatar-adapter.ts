import { createVisi, expressTool, type VisiStore } from 'visi-react';

const flameColours = {
    feelings: {
        calm: ['#fff0cf', '#ff9d45', '#8d3c21'],
        warm: ['#fff4d6', '#ff9b38', '#a83d1e'],
        curious: ['#e5fbff', '#51c5e8', '#31558f'],
        delighted: ['#fff5bb', '#ffb52e', '#e94c2e'],
        unsure: ['#f5dfff', '#b28acb', '#574477'],
        neutral: ['#ffe7c9', '#d87943', '#6b3027'],
    },
} as const;

/**
 * The only module that knows how to construct and configure the Visi engine.
 * Audio capture/playback and assistant operations remain owned by Lenya.
 */
export class FlameAvatarAdapter {
    readonly visi: VisiStore;
    readonly expressiveTool: ReturnType<typeof expressTool>;

    constructor() {
        this.visi = createVisi({
            figure: 'flame',
            restingMood: 'warm',
            ballWhileWorking: false,
            followPointer: true,
            spikiness: 0.38,
            colours: flameColours,
        });
        this.expressiveTool = expressTool(this.visi);
    }

    setVoice(level: number | null): void {
        if (level === null || !Number.isFinite(level)) {
            this.visi.voice(null);
            return;
        }

        this.visi.voice(Math.min(1, Math.max(0, level)));
    }

    dispose(): void {
        this.visi.voice(null);
        this.visi.idle();
        this.visi.feel(null);
    }
}
