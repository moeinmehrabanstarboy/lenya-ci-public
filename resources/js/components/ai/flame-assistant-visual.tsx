import { useEffect, useId, useRef, type CSSProperties, type Ref } from 'react';

import './flame-assistant-visual.css';

export type FlameAssistantStatus =
    | 'sleeping'
    | 'waking'
    | 'ready'
    | 'listening'
    | 'processing'
    | 'thinking'
    | 'responding'
    | 'speaking'
    | 'error';

type FlameAssistantVisualProps = {
    active: boolean;
    showMicrophone?: boolean;
    status?: FlameAssistantStatus;
    variant?: 'launcher' | 'hero';
    label?: string;
    audioLevel?: number;
    onFlameClick?: () => void;
    onMicrophoneClick?: () => void;
    stageButtonRef?: Ref<HTMLButtonElement>;
};

const statusLabels: Record<FlameAssistantStatus, string> = {
    sleeping: 'شعله در حالت خواب است.',
    waking: 'فاکی در حال بیدارشدن است.',
    ready: 'فاکی آماده دریافت پیام است.',
    listening: 'فاکی در حال گوش‌دادن است.',
    processing: 'در حال پردازش درخواست شما.',
    thinking: 'فاکی در حال فکرکردن است.',
    responding: 'فاکی در حال آماده‌کردن پاسخ است.',
    speaking: 'فاکی در حال پاسخ صوتی است.',
    error: 'اتصال دستیار با مشکل روبه‌رو شده است.',
};

const glyphs = [
    '8',
    'B',
    'D',
    '#',
    '0',
    '+',
    '*',
    '%',
    '@',
    '∴',
    '∷',
    '░',
    '▒',
];
const palette = [207, 270, 315, 350, 25, 207];
const wakeFrames: Array<[number, number]> = [
    [0, 0],
    [150, 0.025],
    [320, 0.13],
    [520, 0.42],
    [720, 0.78],
    [880, 0.94],
    [1020, 0.9],
    [1220, 1],
];
const sleepDuration = 820;
const orbitDuration = 1150;

type Particle = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    life: number;
    age: number;
};

