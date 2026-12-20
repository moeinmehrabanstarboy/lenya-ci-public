import {
    createVisi,
    expressTool,
    type FigureName,
    type VisiStore,
} from 'visi-react';

export type FlameAvatarTheme = 'light' | 'dark';

const flamePalettes = {
    dark: {
        feelings: {
            calm: ['#fff0cf', '#ff9d45', '#8d3c21'],
            warm: ['#fff4d6', '#ff9b38', '#a83d1e'],
            curious: ['#e5fbff', '#51c5e8', '#31558f'],
            delighted: ['#fff5bb', '#ffb52e', '#e94c2e'],
            startled: ['#fff2e4', '#ffcb59', '#8f3a29'],
            angry: ['#fff0e8', '#f66b45', '#7d252b'],
            deflated: ['#e7e8f4', '#8795b4', '#3e4b68'],
            docile: ['#eff8e8', '#a5d18d', '#4d744c'],
            disdainful: ['#e3e7f2', '#9da7c0', '#38415f'],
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
            startled: ['#8f3a29', '#ffcb59', '#fff2e4'],
            angry: ['#7d252b', '#f66b45', '#fff0e8'],
            deflated: ['#3e4b68', '#8795b4', '#e7e8f4'],
            docile: ['#4d744c', '#a5d18d', '#eff8e8'],
            disdainful: ['#38415f', '#9da7c0', '#e3e7f2'],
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

    constructor(
        theme: FlameAvatarTheme = 'dark',
        figure: FigureName = 'flame',
    ) {
        this.visi = createVisi({
            figure,
            restingMood: 'warm',
            ballWhileWorking: false,
            followPointer: false,
            spikiness: 0.38,
            colours: flamePalettes[theme],
        });
        this.expressiveTool = expressTool(this.visi);
    }

    setFigure(figure: FigureName): void {
        this.visi.character({ figure });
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
