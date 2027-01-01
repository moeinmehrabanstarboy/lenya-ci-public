import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { Check, Eye, Palette, RotateCcw, Save, Sparkles } from 'lucide-react';

import DashboardMeshGradient, {
    type DashboardBackgroundSettings,
} from '@/components/dashboard/mesh-gradient-background';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { normalizeLocale, translate } from '@/lib/locale';

type PresetKey = 'default' | 'ink' | 'purple' | 'beach';
type Props = {
    settings: DashboardBackgroundSettings;
    defaults: DashboardBackgroundSettings;
    presets: Record<PresetKey, string[]>;
    setupRequired: boolean;
};

function RangeControl({
    label,
    value,
    min,
    max,
    step,
    onChange,
}: {
    label: string;
    value: number;
    min: number;
    max: number;
    step: number;
    onChange: (value: number) => void;
}) {
    return (
        <label className="grid gap-2 text-sm">
            <span className="flex items-center justify-between gap-3">
                <span className="font-medium">{label}</span>
                <output className="min-w-14 rounded-lg border bg-background px-2 py-1 text-center font-mono text-xs tabular-nums">
                    {value.toFixed(2)}
                </output>
            </span>
            <input
                type="range"
                className="admin-background-range w-full"
                min={min}
                max={max}
                step={step}
                value={value}
                onChange={(event) => onChange(Number(event.target.value))}
            />
        </label>
    );
}

