import { createVisi, expressTool, type VisiStore } from 'visi-react';

export type FlameAvatarTheme = 'light' | 'dark';

const flamePalettes = {
    dark: {
        feelings: {
            calm: ['#fff0cf', '#ff9d45', '#8d3c21'],
            warm: ['#fff4d6', '#ff9b38', '#a83d1e'],
            curious: ['#e5fbff', '#51c5e8', '#31558f'],
            delighted: ['#fff5bb', '#ffb52e', '#e94c2e'],
            unsure: ['#f5dfff', '#b28acb', '#574477'],
            neutral: ['#ffe7c9', '#d87943', '#6b3027'],
        },
    },
    light: {
        feelings: {
            calm: ['#7a361d', '#ed8b2f', '#fff0d6'],
            warm: ['#74351b', '#d86b22', '#ffe1b3'],
            curious: ['#16476f', '#2478a9', '#d8f4ff'],
            delighted: ['#8d301c', '#e78a20', '#ffe89d'],
            unsure: ['#50356f', '#9569b4', '#efdcff'],
            neutral: ['#673a28', '#b9673b', '#ffe6c9'],
        },
    },
} as const;

/**
 * The only module that constructs and configures Visi.
 * Audio capture/playback and assistant operations remain owned by Lenya.
 */
export class FlameAvatarAdapter {
    readonly visi: VisiStore;
    readonly expressiveTool: ReturnType<typeof expressTool>;

    constructor(theme: FlameAvatarTheme = 'dark') {
        this.visi = createVisi({
            figure: 'flame',
            restingMood: 'warm',
            ballWhileWorking: false,
            followPointer: true,
            spikiness: 0.38,
            colours: flamePalettes[theme],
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
