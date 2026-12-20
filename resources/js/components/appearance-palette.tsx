import { Check } from 'lucide-react';
import { useLenyaPalette, type LenyaPalette } from '@/hooks/use-lenya-palette';

const options: {
    value: LenyaPalette;
    label: string;
    description: string;
}[] = [
    {
        value: 'default',
        label: 'پیش‌فرض',
        description: 'رنگ فعلی لنیا',
    },
    {
        value: 'orange',
        label: 'نارنجی',
        description: 'گرم و پرانرژی',
    },
    {
        value: 'blue',
        label: 'آبی',
        description: 'آرام و متمرکز',
    },
    {
        value: 'green',
        label: 'سبز',
        description: 'متعادل و طبیعی',
    },
    {
        value: 'red',
        label: 'قرمز',
        description: 'پررنگ و پویا',
    },
];

export default function AppearancePalette() {
    const { palette, updatePalette } = useLenyaPalette();

    return (
        <section
            className="lenya-palette-section"
            aria-labelledby="lenya-palette-title"
        >
            <header className="lenya-palette-heading">
                <div>
                    <h2 id="lenya-palette-title">رنگ‌بندی لنیا</h2>
                    <p>
                        رنگ اصلی دکمه‌ها، نشانگرها و عناصر تعاملی را انتخاب کن.
                    </p>
                </div>
            </header>

            <div
                className="lenya-palette-options"
                role="group"
                aria-label="انتخاب رنگ‌بندی"
            >
                {options.map((option) => {
                    const selected = palette === option.value;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            className="lenya-palette-option"
                            data-palette={option.value}
                            aria-label={`انتخاب رنگ‌بندی ${option.label}`}
                            aria-pressed={selected}
                            onClick={() => updatePalette(option.value)}
                        >
                            <span
                                className="lenya-palette-swatch"
                                data-palette={option.value}
                                aria-hidden="true"
                            />
                            <span className="lenya-palette-option-copy">
                                <strong>{option.label}</strong>
                                <span>{option.description}</span>
                            </span>
                            <span
                                className="lenya-palette-check"
                                aria-hidden="true"
                            >
                                {selected && <Check className="size-4" />}
                            </span>
                        </button>
                    );
                })}
            </div>
        </section>
    );
}
