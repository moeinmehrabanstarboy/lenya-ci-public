import {
    useEffect,
    useId,
    useRef,
    useState,
    type CSSProperties,
    type Ref,
} from 'react';
import { usePage } from '@inertiajs/react';
import { Settings2 } from 'lucide-react';
import type { VisiStore } from 'visi-react';
import type { AiFlameExpression } from '@/lib/ai/types';

import FlameAssistantVisual from './flame-assistant-visual';
import {
    FLAME_ASSISTANT_STATUS_LABELS,
    type FlameAssistantStatus,
} from './flame-avatar-state';
import type { FlameAvatarController } from './flame-avatar-controller';
import {
    normalizeFlameAvatarFigure,
    type FlameAvatarFigure,
} from './flame-avatar-catalog';
import { useAppearance } from '@/hooks/use-appearance';
import type { ResolvedAppearance } from '@/hooks/use-appearance';

import './flame-living-avatar.css';

type AvatarRuntime = {
    Visi: (typeof import('visi-react'))['Visi'];
    store: VisiStore;
};

type AvatarSettings = {
    reducedMotion: boolean;
    lowPerformance: boolean;
    voiceSync: boolean;
    scale: number;
};

type FlameLivingAvatarProps = {
    active: boolean;
    showMicrophone?: boolean;
    status?: FlameAssistantStatus;
    variant?: 'launcher' | 'hero';
    label?: string;
    audioLevel?: number;
    expression?: AiFlameExpression | null;
    figure?: FlameAvatarFigure;
    onFlameClick?: () => void;
    onMicrophoneClick?: () => void;
    stageButtonRef?: Ref<HTMLButtonElement>;
};

const SETTINGS_KEY = 'lenya.ai.flame-avatar.settings.v1';
const DEFAULT_SETTINGS: AvatarSettings = {
    reducedMotion: false,
    lowPerformance: false,
    voiceSync: true,
    scale: 100,
};

function supportsWebGL(): boolean {
    try {
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('webgl', {
            alpha: true,
            antialias: false,
        });
        if (!context) return false;

        context.getExtension('WEBGL_lose_context')?.loseContext();
        return true;
    } catch {
        return false;
    }
}

function readSettings(): AvatarSettings {
    try {
        const stored = window.localStorage.getItem(SETTINGS_KEY);
        if (!stored) return DEFAULT_SETTINGS;

        const value: unknown = JSON.parse(stored);
        if (!value || typeof value !== 'object' || Array.isArray(value)) {
            return DEFAULT_SETTINGS;
        }

        const record = value as Record<string, unknown>;
        return {
            reducedMotion:
                typeof record.reducedMotion === 'boolean'
                    ? record.reducedMotion
                    : DEFAULT_SETTINGS.reducedMotion,
            lowPerformance:
                typeof record.lowPerformance === 'boolean'
                    ? record.lowPerformance
                    : DEFAULT_SETTINGS.lowPerformance,
            voiceSync:
                typeof record.voiceSync === 'boolean'
                    ? record.voiceSync
                    : DEFAULT_SETTINGS.voiceSync,
            scale:
                typeof record.scale === 'number' &&
                Number.isFinite(record.scale)
                    ? Math.min(125, Math.max(75, record.scale))
                    : DEFAULT_SETTINGS.scale,
        };
    } catch {
        return DEFAULT_SETTINGS;
    }
}

function saveSettings(settings: AvatarSettings): void {
    try {
        window.localStorage.setItem(SETTINGS_KEY, JSON.stringify(settings));
    } catch {
        // The avatar remains usable when browser storage is restricted.
    }
}