export default function FlameAssistantVisual({
    active,
    showMicrophone = true,
    status = active ? 'ready' : 'sleeping',
    variant = 'launcher',
    label = 'شعله دستیار هوشمند فاکی',
    audioLevel = 0,
    onFlameClick,
    onMicrophoneClick,
    stageButtonRef,
}: FlameAssistantVisualProps) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const rootRef = useRef<HTMLDivElement>(null);
    const activeRef = useRef(false);
    const statusRef = useRef<FlameAssistantStatus>(status);
    const audioLevelRef = useRef(audioLevel);
    const voiceId = useId().replace(/:/g, '');
    const microphoneBusy = [
        'processing',
        'thinking',
        'responding',
        'speaking',
    ].includes(status);

    useEffect(() => {
        statusRef.current = status;
        audioLevelRef.current = audioLevel;
        rootRef.current?.setAttribute('data-status', status);
    }, [status, audioLevel]);

    useEffect(() => {
        const canvas = canvasRef.current;
        const root = rootRef.current;
        const context = canvas?.getContext('2d', { alpha: true });
        if (!canvas || !root || !context) return;

        let width = 1;
        let height = 1;
        let ratio = 1;
        let elapsed = 0;
        let previousFrame = 0;
        let animationFrame = 0;
        let orbitMode: 'hidden' | 'entering' | 'visible' | 'exiting' = 'hidden';
        let orbitProgress = 0;
        let haloProgress = 0;
        let eyeMode: 'sleeping' | 'waking' | 'awake' = 'sleeping';
        let eyeOpen = 0;
        let eyeTime = 0;
        let eyeSleepStart = 0;
        let hue = 207;
        let reducedMotion = false;
        let pageVisible = document.visibilityState !== 'hidden';
        const particles: Particle[] = [];
        const motionPreference = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        );

        const resize = () => {
            const rect = canvas.getBoundingClientRect();
            ratio = Math.min(window.devicePixelRatio || 1, 2);
            width = Math.max(1, rect.width);
            height = Math.max(1, rect.height);
            canvas.width = Math.round(width * ratio);
            canvas.height = Math.round(height * ratio);
            context.setTransform(ratio, 0, 0, ratio, 0, 0);
        };

        const ease = (value: number) => {
            const x = Math.max(0, Math.min(1, value));
            return x * x * x * (x * (x * 6 - 15) + 10);
        };

        const random = (min: number, max: number) =>
            min + Math.random() * (max - min);

        const hueAt = (time: number) => {
            if (statusRef.current === 'error') return 350;
            const progress =
                (time / (reducedMotion ? 18000 : 8500)) % palette.length;
            const index = Math.floor(progress);
            const fraction = progress - index;
            return (
                (palette[index] +
                    (palette[(index + 1) % palette.length] - palette[index]) *
                        fraction +
                    360) %
                360
            );
        };

        const setActive = (next: boolean) => {
            if (activeRef.current === next) return;
            activeRef.current = next;
            orbitMode = next ? 'entering' : 'exiting';
            haloProgress = 0;
            eyeTime = 0;
            if (next) {
                eyeMode = 'waking';
                eyeOpen = 0;
            } else {
                eyeSleepStart = eyeOpen;
                eyeMode = 'sleeping';
            }
        };

        const handleActiveChange = (event: Event) => {
            setActive((event as CustomEvent<boolean>).detail);
        };
        canvas.addEventListener('flame-active-change', handleActiveChange);

        const drawEyes = (
            cx: number,
            base: number,
            scale: number,
            flameHeight: number,
            delta: number,
        ) => {
            if (eyeMode === 'waking') {
                if (reducedMotion) {
                    eyeOpen = 1;
                    eyeMode = 'awake';
                } else {
                    eyeTime += delta;
                    let frame = 0;
                    while (
                        frame < wakeFrames.length - 1 &&
                        eyeTime > wakeFrames[frame + 1][0]
                    ) {
                        frame += 1;
                    }
                    if (frame >= wakeFrames.length - 1) {
                        eyeOpen = 1;
                        eyeMode = 'awake';
                    } else {
                        const [fromTime, fromValue] = wakeFrames[frame];
                        const [toTime, toValue] = wakeFrames[frame + 1];
                        const progress = Math.max(
                            0,
                            Math.min(
                                1,
                                (eyeTime - fromTime) / (toTime - fromTime),
                            ),
                        );
                        eyeOpen =
                            fromValue + (toValue - fromValue) * ease(progress);
                    }
                }
            } else if (eyeMode === 'sleeping' && eyeOpen > 0) {
                eyeTime += delta;
                const progress = Math.min(
                    1,
                    eyeTime / (reducedMotion ? 180 : sleepDuration),
                );
                eyeOpen = eyeSleepStart * (1 - ease(progress));
                if (progress >= 1) eyeOpen = 0;
            }

            // Larger mirrored visor geometry stays legible at the compact launcher size.
            const eyeY = base - flameHeight * 0.405;
            const eyeSpread = Math.min(width * 0.115, scale * 0.2);
            const eyeWidth = Math.max(10, Math.min(42, scale * 0.17));
            const eyeHeight = Math.max(5.2, eyeWidth * 0.5);

            if (eyeOpen <= 0.012 && eyeMode !== 'waking') {
                for (const side of [-1, 1]) {
                    context.save();
                    context.globalAlpha *= 0.9;
                    context.translate(cx + side * eyeSpread, eyeY);
                    context.rotate(-side * 0.055);
                    context.strokeStyle = `hsla(${hue},100%,91%,.98)`;
                    context.lineWidth = Math.max(1.7, scale * 0.008);
                    context.lineCap = 'square';
                    context.lineJoin = 'miter';
                    context.shadowColor = `hsl(${hue},100%,72%)`;
                    context.shadowBlur = 11;
                    context.beginPath();
                    context.moveTo(-eyeWidth * 1.08, eyeHeight * 0.3);
                    context.lineTo(-eyeWidth * 0.45, -eyeHeight * 0.2);
                    context.lineTo(eyeWidth * 0.92, -eyeHeight * 0.4);
                    context.stroke();

                    context.beginPath();
                    context.moveTo(-eyeWidth * 0.28, eyeHeight * 0.58);
                    context.lineTo(eyeWidth * 0.52, eyeHeight * 0.43);
                    context.strokeStyle = 'rgba(116,231,255,0.62)';
                    context.lineWidth = Math.max(0.9, scale * 0.004);
                    context.shadowBlur = 4;
                    context.stroke();
                    context.restore();
                }
                return;
            }

            const eyeAlpha = Math.min(1, eyeOpen * 1.12);
            const glowStrength = Math.pow(eyeOpen, 1.18);

            for (const side of [-1, 1]) {
                context.save();
                context.globalAlpha *= eyeAlpha;
                context.translate(cx + side * eyeSpread, eyeY);
                context.rotate(-side * 0.055);

                context.save();
                context.scale(1, Math.max(0.06, eyeOpen));

                const eyeFill = context.createLinearGradient(
                    -eyeWidth,
                    0,
                    eyeWidth,
                    0,
                );
                eyeFill.addColorStop(0, '#061729');
                eyeFill.addColorStop(0.46, '#0b4a68');
                eyeFill.addColorStop(1, '#69eaff');

                context.beginPath();
                context.moveTo(-eyeWidth, eyeHeight * 0.14);
                context.lineTo(-eyeWidth * 0.62, -eyeHeight * 0.92);
                context.lineTo(eyeWidth * 0.5, -eyeHeight * 0.74);
                context.lineTo(eyeWidth, eyeHeight * 0.02);
                context.lineTo(eyeWidth * 0.62, eyeHeight * 0.67);
                context.lineTo(-eyeWidth * 0.56, eyeHeight * 0.54);
                context.closePath();
                context.fillStyle = eyeFill;
                context.shadowColor = `hsla(${hue},100%,70%,.98)`;
                context.shadowBlur = 10 + 18 * glowStrength;
                context.fill();

                context.shadowBlur = 4 + 8 * glowStrength;
                context.lineWidth = Math.max(1.25, scale * 0.0065);
                context.strokeStyle = `hsla(${hue},100%,91%,.98)`;
                context.stroke();

                // The deep central aperture and bright core make the eyes read clearly, not like dots.
                context.beginPath();
                context.moveTo(-eyeWidth * 0.12, -eyeHeight * 0.55);
                context.lineTo(eyeWidth * 0.2, -eyeHeight * 0.34);
                context.lineTo(eyeWidth * 0.15, eyeHeight * 0.46);
                context.lineTo(-eyeWidth * 0.14, eyeHeight * 0.55);
                context.closePath();
                context.fillStyle = '#03101d';
                context.shadowBlur = 3;
                context.fill();

                context.beginPath();
                context.moveTo(eyeWidth * 0.08, -eyeHeight * 0.28);
                context.lineTo(eyeWidth * 0.15, eyeHeight * 0.38);
                context.strokeStyle = '#d6fcff';
                context.lineWidth = Math.max(1.1, scale * 0.005);
                context.shadowColor = '#69eaff';
                context.shadowBlur = 10 * glowStrength;
                context.stroke();

                // A crisp reflection along the upper visor edge adds definition at small sizes.
                context.beginPath();
                context.moveTo(-eyeWidth * 0.66, -eyeHeight * 0.56);
                context.lineTo(eyeWidth * 0.46, -eyeHeight * 0.4);
                context.strokeStyle = 'rgba(255,255,255,0.9)';
                context.lineWidth = Math.max(0.9, scale * 0.0038);
                context.shadowColor = '#c8f8ff';
                context.shadowBlur = 3;
                context.stroke();
                context.restore();

                context.beginPath();
                context.moveTo(-eyeWidth * 1.1, -eyeHeight * 0.54);
                context.lineTo(-eyeWidth * 0.52, -eyeHeight * 1.3);
                context.lineTo(eyeWidth * 0.78, -eyeHeight * 1.02);
                context.strokeStyle = `hsla(${(hue + 14) % 360},100%,91%,.96)`;
                context.lineWidth = Math.max(1.5, scale * 0.0075);
                context.lineCap = 'square';
                context.lineJoin = 'miter';
                context.shadowColor = `hsl(${hue},100%,72%)`;
                context.shadowBlur = 8 + 7 * glowStrength;
                context.stroke();

                context.restore();
            }
        };

        const drawOrbit = (
            cx: number,
            base: number,
            scale: number,
            flameHeight: number,
            time: number,
            delta: number,
        ) => {
            if (orbitMode === 'entering') {
                orbitProgress = reducedMotion
                    ? 1
                    : Math.min(1, orbitProgress + delta / orbitDuration);
                if (orbitProgress >= 1) orbitMode = 'visible';
            } else if (orbitMode === 'exiting') {
                orbitProgress = reducedMotion
                    ? 0
                    : Math.max(
                          0,
                          orbitProgress - delta / (orbitDuration * 0.82),
                      );
                haloProgress = 0;
                if (orbitProgress <= 0) orbitMode = 'hidden';
            } else if (orbitMode === 'visible') {
                haloProgress = reducedMotion
                    ? 1
                    : Math.min(1, haloProgress + delta / 460);
            }

            if (orbitProgress <= 0) return;
            const progress = 1 - Math.pow(1 - orbitProgress, 3);
            const launchY = base - flameHeight * 0.91;
            const restingY = base + 7;
            const orbitY = launchY + (restingY - launchY) * progress;
            const platformScale = 0.18 + 0.82 * progress;
            const orbitAlpha = Math.min(1, orbitProgress * 3.6);
            const orbitRX = scale * 0.49;
            const orbitRY = scale * 0.19 * 0.23;
            const pulse = reducedMotion
                ? 0.45
                : (Math.sin(time * 0.0032) + 1) * 0.5;
            const haloOpacity = haloProgress * haloProgress;
            const haloEnabled = haloProgress > 0;

            context.save();
            context.globalAlpha *= orbitAlpha;
            context.translate(cx, orbitY);
            context.scale(platformScale, platformScale);
            context.translate(-cx, -orbitY);

            if (orbitMode === 'entering' || orbitMode === 'exiting') {
                context.save();
                context.globalAlpha *= 0.72;
                const trail = context.createLinearGradient(
                    0,
                    launchY,
                    0,
                    orbitY + 2,
                );
                trail.addColorStop(0, 'rgba(255,255,255,0)');
                trail.addColorStop(0.72, `hsla(${hue},100%,70%,.025)`);
                trail.addColorStop(1, `hsla(${hue},100%,82%,.58)`);
                context.fillStyle = trail;
                context.fillRect(
                    cx - scale * 0.19,
                    Math.min(launchY, orbitY),
                    scale * 0.38,
                    Math.max(1, Math.abs(orbitY - launchY)),
                );
                context.strokeStyle = `hsla(${hue},100%,86%,.72)`;
                context.lineWidth = 1.2;
                context.shadowColor = `hsl(${hue},100%,70%)`;
                context.shadowBlur = 18;
                for (const side of [-1, 1]) {
                    const railX = cx + side * scale * 0.2;
                    context.beginPath();
                    context.moveTo(railX, launchY);
                    context.lineTo(railX, orbitY);
                    context.stroke();
                }
                context.restore();
            }

            context.save();
            context.translate(cx, orbitY);
            context.scale(1, 0.23);
            if (haloEnabled) {
                const platformGlow = context.createRadialGradient(
                    0,
                    0,
                    2,
                    0,
                    0,
                    orbitRX * 1.08,
                );
                platformGlow.addColorStop(
                    0,
                    `hsla(${hue},100%,62%,${(0.2 + pulse * 0.12) * haloOpacity})`,
                );
                platformGlow.addColorStop(
                    0.48,
                    `hsla(${(hue + 36) % 360},100%,56%,${0.1 * haloOpacity})`,
                );
                platformGlow.addColorStop(1, 'rgba(0,0,0,0)');
                context.fillStyle = platformGlow;
                context.fillRect(-orbitRX * 1.12, -30, orbitRX * 2.24, 60);
            }

            context.shadowColor = `hsl(${hue},100%,64%)`;
            context.shadowBlur = 22 * haloProgress;
            context.lineWidth = 1.4;
            context.strokeStyle = `hsla(${hue},100%,76%,${0.25 + pulse * 0.16})`;
            context.beginPath();
            context.ellipse(
                0,
                0,
                scale * (0.56 + pulse * 0.012),
                scale * 0.215,
                0,
                0,
                Math.PI * 2,
            );
            context.stroke();

            context.shadowBlur = 14 * haloProgress;
            context.lineWidth = 1.8;
            context.strokeStyle = `hsla(${(hue + 48) % 360},100%,78%,.58)`;
            context.beginPath();
            context.ellipse(
                0,
                0,
                scale * 0.38,
                scale * 0.145,
                0,
                0,
                Math.PI * 2,
            );
            context.stroke();

            context.shadowBlur = 27 * haloProgress;
            context.lineWidth = 2.8;
            context.strokeStyle = `hsla(${hue},100%,82%,${0.78 + pulse * 0.2})`;
            context.beginPath();
            context.ellipse(
                0,
                0,
                scale * (0.465 + pulse * 0.012),
                scale * (0.185 + pulse * 0.004),
                0,
                0,
                Math.PI * 2,
            );
            context.stroke();

            if (!reducedMotion) {
                context.save();
                context.rotate(time * 0.00058);
                context.setLineDash([
                    scale * 0.075,
                    scale * 0.035,
                    scale * 0.012,
                    scale * 0.045,
                ]);
                context.lineDashOffset = -time * 0.035;
                context.lineWidth = 3;
                context.strokeStyle = `hsla(${(hue + 24) % 360},100%,72%,.95)`;
                context.shadowBlur = 24 * haloProgress;
                context.beginPath();
                context.ellipse(
                    0,
                    0,
                    scale * 0.515,
                    scale * 0.198,
                    0,
                    0,
                    Math.PI * 2,
                );
                context.stroke();
                context.restore();

                context.save();
                context.rotate(-time * 0.00082);
                context.setLineDash([scale * 0.025, scale * 0.09]);
                context.lineDashOffset = time * 0.045;
                context.lineWidth = 1.8;
                context.strokeStyle = `hsla(${(hue + 180) % 360},100%,82%,.8)`;
                context.shadowBlur = 17 * haloProgress;
                context.beginPath();
                context.ellipse(
                    0,
                    0,
                    scale * 0.425,
                    scale * 0.166,
                    0,
                    0,
                    Math.PI * 2,
                );
                context.stroke();
                context.restore();
            }

            context.setLineDash([]);
            context.lineWidth = 1.35;
            context.shadowBlur = 9 * haloProgress;
            for (let index = 0; index < 32; index += 1) {
                const angle =
                    (index / 32) * Math.PI * 2 +
                    time * (reducedMotion ? 0 : 0.00016);
                const inner = index % 4 === 0 ? 0.525 : 0.542;
                const outer = index % 4 === 0 ? 0.575 : 0.558;
                context.strokeStyle = `hsla(${(hue + (index % 2 ? 28 : 0)) % 360},100%,78%,${index % 4 === 0 ? 0.86 : 0.42})`;
                context.beginPath();
                context.moveTo(
                    Math.cos(angle) * scale * inner,
                    Math.sin(angle) * scale * inner,
                );
                context.lineTo(
                    Math.cos(angle) * scale * outer,
                    Math.sin(angle) * scale * outer,
                );
                context.stroke();
            }
            context.restore();

            const nodeTime = reducedMotion ? 0 : time;
            const nodes = [
                { angle: nodeTime * 0.00125, speed: 1, size: 3.2, hueShift: 0 },
                {
                    angle: -nodeTime * 0.0017 + 2.35,
                    speed: 0.83,
                    size: 2.4,
                    hueShift: 52,
                },
                {
                    angle: nodeTime * 0.00082 + 4.2,
                    speed: 0.68,
                    size: 2.1,
                    hueShift: 185,
                },
            ];
            for (const node of nodes) {
                const x = cx + Math.cos(node.angle) * orbitRX * node.speed;
                const y = orbitY + Math.sin(node.angle) * orbitRY * node.speed;
                const nodeHue = (hue + node.hueShift) % 360;
                if (haloEnabled) {
                    const nodeGlow = context.createRadialGradient(
                        x,
                        y,
                        0.5,
                        x,
                        y,
                        node.size * 4.5,
                    );
                    nodeGlow.addColorStop(
                        0,
                        `hsla(${nodeHue},100%,92%,${haloOpacity})`,
                    );
                    nodeGlow.addColorStop(
                        0.25,
                        `hsla(${nodeHue},100%,68%,${0.85 * haloOpacity})`,
                    );
                    nodeGlow.addColorStop(1, `hsla(${nodeHue},100%,55%,0)`);
                    context.fillStyle = nodeGlow;
                    context.beginPath();
                    context.arc(x, y, node.size * 4.5, 0, Math.PI * 2);
                    context.fill();
                }
                context.fillStyle = `hsla(${nodeHue},100%,94%,.98)`;
                context.beginPath();
                context.arc(x, y, node.size, 0, Math.PI * 2);
                context.fill();
            }

            for (let index = 0; index < 7; index += 1) {
                const angle =
                    time * (reducedMotion ? 0 : 0.0019) +
                    index * ((Math.PI * 2) / 7);
                const x = cx + Math.cos(angle) * orbitRX * 0.94;
                const y = orbitY + Math.sin(angle) * orbitRY * 0.94;
                const alpha =
                    0.35 + 0.65 * ((Math.sin(time * 0.006 + index) + 1) * 0.5);
                context.fillStyle = `hsla(${(hue + 32) % 360},100%,88%,${alpha})`;
                context.shadowColor = `hsl(${hue},100%,70%)`;
                context.shadowBlur = 12 * haloProgress;
                context.beginPath();
                context.arc(x, y, index % 2 === 0 ? 1.8 : 1.2, 0, Math.PI * 2);
                context.fill();
            }
            context.shadowBlur = 0;
            context.restore();
        };

        const draw = (timestamp: number) => {
            if (!pageVisible) return;
            const frameInterval = reducedMotion ? 120 : 32;
            if (timestamp - previousFrame < frameInterval) {
                animationFrame = window.requestAnimationFrame(draw);
                return;
            }
            const delta = Math.min(40, timestamp - previousFrame || 16);
            previousFrame = timestamp;
            elapsed += delta;
            context.clearRect(0, 0, width, height);

            hue = hueAt(elapsed);
            root.style.setProperty('--flame-hue', String(hue));
            root.style.setProperty(
                '--flame-audio-level',
                String(Math.max(0, Math.min(1, audioLevelRef.current))),
            );

            const cx = width * 0.5;
            const base = height * 0.78;
            const scale = Math.min(width, height) * 0.82;
            const flameHeight = scale * 0.73;
            const flameTime = reducedMotion ? elapsed * 0.14 : elapsed;

            const ambientGlow = context.createRadialGradient(
                cx,
                base - flameHeight * 0.48,
                2,
                cx,
                base - flameHeight * 0.48,
                flameHeight * 0.75,
            );
            ambientGlow.addColorStop(0, `hsla(${hue},100%,55%,.26)`);
            ambientGlow.addColorStop(1, 'rgba(0,0,0,0)');
            context.fillStyle = ambientGlow;
            context.fillRect(0, 0, width, height);

            context.textAlign = 'center';
            context.textBaseline = 'middle';
            const rows = Math.floor(flameHeight / 13);
            for (let row = 0; row < rows; row += 1) {
                const vertical = row / rows;
                const y = base - vertical * flameHeight;
                const radius =
                    (0.09 + 0.28 * Math.sin(Math.PI * vertical * 0.83)) *
                    Math.pow(1 - vertical, 0.35) *
                    (1 + 0.09 * Math.sin(flameTime * 0.004 + vertical * 15)) *
                    scale;
                const glyphCount = Math.max(1, Math.floor((radius * 2) / 11));
                for (let column = 0; column < glyphCount; column += 1) {
                    const x =
                        cx -
                        radius +
                        (column + 0.5) * ((radius * 2) / glyphCount);
                    const wave =
                        Math.sin(
                            column * 0.8 + flameTime * 0.006 + row * 0.25,
                        ) *
                            0.12 +
                        Math.sin(flameTime * 0.002 + row * 0.1) * 0.08;
                    const edge = Math.abs((x - cx) / Math.max(1, radius));
                    if (edge > 1 + wave) continue;
                    const alpha = Math.min(
                        1,
                        (1 - edge * 0.65) *
                            (0.42 + 0.58 * Math.sin(vertical * Math.PI)) *
                            (0.78 +
                                0.22 *
                                    Math.sin(flameTime * 0.01 + column + row)),
                    );
                    const glyphHue = hue + (1 - vertical) * 24 - edge * 12;
                    const lightness =
                        62 +
                        28 * (1 - edge) +
                        10 * Math.sin(flameTime * 0.012 + row);
                    context.shadowBlur = reducedMotion ? 7 : 17;
                    context.shadowColor = `hsla(${glyphHue},100%,60%,.8)`;
                    context.fillStyle = `hsla(${glyphHue},100%,${Math.min(92, lightness)}%,${Math.max(0.08, alpha)})`;
                    context.font = `${8 + Math.floor((1 - edge) * 5)}px monospace`;
                    context.fillText(
                        glyphs[
                            (row * 13 +
                                column * 7 +
                                Math.floor(
                                    elapsed / (reducedMotion ? 260 : 90),
                                )) %
                                glyphs.length
                        ],
                        x,
                        y + wave * 15,
                    );
                }
            }
            context.shadowBlur = 0;

            drawEyes(cx, base, scale, flameHeight, delta);
            drawOrbit(cx, base, scale, flameHeight, elapsed, delta);

            const currentStatus = statusRef.current;
            if (
                !reducedMotion &&
                Math.random() <
                    (currentStatus === 'processing' ||
                    currentStatus === 'thinking'
                        ? 0.8
                        : 0.48)
            ) {
                particles.push({
                    x: cx + random(-scale * 0.3, scale * 0.3),
                    y: base - random(0, flameHeight * 0.85),
                    vx: random(-0.7, 0.7),
                    vy: random(-2.2, -0.5),
                    life: random(25, 65),
                    age: 0,
                });
            }

            for (let index = particles.length - 1; index >= 0; index -= 1) {
                const particle = particles[index];
                particle.age += reducedMotion ? 0.3 : 1;
                particle.x +=
                    particle.vx * (currentStatus === 'processing' ? 1.25 : 1);
                particle.y += particle.vy;
                particle.vy += 0.012;
                const alpha = 1 - particle.age / particle.life;
                if (alpha <= 0) {
                    particles.splice(index, 1);
                    continue;
                }
                context.fillStyle = `hsla(${hue + random(-12, 12)},100%,84%,${Math.min(1, alpha)})`;
                context.shadowColor = `hsl(${hue},100%,65%)`;
                context.shadowBlur = reducedMotion ? 5 : 17;
                context.font = '11px monospace';
                context.fillText(
                    glyphs[index % glyphs.length],
                    particle.x,
                    particle.y,
                );
            }

            context.shadowBlur = 0;
            animationFrame = window.requestAnimationFrame(draw);
        };

        const handleMotionChange = () => {
            reducedMotion = motionPreference.matches;
        };
        const handleVisibilityChange = () => {
            pageVisible = document.visibilityState !== 'hidden';
            previousFrame = 0;
            if (pageVisible && !animationFrame) {
                animationFrame = window.requestAnimationFrame(draw);
            } else if (!pageVisible && animationFrame) {
                window.cancelAnimationFrame(animationFrame);
                animationFrame = 0;
            }
        };

        reducedMotion = motionPreference.matches;
        resize();
        const observer =
            typeof ResizeObserver !== 'undefined'
                ? new ResizeObserver(resize)
                : null;
        observer?.observe(canvas);
        if (!observer)
            window.addEventListener('resize', resize, { passive: true });
        motionPreference.addEventListener('change', handleMotionChange);
        document.addEventListener('visibilitychange', handleVisibilityChange);
        animationFrame = window.requestAnimationFrame(draw);

        return () => {
            window.cancelAnimationFrame(animationFrame);
            observer?.disconnect();
            canvas.removeEventListener(
                'flame-active-change',
                handleActiveChange,
            );
            if (!observer) window.removeEventListener('resize', resize);
            motionPreference.removeEventListener('change', handleMotionChange);
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
            particles.length = 0;
        };
    }, []);

    useEffect(() => {
        // The visual starts asleep; this transition runs after mount as well as on user changes.
        canvasRef.current?.dispatchEvent(
            new CustomEvent('flame-active-change', { detail: active }),
        );
    }, [active]);

    return (
        <div
            ref={rootRef}
            className={`flame-assistant-visual flame-assistant-visual--${variant}`}
            data-status={status}
            style={
                {
                    '--flame-hue': 207,
                    '--flame-audio-level': Math.max(0, Math.min(1, audioLevel)),
                } as CSSProperties
            }
        >
            <button
                ref={stageButtonRef}
                type="button"
                className="flame-assistant-visual__stage"
                onClick={onFlameClick}
                aria-label={label}
                aria-expanded={active}
                aria-controls={voiceId}
            >
                <canvas ref={canvasRef} aria-hidden="true" />
            </button>
            <div
                id={voiceId}
                className="flame-assistant-visual__voice-area"
                data-visible={active && showMicrophone ? 'true' : 'false'}
            >
                <button
                    type="button"
                    className="flame-assistant-visual__voice-button"
                    onClick={onMicrophoneClick}
                    onPointerDown={(event) => {
                        if (!active || !showMicrophone || !onMicrophoneClick)
                            return;
                        event.preventDefault();
                        event.currentTarget.setPointerCapture(event.pointerId);
                        window.dispatchEvent(
                            new Event('lenya-ai:flame-voice-start'),
                        );
                    }}
                    onPointerUp={() => {
                        window.dispatchEvent(
                            new Event('lenya-ai:flame-voice-stop'),
                        );
                    }}
                    onPointerCancel={() => {
                        window.dispatchEvent(
                            new Event('lenya-ai:flame-voice-cancel'),
                        );
                    }}
                    onKeyDown={(event) => {
                        if (
                            (event.key === ' ' || event.key === 'Enter') &&
                            !event.repeat &&
                            active &&
                            showMicrophone &&
                            onMicrophoneClick
                        ) {
                            event.preventDefault();
                            window.dispatchEvent(
                                new Event('lenya-ai:flame-voice-start'),
                            );
                        }
                    }}
                    onKeyUp={(event) => {
                        if (
                            showMicrophone &&
                            (event.key === ' ' || event.key === 'Enter')
                        ) {
                            event.preventDefault();
                            window.dispatchEvent(
                                new Event('lenya-ai:flame-voice-stop'),
                            );
                        }
                    }}
                    disabled={
                        !active ||
                        !showMicrophone ||
                        !onMicrophoneClick ||
                        microphoneBusy
                    }
                    aria-label="برای ضبط نگه دارید و برای پایان رها کنید"
                    title="برای ضبط نگه دارید؛ برای پایان رها کنید"
                    tabIndex={active && showMicrophone ? 0 : -1}
                >
                    <svg
                        className="flame-assistant-visual__voice-icon"
                        viewBox="0 0 120 68"
                        aria-hidden="true"
                    >
                        <circle
                            className="flame-assistant-visual__mic-core"
                            cx="60"
                            cy="28"
                            r="24"
                        />
                        <rect
                            className="flame-assistant-visual__mic-body"
                            x="52"
                            y="7"
                            width="16"
                            height="34"
                            rx="8"
                        />
                        <path
                            className="flame-assistant-visual__mic-base"
                            d="M43 29v3a17 17 0 0 0 34 0v-3M60 49v9M51 58h18"
                        />
                        <path
                            className="flame-assistant-visual__voice-wave flame-assistant-visual__voice-wave--inner"
                            d="M38 20a18 18 0 0 0 0 18M82 20a18 18 0 0 1 0 18"
                        />
                        <path
                            className="flame-assistant-visual__voice-wave flame-assistant-visual__voice-wave--outer"
                            d="M29 12a30 30 0 0 0 0 34M91 12a30 30 0 0 1 0 34"
                        />
                    </svg>
                </button>
            </div>
            <span
                className="flame-assistant-visual__sr-status"
                role="status"
                aria-live="polite"
            >
                {statusLabels[status]}
            </span>
        </div>
    );
}
