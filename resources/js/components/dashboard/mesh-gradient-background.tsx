import {
    Component,
    lazy,
    Suspense,
    useEffect,
    useState,
    type CSSProperties,
    type ReactNode,
} from 'react';

const MeshGradient = lazy(async () => {
    const shaderModule = await import('@paper-design/shaders-react');

    return { default: shaderModule.MeshGradient };
});

export type DashboardBackgroundSettings = {
    enabled: boolean;
    preset: 'default' | 'ink' | 'purple' | 'beach' | 'custom';
    colors: string[];
    speed: number;
    scale: number;
    distortion: number;
    swirl: number;
    grainMixer: number;
    grainOverlay: number;
    offsetX: number;
    offsetY: number;
    rotation: number;
};

export const DEFAULT_DASHBOARD_BACKGROUND: DashboardBackgroundSettings = {
    enabled: true,
    preset: 'default',
    colors: ['#60a5fa', '#2dd4bf', '#a78bfa', '#e879f9'],
    speed: 0.16,
    scale: 1.12,
    distortion: 0.38,
    swirl: 0.12,
    grainMixer: 0.02,
    grainOverlay: 0.025,
    offsetX: 0,
    offsetY: 0,
    rotation: 0,
};

type DashboardTheme = 'light' | 'dark';

class ShaderErrorBoundary extends Component<
    { children: ReactNode },
    { hasError: boolean }
> {
    state = { hasError: false };

    static getDerivedStateFromError() {
        return { hasError: true };
    }

    render() {
        return this.state.hasError ? null : this.props.children;
    }
}

export default function DashboardMeshGradient({
    settings = DEFAULT_DASHBOARD_BACKGROUND,
}: {
    settings?: DashboardBackgroundSettings;
}) {
    const [mounted, setMounted] = useState(false);
    const [theme, setTheme] = useState<DashboardTheme>('light');
    const [reducedMotion, setReducedMotion] = useState(false);
    const [pageVisible, setPageVisible] = useState(true);

    useEffect(() => {
        const motionPreference = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        );

        const syncEnvironment = () => {
            setTheme(
                document.documentElement.classList.contains('dark')
                    ? 'dark'
                    : 'light',
            );
            setReducedMotion(motionPreference.matches);
            setPageVisible(document.visibilityState === 'visible');
        };

        syncEnvironment();

        const themeObserver = new MutationObserver(syncEnvironment);
        themeObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
        motionPreference.addEventListener('change', syncEnvironment);
        document.addEventListener('visibilitychange', syncEnvironment);
        setMounted(true);

        return () => {
            themeObserver.disconnect();
            motionPreference.removeEventListener('change', syncEnvironment);
            document.removeEventListener('visibilitychange', syncEnvironment);
        };
    }, []);

    if (!settings.enabled) {
        return null;
    }

    const shouldRenderShader = mounted && !reducedMotion && pageVisible;
    const meshStyle = {
        '--dashboard-mesh-color-1': settings.colors[0] ?? '#60a5fa',
        '--dashboard-mesh-color-2': settings.colors[1] ?? '#2dd4bf',
        '--dashboard-mesh-color-3': settings.colors[2] ?? '#a78bfa',
        '--dashboard-mesh-color-4': settings.colors[3] ?? '#e879f9',
    } as CSSProperties;

    return (
        <div className="dashboard-mesh-gradient" data-theme={theme} aria-hidden="true" style={meshStyle}>
            <div className="dashboard-mesh-gradient__fallback" />
            {shouldRenderShader ? (
                <ShaderErrorBoundary>
                    <Suspense fallback={null}>
                        <MeshGradient
                            colors={settings.colors}
                            distortion={settings.distortion}
                            grainMixer={settings.grainMixer}
                            grainOverlay={settings.grainOverlay}
                            maxPixelCount={1_500_000}
                            minPixelRatio={1}
                            scale={settings.scale}
                            speed={settings.speed}
                            swirl={settings.swirl}
                            offsetX={settings.offsetX}
                            offsetY={settings.offsetY}
                            rotation={settings.rotation}
                            style={{ display: 'block', width: '100%', height: '100%' }}
                        />
                    </Suspense>
                </ShaderErrorBoundary>
            ) : null}
            <span className="dashboard-mesh-gradient__wash" />
        </div>
    );
}