export default function BackgroundManager({
    settings,
    defaults,
    presets,
    setupRequired,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm<DashboardBackgroundSettings>(settings);
    const presetKeys: PresetKey[] = ['default', 'ink', 'purple', 'beach'];

    const updateNumber = (
        key: keyof Pick<
            DashboardBackgroundSettings,
            | 'speed'
            | 'scale'
            | 'distortion'
            | 'swirl'
            | 'grainMixer'
            | 'grainOverlay'
            | 'offsetX'
            | 'offsetY'
            | 'rotation'
        >,
        value: number,
    ) => form.setData((current) => ({ ...current, [key]: value }));

    const selectPreset = (preset: PresetKey) => {
        form.setData((current) => ({
            ...current,
            preset,
            colors: [...presets[preset]],
        }));
    };

    const updateColor = (index: number, color: string) => {
        form.setData((current) => ({
            ...current,
            preset: 'custom',
            colors: current.colors.map((item, itemIndex) =>
                itemIndex === index ? color : item,
            ),
        }));
    };

    const updateColorCount = (count: number) => {
        const colorCycle = [...form.data.colors, ...defaults.colors];
        form.setData((current) => ({
            ...current,
            preset: 'custom',
            colors: Array.from(
                { length: count },
                (_, index) => colorCycle[index % colorCycle.length],
            ),
        }));
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch('/admin/growth/backgrounds', { preserveScroll: true });
    };

    return (
        <>
            <Head title={translate(locale, 'adminBackgrounds.title')} />
            <main className="mx-auto w-full max-w-[1500px] space-y-6">
                <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div className="min-w-0">
                        <div className="mb-2 flex items-center gap-2 text-sm font-semibold text-primary">
                            <Palette aria-hidden="true" className="size-4" />
                            {translate(locale, 'navigation.adminPanel')}
                        </div>
                        <h1 className="text-2xl font-black tracking-tight sm:text-3xl">
                            {translate(locale, 'adminBackgrounds.title')}
                        </h1>
                        <p className="mt-2 max-w-3xl text-sm leading-7 text-muted-foreground">
                            {translate(locale, 'adminBackgrounds.description')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => form.setData(defaults)}
                            disabled={form.processing}
                        >
                            <RotateCcw aria-hidden="true" className="size-4" />
                            {translate(locale, 'adminBackgrounds.reset')}
                        </Button>
                        <Button
                            type="submit"
                            form="admin-background-settings-form"
                            disabled={form.processing || setupRequired}
                        >
                            <Save aria-hidden="true" className="size-4" />
                            {translate(locale, form.processing ? 'adminBackgrounds.saving' : 'adminBackgrounds.save')}
                        </Button>
                    </div>
                </header>

                {setupRequired ? (
                    <Card className="border-amber-500/40">
                        <CardContent className="space-y-2 p-5">
                            <strong>{translate(locale, 'adminBackgrounds.setupRequired')}</strong>
                            <code className="block rounded-lg bg-muted p-3 text-sm" dir="ltr">
                                php artisan migrate
                            </code>
                        </CardContent>
                    </Card>
                ) : null}

                {form.wasSuccessful ? (
                    <p role="status" className="text-sm font-medium text-emerald-600">
                        <Check aria-hidden="true" className="mr-1 inline size-4" />
                        {translate(locale, 'adminBackgrounds.saved')}
                    </p>
                ) : null}

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(340px,0.8fr)]">
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Sparkles aria-hidden="true" className="size-5" />
                                    {translate(locale, 'adminBackgrounds.preview')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="admin-background-preview">
                                    <DashboardMeshGradient settings={form.data} />
                                    <div className="admin-background-preview__content">
                                        <span className="inline-flex items-center gap-2 rounded-full border border-white/30 bg-white/15 px-3 py-1 text-xs font-semibold text-slate-900 shadow-sm backdrop-blur-md dark:text-white">
                                            <Eye aria-hidden="true" className="size-3.5" />
                                            {translate(locale, 'adminBackgrounds.previewBadge')}
                                        </span>
                                        <div className="max-w-md rounded-2xl border border-white/35 bg-white/35 p-5 text-slate-900 shadow-xl backdrop-blur-xl dark:border-white/15 dark:bg-slate-950/30 dark:text-white">
                                            <p className="text-xs font-semibold opacity-70">LENYA · DASHBOARD</p>
                                            <h2 className="mt-2 text-2xl font-black">
                                                {translate(locale, 'dashboard.title')}
                                            </h2>
                                            <p className="mt-2 text-sm opacity-75">
                                                {translate(locale, 'adminBackgrounds.enableHint')}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{translate(locale, 'adminBackgrounds.presets')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid grid-cols-2 gap-3 md:grid-cols-4">
                                {presetKeys.map((preset) => (
                                    <button
                                        key={preset}
                                        type="button"
                                        aria-pressed={form.data.preset === preset}
                                        className="admin-background-preset rounded-xl border p-3 text-sm font-semibold transition"
                                        onClick={() => selectPreset(preset)}
                                    >
                                        <span className="mb-3 flex h-10 overflow-hidden rounded-lg">
                                            {presets[preset].map((color) => (
                                                <span
                                                    key={color}
                                                    className="flex-1"
                                                    style={{ backgroundColor: color }}
                                                />
                                            ))}
                                        </span>
                                        {translate(
                                            locale,
                                            'adminBackgrounds.preset' +
                                                preset.charAt(0).toUpperCase() +
                                                preset.slice(1),
                                        )}
                                    </button>
                                ))}
                            </CardContent>
                        </Card>
                    </div>

                    <form
                        id="admin-background-settings-form"
                        className="space-y-6"
                        onSubmit={submit}
                    >
                        <Card>
                            <CardHeader>
                                <CardTitle>{translate(locale, 'adminBackgrounds.colors')}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <label className="flex items-center justify-between gap-3 text-sm">
                                    <span className="font-medium">
                                        {translate(locale, 'adminBackgrounds.colorCount')}
                                    </span>
                                    <span className="min-w-10 rounded-lg border bg-background px-2 py-1 text-center font-mono text-xs">
                                        {form.data.colors.length}
                                    </span>
                                </label>
                                <input
                                    type="range"
                                    className="admin-background-range w-full"
                                    min={2}
                                    max={6}
                                    step={1}
                                    value={form.data.colors.length}
                                    onChange={(event) => updateColorCount(Number(event.target.value))}
                                />
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {form.data.colors.map((color, index) => (
                                        <label key={index} className="flex items-center gap-3 rounded-xl border bg-background p-3 text-sm">
                                            <input
                                                type="color"
                                                value={color}
                                                aria-label={translate(locale, 'adminBackgrounds.color') + ' ' + (index + 1)}
                                                onChange={(event) => updateColor(index, event.target.value)}
                                                className="size-10 cursor-pointer rounded-lg border-0 bg-transparent p-0"
                                            />
                                            <span className="flex-1">
                                                {translate(locale, 'adminBackgrounds.color')} {index + 1}
                                            </span>
                                            <code className="text-xs text-muted-foreground">{color.toUpperCase()}</code>
                                        </label>
                                    ))}
                                </div>
                                {form.errors.colors ? (
                                    <p className="text-xs text-destructive">{form.errors.colors}</p>
                                ) : null}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{translate(locale, 'adminBackgrounds.parameters')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-5 md:grid-cols-2">
                                <RangeControl label={translate(locale, 'adminBackgrounds.speed')} value={form.data.speed} min={0} max={2} step={0.01} onChange={(value) => updateNumber('speed', value)} />
                                <RangeControl label={translate(locale, 'adminBackgrounds.scale')} value={form.data.scale} min={0.25} max={3} step={0.01} onChange={(value) => updateNumber('scale', value)} />
                                <RangeControl label={translate(locale, 'adminBackgrounds.distortion')} value={form.data.distortion} min={0} max={1} step={0.01} onChange={(value) => updateNumber('distortion', value)} />
                                <RangeControl label={translate(locale, 'adminBackgrounds.swirl')} value={form.data.swirl} min={0} max={1} step={0.01} onChange={(value) => updateNumber('swirl', value)} />
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{translate(locale, 'adminBackgrounds.grain')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-5 md:grid-cols-2">
                                <RangeControl label={translate(locale, 'adminBackgrounds.grainMixer')} value={form.data.grainMixer} min={0} max={1} step={0.01} onChange={(value) => updateNumber('grainMixer', value)} />
                                <RangeControl label={translate(locale, 'adminBackgrounds.grainOverlay')} value={form.data.grainOverlay} min={0} max={1} step={0.01} onChange={(value) => updateNumber('grainOverlay', value)} />
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{translate(locale, 'adminBackgrounds.transform')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-5 md:grid-cols-2">
                                <RangeControl label={translate(locale, 'adminBackgrounds.offsetX')} value={form.data.offsetX} min={-1} max={1} step={0.01} onChange={(value) => updateNumber('offsetX', value)} />
                                <RangeControl label={translate(locale, 'adminBackgrounds.offsetY')} value={form.data.offsetY} min={-1} max={1} step={0.01} onChange={(value) => updateNumber('offsetY', value)} />
                                <RangeControl label={translate(locale, 'adminBackgrounds.rotation')} value={form.data.rotation} min={-360} max={360} step={1} onChange={(value) => updateNumber('rotation', value)} />
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="space-y-4 p-5">
                                <label className="flex items-center justify-between gap-3">
                                    <span>
                                        <strong className="block text-sm">{translate(locale, 'adminBackgrounds.enabled')}</strong>
                                        <span className="mt-1 block text-xs text-muted-foreground">{translate(locale, 'adminBackgrounds.enableHint')}</span>
                                    </span>
                                    <input
                                        type="checkbox"
                                        checked={form.data.enabled}
                                        onChange={(event) => form.setData('enabled', event.target.checked)}
                                        className="size-5 accent-primary"
                                    />
                                </label>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    {translate(locale, 'adminBackgrounds.performanceHint')}
                                </p>
                                <Button type="submit" disabled={form.processing || setupRequired} className="w-full">
                                    {form.processing ? <Sparkles aria-hidden="true" className="size-4 animate-pulse" /> : <Save aria-hidden="true" className="size-4" />}
                                    {translate(locale, form.processing ? 'adminBackgrounds.saving' : 'adminBackgrounds.save')}
                                </Button>
                                {form.errors && Object.keys(form.errors).length > 0 ? (
                                    <p role="alert" className="text-xs text-destructive">
                                        {translate(locale, 'adminBackgrounds.saveError')}
                                    </p>
                                ) : null}
                                {form.wasSuccessful ? (
                                    <p role="status" className="text-xs text-emerald-600">
                                        {translate(locale, 'adminBackgrounds.saved')}
                                    </p>
                                ) : null}
                            </CardContent>
                        </Card>
                    </form>
                </div>
            </main>
        </>
    );
}