export default function FlameLivingAvatar({
    active,
    showMicrophone = true,
    status = active ? 'ready' : 'sleeping',
    variant = 'launcher',
    label = 'شعله زنده دستیار هوشمند Lenya',
    audioLevel = 0,
    expression = null,
    figure,
    onFlameClick,
    onMicrophoneClick,
    stageButtonRef,
}: FlameLivingAvatarProps) {
    const pageProps = usePage().props as {
        auth?: {
            user?: {
                flame_avatar_figure?: unknown;
            };
        };
    };
    const selectedFigure =
        figure ??
        normalizeFlameAvatarFigure(
            pageProps.auth?.user?.flame_avatar_figure,
        );
    const { appearance } = useAppearance();
    const [systemThemeDark, setSystemThemeDark] = useState(false);
    const activeTheme: ResolvedAppearance =
        appearance === 'system'
            ? systemThemeDark
                ? 'dark'
                : 'light'
            : appearance;
    const rootRef = useRef<HTMLDivElement>(null);
    const webGlSupportedRef = useRef<boolean | null>(null);
    const controllerRef = useRef<FlameAvatarController | null>(null);
    const voiceId = useId().replace(/:/g, '');
    const [runtime, setRuntime] = useState<AvatarRuntime | null>(null);
    const [fallbackReason, setFallbackReason] = useState<string | null>(null);
    const [settings, setSettings] = useState<AvatarSettings>(DEFAULT_SETTINGS);
    const [settingsReady, setSettingsReady] = useState(false);
    const [settingsOpen, setSettingsOpen] = useState(false);
    const microphoneBusy = [
        'processing',
        'thinking',
        'responding',
        'working',
        'speaking',
    ].includes(status);

    useEffect(() => {
        setSettings(readSettings());
        setSettingsReady(true);
    }, []);

    useEffect(() => {
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const update = () => setSystemThemeDark(media.matches);
        update();
        media.addEventListener('change', update);
        return () => media.removeEventListener('change', update);
    }, []);

    useEffect(() => {
        if (settingsReady) saveSettings(settings);
    }, [settings, settingsReady]);

    useEffect(() => {
        let cancelled = false;

        if (fallbackReason) return;

        if (webGlSupportedRef.current === null) {
            webGlSupportedRef.current = supportsWebGL();
        }

        if (!webGlSupportedRef.current) {
            setFallbackReason('WebGL در این مرورگر یا دستگاه در دسترس نیست.');
            return;
        }

        setRuntime(null);
        void Promise.all([
            import('visi-react'),
            import('./flame-avatar-adapter'),
            import('./flame-avatar-controller'),
        ])
            .then(([visiModule, adapterModule, controllerModule]) => {
                const adapter = new adapterModule.FlameAvatarAdapter(
                    activeTheme,
                    selectedFigure,
                );
                const controller = new controllerModule.FlameAvatarController(
                    adapter,
                );

                if (cancelled) {
                    controller.dispose();
                    return;
                }

                controllerRef.current = controller;
                setRuntime({
                    Visi: visiModule.Visi,
                    store: adapter.visi,
                });
            })
            .catch(() => {
                if (!cancelled) {
                    setFallbackReason(
                        'بارگذاری Visi انجام نشد؛ حالت سازگار فعال شد.',
                    );
                }
            });

        return () => {
            cancelled = true;
            controllerRef.current?.dispose();
            controllerRef.current = null;
        };
    }, [activeTheme, fallbackReason]);

    useEffect(() => {
        if (fallbackReason) {
            controllerRef.current?.dispose();
            controllerRef.current = null;
            return;
        }
        controllerRef.current?.setStatus(active, status);
    }, [active, status, runtime, fallbackReason]);

    useEffect(() => {
        if (!runtime || fallbackReason) return;
        controllerRef.current?.setFigure(selectedFigure);
    }, [selectedFigure, runtime, fallbackReason]);

    useEffect(() => {
        if (!active || !expression || fallbackReason) return;
        controllerRef.current?.express(expression);
    }, [active, expression, runtime, fallbackReason]);

    useEffect(() => {
        controllerRef.current?.setVoice(status, audioLevel, settings.voiceSync);
    }, [audioLevel, settings.voiceSync, status, runtime, fallbackReason]);

    useEffect(() => {
        if (!runtime) return;

        const canvas = rootRef.current?.querySelector('canvas');
        if (!canvas) return;

        const handleContextLost = (event: Event) => {
            event.preventDefault();
            setFallbackReason(
                'ارتباط گرافیکی قطع شد؛ حالت سبک و سازگار فعال شد.',
            );
        };

        canvas.addEventListener('webglcontextlost', handleContextLost);
        const verification = window.setTimeout(() => {
            const context = canvas.getContext('webgl');
            const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
            const expectedWidth = Math.round(canvas.clientWidth * pixelRatio);
            const expectedHeight = Math.round(canvas.clientHeight * pixelRatio);
            const didNotRender =
                expectedWidth > 0 &&
                expectedHeight > 0 &&
                (canvas.width !== expectedWidth ||
                    canvas.height !== expectedHeight);

            if (!context || context.isContextLost() || didNotRender) {
                setFallbackReason(
                    'راه‌اندازی یا رندر WebGL کامل نشد؛ حالت سازگار فعال شد.',
                );
            }
        }, 2400);

        return () => {
            window.clearTimeout(verification);
            canvas.removeEventListener('webglcontextlost', handleContextLost);
        };
    }, [runtime]);

    if (fallbackReason) {
        return (
            <div
                className="flame-living-avatar__fallback"
                data-fallback="true"
                data-theme={activeTheme}
            >
                <FlameAssistantVisual
                    active={active}
                    showMicrophone={showMicrophone}
                    status={status}
                    variant={variant}
                    label={label}
                    audioLevel={audioLevel}
                    onFlameClick={onFlameClick}
                    onMicrophoneClick={onMicrophoneClick}
                    stageButtonRef={stageButtonRef}
                />
                <span
                    className="flame-living-avatar__fallback-note"
                    role="status"
                >
                    {fallbackReason}
                </span>
            </div>
        );
    }

    const VisiComponent = runtime?.Visi;
    const reducedMotion = settings.reducedMotion || settings.lowPerformance;
    const rootClassName = [
        'flame-assistant-visual',
        'flame-living-avatar',
        `flame-assistant-visual--${variant}`,
    ].join(' ');
    const launcherShortcuts =
        variant === 'launcher'
            ? 'Alt+ArrowUp Alt+ArrowDown Alt+ArrowLeft Alt+ArrowRight'
            : undefined;
    const voiceWaveClassName = 'flame-assistant-visual__voice-wave';
    const innerVoiceWaveClassName = [
        voiceWaveClassName,
        'flame-assistant-visual__voice-wave--inner',
    ].join(' ');
    const outerVoiceWaveClassName = [
        voiceWaveClassName,
        'flame-assistant-visual__voice-wave--outer',
    ].join(' ');

    return (
        <div
            ref={rootRef}
            className={rootClassName}
            data-status={status}
            data-theme={activeTheme}
            data-engine="visi"
            style={
                {
                    '--flame-hue': 24,
                    '--flame-audio-level': Math.max(
                        0,
                        Math.min(
                            1,
                            Number.isFinite(audioLevel) ? audioLevel : 0,
                        ),
                    ),
                    '--flame-avatar-scale': settings.scale / 100,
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
                aria-keyshortcuts={launcherShortcuts}
                title={
                    variant === 'launcher'
                        ? 'برای جابه‌جایی بکشید؛ با کلیک باز کنید'
                        : undefined
                }
                draggable={false}
            >
                <div className="flame-living-avatar__figure">
                    {VisiComponent && runtime ? (
                        <VisiComponent
                            visi={runtime.store}
                            framing="bust"
                            still={reducedMotion}
                            label={label}
                            style={{ width: '100%', height: '100%' }}
                        />
                    ) : (
                        <span
                            className="flame-living-avatar__loading"
                            role="status"
                            aria-label="در حال آماده‌سازی شخصیت زنده"
                        >
                            <span />
                        </span>
                    )}
                </div>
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
                        if (!active || !showMicrophone || !onMicrophoneClick) {
                            return;
                        }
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
                            d="M43 29v3a17 17 0 0 0 34 0v-3M60 49v9"
                        />
                        <path
                            className={innerVoiceWaveClassName}
                            d="M38 20a18 18 0 0 0 0 18M82 20a18 18 0 0 1 0 18"
                        />
                        <path
                            className={outerVoiceWaveClassName}
                            d="M29 12a30 30 0 0 0 0 34M91 12a30 30 0 0 1 0 34"
                        />
                    </svg>
                </button>
            </div>

            {variant === 'hero' ? (
                <div className="flame-living-avatar__settings-wrap">
                    <button
                        type="button"
                        className="flame-living-avatar__settings-trigger"
                        aria-label="تنظیمات آواتار شعله"
                        aria-expanded={settingsOpen}
                        onClick={() => setSettingsOpen((open) => !open)}
                    >
                        <Settings2 aria-hidden="true" />
                    </button>
                    {settingsOpen ? (
                        <section
                            className="flame-living-avatar__settings"
                            aria-label="تنظیمات نمایش آواتار"
                        >
                            <label>
                                <input
                                    type="checkbox"
                                    checked={settings.reducedMotion}
                                    onChange={(event) =>
                                        setSettings((current) => ({
                                            ...current,
                                            reducedMotion: event.target.checked,
                                        }))
                                    }
                                />
                                کاهش حرکت
                            </label>
                            <label>
                                <input
                                    type="checkbox"
                                    checked={settings.lowPerformance}
                                    onChange={(event) =>
                                        setSettings((current) => ({
                                            ...current,
                                            lowPerformance:
                                                event.target.checked,
                                        }))
                                    }
                                />
                                حالت عملکرد سبک
                            </label>
                            <label>
                                <input
                                    type="checkbox"
                                    checked={settings.voiceSync}
                                    onChange={(event) =>
                                        setSettings((current) => ({
                                            ...current,
                                            voiceSync: event.target.checked,
                                        }))
                                    }
                                />
                                هماهنگی حرکت با صدا
                            </label>
                            <label className="flame-living-avatar__scale">
                                اندازه آواتار
                                <input
                                    type="range"
                                    min="75"
                                    max="125"
                                    step="5"
                                    value={settings.scale}
                                    onChange={(event) =>
                                        setSettings((current) => ({
                                            ...current,
                                            scale: Number(event.target.value),
                                        }))
                                    }
                                />
                            </label>
                        </section>
                    ) : null}
                </div>
            ) : null}

            <span
                className="flame-assistant-visual__sr-status"
                role="status"
                aria-live="polite"
            >
                {FLAME_ASSISTANT_STATUS_LABELS[status]}
            </span>
        </div>
    );
}
