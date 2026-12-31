import { lazy, Suspense, useEffect, useState } from 'react';

const MeshGradient = lazy(async () => {
    const shaderModule = await import('@paper-design/shaders-react');

    return { default: shaderModule.MeshGradient };
});

const LIGHT_COLORS: string[] = [
    '#dbeafe',
    '#a5f3fc',
    '#c4b5fd',
    '#e0e7ff',
    '#f5d0fe',
];

const DARK_COLORS: string[] = [
    '#10264a',
    '#075985',
    '#3730a3',
    '#6b21a8',
    '#111827',
];

type DashboardTheme = 'light' | 'dark';

export default function DashboardMeshGradient() {
    const [mounted, setMounted] = useState(false);
    const [theme, setTheme] = useState<DashboardTheme>('light');
    const [reducedMotion, setReducedMotion] = useState(false);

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
        };

        syncEnvironment();

        const themeObserver = new MutationObserver(syncEnvironment);
        themeObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
        motionPreference.addEventListener('change', syncEnvironment);
        setMounted(true);

        return () => {
            themeObserver.disconnect();
            motionPreference.removeEventListener('change', syncEnvironment);
        };
    }, []);

    const fallback = (
        <div className="dashboard-mesh-gradient__fallback" />
    );

    return (
        <div
            className="dashboard-mesh-gradient"
            data-theme={theme}
            aria-hidden="true"
        >
            {mounted ? (
                <Suspense fallback={fallback}>
                    <MeshGradient
                        colors={theme === 'dark' ? DARK_COLORS : LIGHT_COLORS}
                        distortion={0.38}
                        grainMixer={0.035}
                        grainOverlay={0.025}
                        maxPixelCount={1_800_000}
                        minPixelRatio={1}
                        scale={1.12}
                        speed={reducedMotion ? 0 : 0.16}
                        swirl={0.12}
                        style={{
                            display: 'block',
                            width: '100%',
                            height: '100%',
                        }}
                    />
                </Suspense>
            ) : (
                fallback
            )}
            <span className="dashboard-mesh-gradient__wash" />
        </div>
    );
}
